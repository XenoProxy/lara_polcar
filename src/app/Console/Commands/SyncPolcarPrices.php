<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Webklex\IMAP\Facades\Client;
use Illuminate\Support\Facades\Mail;

use App\Models\LaraPolcarItem;
use App\Models\ContractorPrice;
use App\Models\ProcessedMailItem;
use App\Mail\PolcarPriceReportMail;


class SyncPolcarPrices extends Command
{
    protected $signature = 'prices:sync-polcar';

    protected $description = 'Sync Polcar prices via IMAP, Excel and generate CSV report';

    public function handle(): int
    {
        $contractorId = 11;

        $this->info('Connecting to IMAP...');

        $client = Client::account('default');
        $client->connect();

        $folder = $client->getFolder(env('IMAP_FOLDER', 'INBOX'));

        $messages = $folder->messages()->all()->get();

        if ($messages->isEmpty()) {
            $this->info('Inbox is empty. No new price files.');
            return Command::SUCCESS;
        }

        $messages = $messages->sortByDesc(fn ($message) => $message->getDate());

        $excelPath = null;
        $usedMessageUid = null;

        foreach ($messages as $message) {
            $uid = $message->getUid();

            if (ProcessedMailItem::where('message_id', $uid)->exists()) {
                continue;
            }

            foreach ($message->getAttachments() as $attachment) {

                $name = $attachment->getName();

                if (!str_ends_with(strtolower($name), '.xlsx')) {
                    continue;
                }

                $storageDir = storage_path('app/prices');

                if (!is_dir($storageDir)) {
                    mkdir($storageDir, 0755, true);
                }

                $attachment->save($storageDir);

                $excelPath = $storageDir . DIRECTORY_SEPARATOR . $name;

                $usedMessageUid = $uid;

                break 2;
            }
        }

        if (!$excelPath) {
            $this->info('No new unprocessed price files found');
            return Command::SUCCESS;
        }

        $this->info("Price file saved: {$excelPath}");

        $this->info('Reading Excel file...');

        $sheets = Excel::toArray([], $excelPath);

        if (empty($sheets) || empty($sheets[0])) {
            $this->error('Excel file is empty');
            return Command::FAILURE;
        }

        $rows = $sheets[0];
        $dataRows = array_slice($rows, 1);

        $totalRows = count($dataRows);

        $prepared = [];

        if (count($rows) < 2) {
            $this->warn('Excel file contains only header row');
            return Command::SUCCESS;
        }

        foreach ($dataRows as $row) {
            if (empty(array_filter($row))) {
                continue;
            }

            $prepared[] = [
                'pin'    => trim($row[0] ?? ''),
                'price'  => $row[3] ?? null,
                'amount' => $row[6] ?? null,
            ];
        }

        if (empty($prepared)) {
            $this->warn('No valid rows found in Excel');
            return Command::SUCCESS;
        }

        ContractorPrice::where('contractor_id', $contractorId)->delete();

        $existingOems = LaraPolcarItem::whereIn(
            'oem',
            collect($prepared)->pluck('pin')->filter()->unique()
        )->pluck('oem')->toArray();

        $rowsToInsert = [];
        $reportRows = [];
        $updatedRows = 0;

        foreach ($prepared as $row) {
            if (
                empty($row['pin']) ||
                !in_array($row['pin'], $existingOems, true)
            ) {
                continue;
            }

            if (!is_numeric($row['price']) || !is_numeric($row['amount'])) {
                continue;
            }

            $rowsToInsert[] = [
                'contractor_id' => $contractorId,
                'article_id'    => $row['pin'],
                'price'         => (float) $row['price'],
                'amount'        => (int) $row['amount'],
                'delivery_date' => null,
                'created_at'    => now(),
                'updated_at'    => now(),
            ];

            $reportRows[] = [
                'PIN'    => $row['pin'],
                'PRICE'  => $row['price'],
                'AMOUNT' => $row['amount'],
            ];

            $updatedRows++;
        }

        if (!empty($rowsToInsert)) {
            ContractorPrice::insert($rowsToInsert);
        }

        $reportDir = storage_path('app/reports');

        if (!is_dir($reportDir)) {
            mkdir($reportDir, 0755, true);
        }
        
        $reportFilename = 'polcar_report_' . now()->format('Ymd_His') . '.csv';
        $reportPath = $reportDir . '/' . $reportFilename;
        
        $handle = fopen($reportPath, 'w');
        fputcsv($handle, ['PIN', 'PRICE', 'AMOUNT'], ';');
        
        foreach ($reportRows as $row) {
            fputcsv($handle, $row, ';');
        }
        
        fclose($handle);

        $this->info("CSV report created: {$reportFilename}");

        if (!ProcessedMailItem::where('message_id', $usedMessageUid)->exists()) {
            ProcessedMailItem::create([
                'message_id'   => $usedMessageUid,
                'processed_at' => now(),
            ]);
        }

        $this->info("Updated {$updatedRows} rows from {$totalRows}");

        Log::info('Polcar price sync completed', [
            'total'   => $totalRows,
            'updated' => $updatedRows,
            'csv'     => $reportFilename,
        ]);

        $to = env('REPORT_EMAIL_TO');

        if ($to && config('mail.default')) {
            try {
                Mail::to($to)->send(
                    new PolcarPriceReportMail(
                        $updatedRows,
                        $totalRows,
                        $reportPath
                    )
                );

                $this->info("Report email sent to {$to}");
            } catch (\Throwable $e) {
                $this->warn('Email sending failed, see log');
                Log::error('Mail error', ['error' => $e->getMessage()]);
            }
        } else {
            $this->warn('Mail is not configured, report not sent');
        }

        return Command::SUCCESS;
    }
}

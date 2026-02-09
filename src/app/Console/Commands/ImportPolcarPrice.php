<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Imports\PolcarPriceImport;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\DB;

class ImportPolcarPrice extends Command
{
    protected $signature = 'polcar:import 
        {path : Path to Excel file (relative to storage/app)}';

    protected $description = 'Import Polcar price list from Excel file';

    public function handle(): int
    {
        $path = storage_path('app/' . $this->argument('path'));

        if (!file_exists($path)) {
            $this->error("File not found: {$path}");
            return self::FAILURE;
        }

        $this->info('Starting import...');
        $this->line("File: {$path}");

        $import = new PolcarPriceImport();
        Excel::import($import, $path);

        $rows = $import->getRows();
        $count = count($rows);

        if ($count === 0) {
            $this->warn('No rows were imported');
            return self::SUCCESS;
        }

        $this->info("Imported rows: {$count}");

        $rows = $import->getRows();
        $total = count($rows);
        $updated = 0;

        $this->info("Total rows in price: {$total}");

        DB::table('contractor_prices')
            ->where('contractor_id', 11)
            ->delete();

        $this->info('Old contractor prices removed');

        $oems = collect($rows)->pluck('pin')->unique()->values();

        $existingItems = DB::table('lara_polcar_items')
            ->whereIn('oem', $oems)
            ->pluck('oem')
            ->flip();

        $inserts = [];

        foreach ($rows as $row) {
            if (!isset($existingItems[$row['pin']])) {
                continue;
            }

            $inserts[] = [
                'contractor_id' => 11,
                'article_id'    => $row['pin'],
                'price'         => $row['price'],
                'amount'        => $row['quantity'],
                'delivery_date' => null,
                'created_at'    => now(),
                'updated_at'    => now(),
            ];

            $updated++;
        }

        if (!empty($inserts)) {
            DB::table('contractor_prices')->insert($inserts);
        }

        $this->info("Updated rows: {$updated} / {$total}");


        $this->info('Import finished successfully');

        return self::SUCCESS;
    }
}

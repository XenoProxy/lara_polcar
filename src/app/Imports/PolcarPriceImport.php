<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\ToArray;

class PolcarPriceImport implements ToArray
{
    private array $rows = [];

    public function array(array $array)
    {
        $sheet = $array[0];

        foreach ($sheet as $index => $row) {
            if ($index === 0) {
                continue;
            }

            if (!isset($row[0]) || trim((string)$row[0]) === '') {
                continue;
            }

            $this->rows[] = [
                'pin'          => trim((string)$row[0]),
                'gtin'         => trim((string)($row[1] ?? '')),
                'name'         => trim((string)($row[2] ?? '')),
                'price'        => isset($row[3]) ? (float)str_replace(',', '.', $row[3]) : null,
                'currency'     => trim((string)($row[4] ?? '')),
                'brand'        => trim((string)($row[5] ?? '')),
                'quantity'     => (int)($row[6] ?? 0),
                'multiplicity' => (int)($row[7] ?? 1),
                'prc'          => isset($row[8]) ? (float)$row[8] : null,
                'marked'       => trim((string)($row[9] ?? '')),
            ];
        }
    }

    public function getRows(): array
    {
        return $this->rows;
    }
}


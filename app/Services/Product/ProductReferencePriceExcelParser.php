<?php

namespace App\Services\Product;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\Common\Creator\ReaderFactory;

final class ProductReferencePriceExcelParser
{
    /** @var array<string, string> */
    private const HEADER_MAP = [
        'کدکالا' => 'sku',
        'کد_کالا' => 'sku',
        'sku' => 'sku',
        'code' => 'sku',
        'قیمتمرجع' => 'reference_price',
        'قیمت_مرجع' => 'reference_price',
        'referenceprice' => 'reference_price',
        'reference_price' => 'reference_price',
        'قیمت' => 'reference_price',
        'price' => 'reference_price',
    ];

    /**
     * @return array{rows: list<array{sku: string, reference_price: int}>, errors: list<string>}
     */
    public function parseFile(string $absolutePath): array
    {
        if (! is_readable($absolutePath)) {
            return ['rows' => [], 'errors' => ['فایل قابل خواندن نیست.']];
        }

        $reader = ReaderFactory::createFromFile($absolutePath);
        $reader->open($absolutePath);

        $rows = [];
        $errors = [];
        $headerMap = null;
        $line = 0;

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $line++;
                    $cells = $this->cellsToStrings($row);

                    if ($headerMap === null) {
                        $headerMap = $this->mapHeaders($cells);
                        if ($headerMap === [] || ! in_array('sku', $headerMap, true) || ! in_array('reference_price', $headerMap, true)) {
                            return [
                                'rows' => [],
                                'errors' => ['سطر اول باید شامل «کد کالا» و «قیمت مرجع» باشد.'],
                            ];
                        }

                        continue;
                    }

                    if ($this->isEmptyRow($cells)) {
                        continue;
                    }

                    $parsed = $this->parseDataRow($cells, $headerMap, $line);
                    if ($parsed === null) {
                        continue;
                    }

                    if (isset($parsed['error'])) {
                        $errors[] = $parsed['error'];

                        continue;
                    }

                    $rows[] = $parsed;
                }

                break;
            }
        } finally {
            $reader->close();
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    /** @return list<string> */
    private function cellsToStrings(Row $row): array
    {
        $values = [];

        foreach ($row->getCells() as $cell) {
            $value = $cell->getValue();

            if ($value instanceof \DateTimeInterface) {
                $values[] = $value->format('Y-m-d H:i:s');

                continue;
            }

            $values[] = trim((string) $value);
        }

        return $values;
    }

    /**
     * @param  list<string>  $cells
     * @return array<string, string>|array{}
     */
    private function mapHeaders(array $cells): array
    {
        $map = [];

        foreach ($cells as $index => $label) {
            $key = $this->normalizeHeader($label);
            if (isset(self::HEADER_MAP[$key])) {
                $map[$index] = self::HEADER_MAP[$key];
            }
        }

        return $map;
    }

    private function normalizeHeader(string $label): string
    {
        $label = trim($label);
        $label = preg_replace('/[\s_\x{200c}\x{00a0}]+/u', '', $label) ?? $label;

        return mb_strtolower($label, 'UTF-8');
    }

    /**
     * @param  list<string>  $cells
     * @param  array<int, string>  $headerMap
     * @return array{sku: string, reference_price: int}|array{error: string}|null
     */
    private function parseDataRow(array $cells, array $headerMap, int $line): ?array
    {
        $sku = '';
        $priceRaw = null;

        foreach ($headerMap as $index => $field) {
            $value = $cells[$index] ?? '';
            if ($field === 'sku') {
                $sku = trim($value);
            } elseif ($field === 'reference_price') {
                $priceRaw = $value;
            }
        }

        if ($sku === '') {
            return ['error' => "سطر {$line}: کد کالا خالی است."];
        }

        $price = $this->parseInteger($priceRaw);
        if ($price === null) {
            return ['error' => "سطر {$line}: قیمت مرجع نامعتبر (SKU «{$sku}»)."];
        }

        return [
            'sku' => $sku,
            'reference_price' => max(0, $price),
        ];
    }

    private function parseInteger(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return (int) round($value);
        }

        $string = trim((string) $value);
        if ($string === '') {
            return null;
        }

        $string = str_replace([',', '،', ' ', "\u{00a0}"], '', $string);
        $string = $this->persianDigitsToAscii($string);

        if (! preg_match('/^\d+$/', $string)) {
            return null;
        }

        return (int) $string;
    }

    private function persianDigitsToAscii(string $value): string
    {
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $arabic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];

        return str_replace($persian, range('0', '9'), str_replace($arabic, range('0', '9'), $value));
    }

    /** @param  list<string>  $cells */
    private function isEmptyRow(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (trim($cell) !== '') {
                return false;
            }
        }

        return true;
    }
}
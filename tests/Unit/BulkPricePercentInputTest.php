<?php

namespace Tests\Unit;

use App\Support\BulkPricePercentInput;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BulkPricePercentInputTest extends TestCase
{
    #[DataProvider('parseCases')]
    public function test_parse_bulk_percent(string $input, ?float $expected): void
    {
        $parsed = BulkPricePercentInput::parse($input);

        if ($expected === null) {
            $this->assertNull($parsed);
        } else {
            $this->assertNotNull($parsed);
            $this->assertEqualsWithDelta($expected, $parsed, 0.000_01);
        }
    }

    /**
     * @return list<array{0: string, 1: ?float}>
     */
    public static function parseCases(): array
    {
        return [
            ['-9', -9.0],
            ['−9', -9.0],
            ['-9%', -9.0],
            ['-9٪', -9.0],
            ['- 9', null],
            ['۹-', null],
            ['−۹', -9.0],
            ['10', 10.0],
            ['', null],
            ['0', 0.0],
        ];
    }
}
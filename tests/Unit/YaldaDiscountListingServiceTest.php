<?php

namespace Tests\Unit;

use App\Models\Product;
use App\Services\Shop\YaldaDiscountListingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class YaldaDiscountListingServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_min_percent_filter_excludes_lower_discounts(): void
    {
        Product::query()->create([
            'name' => 'ده درصد',
            'slug' => 'd10-'.uniqid(),
            'price' => 1_000_000,
            'sale_price' => 900_000,
            'stock' => 1,
            'is_active' => true,
        ]);

        Product::query()->create([
            'name' => 'بیست درصد',
            'slug' => 'd20-'.uniqid(),
            'price' => 1_000_000,
            'sale_price' => 800_000,
            'stock' => 1,
            'is_active' => true,
        ]);

        $service = app(YaldaDiscountListingService::class);

        $names = $service->paginate(['discount_min' => 20])->pluck('name')->all();

        $this->assertSame(['بیست درصد'], $names);
    }
}
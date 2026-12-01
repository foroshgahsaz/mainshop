<?php

namespace Tests\Unit;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\Admin\AdminRecordEditLockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminRecordEditLockServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_second_user_cannot_acquire_active_lock(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $product = $this->createProduct();

        $service = app(AdminRecordEditLockService::class);

        $this->assertTrue($service->acquire($product, $userA->id)->acquired);
        $second = $service->acquire($product, $userB->id);

        $this->assertFalse($second->acquired);
        $this->assertSame($userA->id, $second->heldBy?->id);
    }

    public function test_stale_lock_can_be_taken_over(): void
    {
        Carbon::setTestNow('2026-12-01 12:00:00');

        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $product = $this->createProduct();

        $service = app(AdminRecordEditLockService::class);
        $service->acquire($product, $userA->id);

        Carbon::setTestNow('2026-12-01 12:05:00');

        $second = $service->acquire($product, $userB->id);

        $this->assertTrue($second->acquired);

        Carbon::setTestNow();
    }

    public function test_release_frees_lock_for_others(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $product = $this->createProduct();

        $service = app(AdminRecordEditLockService::class);
        $service->acquire($product, $userA->id);
        $service->release($product, $userA->id);

        $this->assertTrue($service->acquire($product, $userB->id)->acquired);
    }

    protected function createProduct(): Product
    {
        $category = Category::query()->create([
            'name' => 'تست قفل',
            'slug' => 'lock-test-'.uniqid(),
            'is_active' => true,
        ]);

        return Product::query()->create([
            'category_id' => $category->id,
            'name' => 'محصول قفل',
            'slug' => 'product-lock-'.uniqid(),
            'is_active' => true,
            'stock' => 1,
            'price' => 1000,
        ]);
    }
}
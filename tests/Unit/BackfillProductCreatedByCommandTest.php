<?php

namespace Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BackfillProductCreatedByCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_runs_without_fatal_error_when_no_eligible_rows(): void
    {
        $this->artisan('shop:backfill-product-created-by')
            ->assertSuccessful();
    }

    public function test_dry_run_succeeds(): void
    {
        $this->artisan('shop:backfill-product-created-by', ['--dry-run' => true])
            ->assertSuccessful();
    }
}
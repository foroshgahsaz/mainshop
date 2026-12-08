<?php

namespace Tests\Unit;

use App\Support\BetaOtpInput;
use Tests\TestCase;

class BetaOtpInputTest extends TestCase
{
    public function test_normalizes_persian_digits(): void
    {
        $this->assertSame('97188', BetaOtpInput::normalize('۹۷۱۸۸'));
    }
}
<?php

namespace App\Services\Payment;

use RuntimeException;

class NopayStandalonePaymentException extends RuntimeException
{
    /**
     * @param  list<array{key: string, label: string, status: string, at: string, detail?: array<string, mixed>|string|null}>  $steps
     */
    public function __construct(
        string $message,
        public readonly array $steps = [],
    ) {
        parent::__construct($message);
    }
}
<?php

namespace App\Services\Payment;

final class NopayStandaloneFlowResult
{
    /**
     * @param  list<array{key: string, label: string, status: string, at: string, detail?: array<string, mixed>|string|null}>  $steps
     */
    public function __construct(
        public readonly string $redirectUrl,
        public readonly array $steps,
        public readonly string $orderTracking,
        public readonly string $paymentTracking,
        public readonly int $orderId,
        public readonly int $paymentId,
    ) {}
}
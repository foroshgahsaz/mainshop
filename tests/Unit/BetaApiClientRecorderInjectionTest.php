<?php

namespace Tests\Unit;

use App\Services\Payment\BetaApiClient;
use App\Services\Payment\PaymentGatewayExchangeRecorder;
use ReflectionProperty;
use Tests\TestCase;

class BetaApiClientRecorderInjectionTest extends TestCase
{
    public function test_container_injects_gateway_exchange_recorder(): void
    {
        $api = app(BetaApiClient::class);

        $ref = new ReflectionProperty(BetaApiClient::class, 'gatewayExchanges');
        $ref->setAccessible(true);

        $this->assertInstanceOf(PaymentGatewayExchangeRecorder::class, $ref->getValue($api));
    }
}
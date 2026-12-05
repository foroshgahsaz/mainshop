<?php

namespace App\Services\Payment;

use App\Models\Order;

class BetaRepresentativeCashGateway
{
    public const DEFAULT_CASH_NAME = 'sadad';

    public function __construct(
        protected PaymentGatewayCatalog $catalog,
    ) {}

    public function resolve(?Order $order = null): string
    {
        if ($this->catalog->isEnabled(self::DEFAULT_CASH_NAME)) {
            return self::DEFAULT_CASH_NAME;
        }

        $fromOrder = trim((string) ($order?->proforma_cash_gateway ?? ''));
        if ($fromOrder !== '' && $this->catalog->isEnabled($fromOrder)) {
            return $fromOrder;
        }

        $planCash = trim((string) ($order?->creditPlan?->cash_gateway ?? ''));
        if ($planCash !== '' && $this->catalog->isEnabled($planCash)) {
            return $planCash;
        }

        $cash = $this->catalog->cash();

        return isset($cash[0]['name']) ? (string) $cash[0]['name'] : 'zarinpal';
    }
}
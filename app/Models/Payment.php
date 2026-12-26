<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELED = 'canceled';

    public const STATUS_REFUNDED = 'refunded';

    protected $fillable = [
        'order_id',
        'user_id',
        'paid_by_representative_id',
        'amount',
        'gateway',
        'status',
        'tracking_code',
        'transaction_id',
        'card_number',
        'paid_at',
        'raw_response',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'paid_at' => 'datetime',
            'raw_response' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function paidByRepresentative(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by_representative_id');
    }

    public function wasPaidByRepresentative(): bool
    {
        return $this->paid_by_representative_id !== null;
    }

    public function notes(): HasMany
    {
        return $this->hasMany(PaymentNote::class)->latest();
    }

    public function gatewayReference(): ?string
    {
        $tracking = $this->gatewayTrackingReference();
        if ($tracking !== null && $tracking !== '') {
            return $tracking;
        }

        if (is_array($this->raw_response)) {
            $rrn = (string) data_get($this->raw_response, 'rrn', data_get($this->raw_response, 'data.rrn', ''));
            if ($rrn !== '') {
                return $rrn;
            }
        }

        return $this->transaction_id ?: null;
    }

    /**
     * کد پیگیری برگشتی از درگاه (مثلاً trackingCode دیجی‌پی)، نه شناسه داخلی payments.tracking_code.
     */
    public function gatewayTrackingReference(): ?string
    {
        $raw = is_array($this->raw_response) ? $this->raw_response : [];

        $gateway = (string) $this->gateway;

        $candidates = match ($gateway) {
            'digipay' => [
                data_get($raw, 'digipay_callback.trackingCode'),
                data_get($raw, 'trackingCode'),
                $this->transaction_id,
                $this->card_number,
                data_get($raw, 'digipay_tracking_code'),
            ],
            'nopay', 'toopi' => [
                data_get($raw, 'verify.response.result.entity.refNumber'),
                data_get($raw, 'verify.response.entity.refNumber'),
                data_get($raw, 'result.entity.refNumber'),
                $this->card_number,
                data_get($raw, 'verify.response.result.entity.orderID'),
            ],
            default => [
                data_get($raw, 'trackingCode'),
                data_get($raw, 'rrn'),
                data_get($raw, 'data.rrn'),
                data_get($raw, 'RefNum'),
                data_get($raw, 'referenceId'),
                data_get($raw, 'data.referenceId'),
                $this->transaction_id,
                $this->card_number,
            ],
        };

        foreach ($candidates as $candidate) {
            $code = trim((string) $candidate);
            if ($code !== '') {
                return $code;
            }
        }

        return null;
    }
}

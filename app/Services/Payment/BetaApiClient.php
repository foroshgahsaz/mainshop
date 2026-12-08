<?php

namespace App\Services\Payment;

use App\Models\Payment;
use App\Support\ShopDate;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Morilog\Jalali\Jalalian;
use RuntimeException;

class BetaApiClient
{
    /**
     * @var list<array{payment: Payment, operation: string}>
     */
    protected array $exchangeCaptureStack = [];

    public function __construct(
        protected ?PaymentGatewayExchangeRecorder $gatewayExchanges = null,
    ) {}

    /**
     * @template T
     * @param  callable(): T  $callback
     * @return T
     */
    public function runWithExchange(Payment $payment, string $operation, callable $callback): mixed
    {
        $this->exchangeCaptureStack[] = ['payment' => $payment, 'operation' => $operation];

        try {
            return $callback();
        } finally {
            array_pop($this->exchangeCaptureStack);
        }
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array{0: Response, 1: array<string, mixed>}
     */
    public function creditInquiry(array $config, string $nationalCode): array
    {
        return $this->post($config, '/beta/1.0/credit/'.rawurlencode($nationalCode).'/inquiry', []);
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $body
     * @return array{0: Response, 1: array<string, mixed>}
     */
    public function creditRequest(array $config, string $nationalCode, array $body): array
    {
        return $this->post($config, '/beta/1.0/credit/'.rawurlencode($nationalCode).'/request', $body);
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $body
     * @return array{0: Response, 1: array<string, mixed>}
     */
    public function creditConsume(array $config, string $nationalCode, array $body): array
    {
        return $this->post($config, '/beta/1.0/credit/'.rawurlencode($nationalCode).'/consume', $body);
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, string>
     */
    public function startMonthOptions(array $config): array
    {
        try {
            [, $data] = $this->getDateValidate($config);
            $options = $this->normalizeStartMonthOptions($data);
            if ($options !== []) {
                return $options;
            }
        } catch (\Throwable) {
            // اگر بانک status نفرستد یا شکل پاسخ فرق کند، ماه‌های شمسی جاری جایگزین می‌شود.
        }

        return $this->fallbackStartMonthOptions();
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array{0: Response, 1: array<string, mixed>}
     */
    public function getDateValidate(array $config): array
    {
        [$response, $data] = $this->get($config, '/beta/1.0/date/validate');

        // مستند بتا برای date/validate فقط { data: { data: { "1404/01": "..." } } } می‌دهد و status ندارد.
        if ($response->failed() && $this->normalizeStartMonthOptions($data) === []) {
            $this->assertBusinessSuccess($response, $data, 'دریافت ماه‌های مجاز شروع اقساط ناموفق بود.');
        }

        $status = (int) ($data['status'] ?? 200);
        if ($status !== 200 && $this->normalizeStartMonthOptions($data) === []) {
            $this->assertBusinessSuccess($response, $data, 'دریافت ماه‌های مجاز شروع اقساط ناموفق بود.');
        }

        return [$response, $data];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public function normalizeStartMonthOptions(array $data): array
    {
        $options = [];
        $this->collectYearMonths($data, $options);
        ksort($options);

        return $options;
    }

    /**
     * چهار ماه شمسی جاری و بعدی — مطابق نمونه مستند date/validate.
     *
     * @return array<string, string>
     */
    public function fallbackStartMonthOptions(): array
    {
        $now = Jalalian::fromCarbon(\Carbon\Carbon::now(ShopDate::TIMEZONE));
        $year = $now->getYear();
        $month = $now->getMonth();
        $options = [];

        for ($i = 0; $i < 4; $i++) {
            $absolute = $month + $i;
            $y = $year + intdiv($absolute - 1, 12);
            $m = (($absolute - 1) % 12) + 1;
            $key = sprintf('%d/%02d', $y, $m);
            $options[$key] = $y.' - '.$this->jalaliMonthName($m);
        }

        return $options;
    }

    public function startDateIsoForYearMonth(string $yearMonth): ?string
    {
        $normalized = $this->normalizeYearMonthKey($yearMonth);
        if ($normalized === null) {
            return null;
        }

        try {
            $jalali = Jalalian::fromFormat('Y/m/d', $normalized.'/01');

            return $jalali->toCarbon()->timezone(ShopDate::TIMEZONE)->format('Y-m-d\\TH:i:s');
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<mixed, mixed>  $node
     * @param  array<string, string>  $options
     */
    private function collectYearMonths(array $node, array &$options): void
    {
        foreach ($node as $key => $value) {
            if (is_string($key)) {
                $ym = $this->normalizeYearMonthKey($key);
                if ($ym !== null) {
                    $label = is_string($value) && trim($value) !== ''
                        ? trim($value)
                        : $this->labelForYearMonth($ym);
                    $options[$ym] = $label;
                }
            }

            if (is_array($value)) {
                $fromItem = $this->yearMonthFromItem($value);
                if ($fromItem !== null) {
                    $options[$fromItem[0]] = $fromItem[1];
                }
                $this->collectYearMonths($value, $options);

                continue;
            }

            if (is_string($value) || is_int($value)) {
                $ym = $this->normalizeYearMonthKey((string) $value);
                if ($ym !== null && ! isset($options[$ym])) {
                    $options[$ym] = $this->labelForYearMonth($ym);
                }
            }
        }
    }

    /**
     * @param  array<mixed, mixed>  $item
     * @return array{0: string, 1: string}|null
     */
    private function yearMonthFromItem(array $item): ?array
    {
        $raw = $item['startDateYearMonth']
            ?? $item['start_date_year_month']
            ?? $item['yearMonth']
            ?? $item['year_month']
            ?? $item['value']
            ?? null;

        $ym = is_scalar($raw) ? $this->normalizeYearMonthKey((string) $raw) : null;
        if ($ym === null) {
            return null;
        }

        $label = trim((string) ($item['title'] ?? $item['label'] ?? $item['name'] ?? ''));

        return [$ym, $label !== '' ? $label : $this->labelForYearMonth($ym)];
    }

    public function normalizeYearMonthKey(string $value): ?string
    {
        $value = trim(str_replace(['\\', '-'], '/', $value));

        if (preg_match('/^(\d{4})\/(\d{1,2})$/', $value, $m) === 1) {
            $month = (int) $m[2];
            if ($month < 1 || $month > 12) {
                return null;
            }

            return sprintf('%d/%02d', (int) $m[1], $month);
        }

        if (preg_match('/^(\d{4})(\d{2})$/', $value, $m) === 1) {
            $month = (int) $m[2];
            if ($month < 1 || $month > 12) {
                return null;
            }

            return sprintf('%d/%02d', (int) $m[1], $month);
        }

        return null;
    }

    public function labelForYearMonth(string $yearMonth): string
    {
        $normalized = $this->normalizeYearMonthKey($yearMonth);
        if ($normalized === null) {
            return $yearMonth;
        }

        [$year, $month] = array_map('intval', explode('/', $normalized));

        return $year.' - '.$this->jalaliMonthName($month);
    }

    private function jalaliMonthName(int $month): string
    {
        return match ($month) {
            1 => 'فروردین',
            2 => 'اردیبهشت',
            3 => 'خرداد',
            4 => 'تیر',
            5 => 'مرداد',
            6 => 'شهریور',
            7 => 'مهر',
            8 => 'آبان',
            9 => 'آذر',
            10 => 'دی',
            11 => 'بهمن',
            12 => 'اسفند',
            default => (string) $month,
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function assertBusinessSuccess(Response $response, array $data, string $fallback): void
    {
        $status = (int) ($data['status'] ?? 0);
        if ($response->failed() && $status === 0) {
            throw new RuntimeException($fallback.' (HTTP '.$response->status().')');
        }

        if ($status !== 200) {
            $message = trim((string) ($data['message'] ?? ''));

            throw new RuntimeException($message !== '' ? $message : $fallback);
        }
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array{0: Response, 1: array<string, mixed>}
     */
    protected function get(array $config, string $path): array
    {
        $response = $this->http($config)->get($this->apiBase($config).$path);
        $data = $response->json();

        return [$response, is_array($data) ? $data : []];
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $body
     * @return array{0: Response, 1: array<string, mixed>}
     */
    protected function post(array $config, string $path, array $body): array
    {
        $url = $this->apiBase($config).$path;
        $response = $this->http($config)->post($url, $body);
        $data = $response->json();
        $parsed = is_array($data) ? $data : [];

        $capture = $this->exchangeCaptureStack !== []
            ? $this->exchangeCaptureStack[array_key_last($this->exchangeCaptureStack)]
            : null;

        if ($capture !== null && $this->gatewayExchanges instanceof PaymentGatewayExchangeRecorder) {
            $this->gatewayExchanges->recordHttp(
                $capture['payment'],
                $capture['operation'],
                'POST',
                $url,
                $body,
                $parsed,
                $response->status(),
                (string) $response->body(),
            );
        }

        return [$response, $parsed];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function http(array $config): PendingRequest
    {
        $token = $this->accessToken($config);
        $terminal = (string) ($config['client_id'] ?? '');

        return Http::acceptJson()
            ->asJson()
            ->withHeaders([
                'Authorization' => 'Bearer '.$token,
                'apikey' => (string) ($config['api_key'] ?? ''),
                'TerminalName' => $terminal,
            ])
            ->timeout(30);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function accessToken(array $config): string
    {
        $cacheKey = 'beta:oauth:'.sha1(
            ($config['token_url'] ?? '').'|'.($config['client_id'] ?? '').'|'.($config['client_secret'] ?? '')
        );

        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = Http::asForm()
            ->acceptJson()
            ->timeout(20)
            ->post((string) ($config['token_url'] ?? 'https://api.rb24.ir/connect/token'), [
                'grant_type' => (string) ($config['grant_type'] ?? 'client_credentials'),
                'client_id' => (string) ($config['client_id'] ?? ''),
                'client_secret' => (string) ($config['client_secret'] ?? ''),
            ]);

        $data = $response->json();
        if (! $response->successful() || ! is_array($data)) {
            throw new RuntimeException('دریافت توکن بتا از بانکداری باز ناموفق بود.');
        }

        $token = (string) ($data['access_token'] ?? '');
        if ($token === '') {
            throw new RuntimeException('توکن بتا در پاسخ OAuth یافت نشد.');
        }

        $ttl = max(60, (int) ($data['expires_in'] ?? 3600) - 60);
        Cache::put($cacheKey, $token, $ttl);

        return $token;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function apiBase(array $config): string
    {
        return rtrim((string) ($config['api_base_url'] ?? 'https://api.rb24.ir'), '/');
    }
}
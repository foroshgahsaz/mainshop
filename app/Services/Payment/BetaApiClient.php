<?php

namespace App\Services\Payment;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class BetaApiClient
{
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
        [, $data] = $this->getDateValidate($config);

        return $this->normalizeStartMonthOptions($data);
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array{0: Response, 1: array<string, mixed>}
     */
    public function getDateValidate(array $config): array
    {
        [$response, $data] = $this->get($config, '/beta/1.0/date/validate');

        $this->assertBusinessSuccess($response, $data, 'دریافت ماه‌های مجاز شروع اقساط ناموفق بود.');

        return [$response, $data];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public function normalizeStartMonthOptions(array $data): array
    {
        $nested = data_get($data, 'data.data', data_get($data, 'data', []));

        if (! is_array($nested)) {
            return [];
        }

        if ($nested === [] && is_array($data)) {
            foreach (['validYearMonths', 'validMonths', 'yearMonths', 'months'] as $alt) {
                $candidate = data_get($data, 'data.'.$alt, data_get($data, $alt));
                if (is_array($candidate) && $candidate !== []) {
                    $nested = $candidate;
                    break;
                }
            }
        }

        $options = [];

        if (array_is_list($nested)) {
            foreach ($nested as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $key = (string) (
                    $item['startDateYearMonth']
                    ?? $item['start_date_year_month']
                    ?? $item['yearMonth']
                    ?? $item['value']
                    ?? ''
                );
                if ($key === '') {
                    continue;
                }
                $label = (string) (
                    $item['title']
                    ?? $item['label']
                    ?? $item['name']
                    ?? $key
                );
                $options[$key] = $label !== '' ? $label : $key;
            }

            return $options;
        }

        foreach ($nested as $key => $label) {
            if (is_int($key) && is_array($label)) {
                $ym = (string) ($label['startDateYearMonth'] ?? $label['yearMonth'] ?? '');
                if ($ym !== '') {
                    $options[$ym] = (string) ($label['title'] ?? $label['label'] ?? $ym);
                }

                continue;
            }

            if (! is_string($key) || $key === '') {
                continue;
            }
            $options[$key] = is_string($label) && $label !== ''
                ? $label
                : (is_scalar($label) ? (string) $label : $key);
        }

        return $options;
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
        $response = $this->http($config)->post($this->apiBase($config).$path, $body);
        $data = $response->json();

        return [$response, is_array($data) ? $data : []];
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
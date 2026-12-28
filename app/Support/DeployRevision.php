<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

class DeployRevision
{
    private const STORAGE_FILE = 'deploy-revision.json';

    /**
     * @return array{
     *     sha: string,
     *     short: string,
     *     branch: ?string,
     *     stamped_at: string,
     *     source: string,
     *     app_url: ?string
     * }|null
     */
    public static function read(): ?array
    {
        $disk = Storage::disk('local');

        if ($disk->exists(self::STORAGE_FILE)) {
            $decoded = json_decode((string) $disk->get(self::STORAGE_FILE), true);

            if (is_array($decoded) && isset($decoded['sha']) && is_string($decoded['sha']) && $decoded['sha'] !== '') {
                return self::normalize($decoded, 'storage');
            }
        }

        $detected = self::detectFromEnvironment();

        return $detected !== null ? self::normalize($detected, 'env_or_git') : null;
    }

    /** @param  array<string, mixed>  $extra */
    public static function stamp(?string $sha = null, array $extra = []): ?array
    {
        $sha = $sha ?? self::detectSha();

        if ($sha === null || $sha === '') {
            return null;
        }

        $payload = array_merge([
            'sha' => $sha,
            'short' => substr($sha, 0, 7),
            'branch' => self::detectBranch(),
            'stamped_at' => now()->toIso8601String(),
            'source' => 'shop:deploy-recover',
            'app_url' => config('app.url'),
        ], $extra);

        Storage::disk('local')->put(self::STORAGE_FILE, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return $payload;
    }

    /**
     * @return array{sha: string, short: string, branch: ?string, stamped_at: string, source: string, app_url: ?string}
     */
    public static function publicPayload(): array
    {
        $current = self::read();
        $sha = $current['sha'] ?? self::detectSha() ?? 'unknown';

        return [
            'ok' => true,
            'environment' => (string) config('app.env'),
            'revision' => $sha,
            'revision_short' => strlen($sha) >= 7 ? substr($sha, 0, 7) : $sha,
            'branch' => $current['branch'] ?? self::detectBranch(),
            'stamped_at' => $current['stamped_at'] ?? null,
            'source' => $current['source'] ?? null,
            'app_url' => config('app.url'),
            'deploy_webhook_enabled' => config('shop.deploy.webhook_token') !== '',
        ];
    }

    public static function detectSha(): ?string
    {
        foreach (['GITHUB_SHA', 'CI_COMMIT_SHA', 'DEPLOY_REVISION', 'LIARA_GIT_SHA'] as $key) {
            $value = env($key);
            if (is_string($value) && $value !== '') {
                return trim($value);
            }
        }

        $base = base_path();
        $headFile = $base.'/.git/HEAD';

        if (! is_readable($headFile)) {
            return null;
        }

        $head = trim((string) file_get_contents($headFile));

        if (str_starts_with($head, 'ref: ')) {
            $ref = substr($head, 5);
            $refPath = $base.'/.git/'.$ref;

            if (is_readable($refPath)) {
                $sha = trim((string) file_get_contents($refPath));

                return $sha !== '' ? $sha : null;
            }

            return null;
        }

        return $head !== '' ? $head : null;
    }

    public static function detectBranch(): ?string
    {
        $fromEnv = env('GITHUB_REF_NAME') ?: env('CI_COMMIT_BRANCH') ?: env('DEPLOY_BRANCH');
        if (is_string($fromEnv) && $fromEnv !== '') {
            return $fromEnv;
        }

        $headFile = base_path().'/.git/HEAD';
        if (! is_readable($headFile)) {
            return null;
        }

        $head = trim((string) file_get_contents($headFile));
        if (str_starts_with($head, 'ref: refs/heads/')) {
            return substr($head, 16) ?: null;
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    protected static function detectFromEnvironment(): ?array
    {
        $sha = self::detectSha();
        if ($sha === null) {
            return null;
        }

        return [
            'sha' => $sha,
            'short' => substr($sha, 0, 7),
            'branch' => self::detectBranch(),
            'stamped_at' => null,
            'source' => 'runtime_detect',
            'app_url' => config('app.url'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *     sha: string,
     *     short: string,
     *     branch: ?string,
     *     stamped_at: string,
     *     source: string,
     *     app_url: ?string
     * }
     */
    protected static function normalize(array $data, string $defaultSource): array
    {
        $sha = (string) ($data['sha'] ?? '');

        return [
            'sha' => $sha,
            'short' => (string) ($data['short'] ?? substr($sha, 0, 7)),
            'branch' => isset($data['branch']) ? (string) $data['branch'] : null,
            'stamped_at' => (string) ($data['stamped_at'] ?? ''),
            'source' => (string) ($data['source'] ?? $defaultSource),
            'app_url' => isset($data['app_url']) ? (string) $data['app_url'] : null,
        ];
    }
}
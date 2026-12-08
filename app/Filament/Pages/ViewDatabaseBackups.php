<?php

namespace App\Filament\Pages;

use App\Services\Auth\OtpService;
use App\Services\Backup\DatabaseBackupService;
use App\Services\Backup\DatabaseRestoreService;
use App\Services\Backup\FilesBackupService;
use App\Support\AdminAccess;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

class ViewDatabaseBackups extends Page
{
    use WithFileUploads;

    public const UI_VERSION = '2026-12-08-restore-otp-v1';

    protected static ?string $navigationIcon = 'heroicon-o-circle-stack';

    protected static ?string $navigationLabel = 'بک‌آپ دیتابیس';

    protected static ?string $slug = 'database-backups';

    protected static ?string $title = 'بک‌آپ دیتابیس و فایل‌ها';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.database-backups';

    /** @var list<array<string, mixed>> */
    public array $backupEntries = [];

    /** @var list<array<string, mixed>> */
    public array $filesBackupEntries = [];

    public string $backupDirectory = '';

    public string $filesBackupDirectory = '';

    public string $scheduleSummary = '';

    public string $filesScheduleSummary = '';

    public string $filesSourceSummary = '';

    public $restoreUploadFile = null;

    public bool $restoreModalOpen = false;

    public string $restoreOtpCode = '';

    public int $restoreOtpSentAt = 0;

    public string $restoreMaskedPhone = '';

    /** @var 'server'|'upload'|null */
    public ?string $restorePendingSource = null;

    public ?string $restorePendingBasename = null;

    public ?string $restoreStagingBasename = null;

    public static function canAccess(): bool
    {
        return AdminAccess::canManageShopInAdmin();
    }

    public function mount(DatabaseBackupService $databaseBackups, FilesBackupService $filesBackups): void
    {
        $this->refreshList($databaseBackups, $filesBackups);
    }

    public function runManualBackup(): void
    {
        try {
            app(DatabaseBackupService::class)->create(manual: true);
        } catch (Throwable $e) {
            Notification::make()
                ->title('خطا در بک‌آپ دستی دیتابیس')
                ->body($e->getMessage())
                ->danger()
                ->send();

            return;
        }

        $this->refreshList();

        Notification::make()
            ->title('بک‌آپ دستی دیتابیس با موفقیت ایجاد شد')
            ->success()
            ->send();
    }

    public function runManualFilesBackup(): void
    {
        try {
            app(FilesBackupService::class)->create(manual: true);
        } catch (Throwable $e) {
            Notification::make()
                ->title('خطا در بک‌آپ دستی فایل‌ها')
                ->body($e->getMessage())
                ->danger()
                ->send();

            return;
        }

        $this->refreshList();

        Notification::make()
            ->title('بک‌آپ دستی فایل‌ها با موفقیت ایجاد شد')
            ->success()
            ->send();
    }

    public function requestRestoreFromServer(string $basename): void
    {
        $basename = basename($basename);
        $backups = app(DatabaseBackupService::class);

        if ($backups->resolvePathByBasename($basename) === null) {
            Notification::make()
                ->title('فایل بک‌آپ پیدا نشد')
                ->danger()
                ->send();

            return;
        }

        $this->resetRestoreSession();
        $this->restorePendingSource = 'server';
        $this->restorePendingBasename = $basename;
        $this->restoreModalOpen = true;

        $this->sendRestoreOtp();
    }

    public function requestRestoreFromUpload(): void
    {
        $maxMb = max(1, (int) config('backup.database.restore_upload_max_mb', 512));
        $maxKb = $maxMb * 1024;

        $this->validate([
            'restoreUploadFile' => ['required', 'file', 'max:'.$maxKb],
        ], [], [
            'restoreUploadFile' => 'فایل بک‌آپ',
        ]);

        /** @var TemporaryUploadedFile $upload */
        $upload = $this->restoreUploadFile;
        $sourcePath = $upload->getRealPath();
        if (! is_string($sourcePath) || $sourcePath === '') {
            Notification::make()->title('فایل آپلود نامعتبر است')->danger()->send();

            return;
        }

        try {
            $stagingBasename = app(DatabaseBackupService::class)->storeStagingRestoreUpload(
                $sourcePath,
                $upload->getClientOriginalName(),
            );
        } catch (Throwable $e) {
            Notification::make()
                ->title('فایل آپلود قابل بازیابی نیست')
                ->body($e->getMessage())
                ->danger()
                ->send();

            return;
        }

        $this->resetRestoreSession();
        $this->restorePendingSource = 'upload';
        $this->restoreStagingBasename = $stagingBasename;
        $this->restoreModalOpen = true;
        $this->restoreUploadFile = null;

        $this->sendRestoreOtp();
    }

    public function sendRestoreOtp(OtpService $otp): void
    {
        $phone = $this->adminPhoneForRestore($otp);

        $key = 'db-restore-otp-send:'.auth()->id();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'restoreOtpCode' => 'تلاش‌های زیاد برای ارسال کد. لطفاً بعداً دوباره امتحان کنید.',
            ]);
        }

        if ($otp->resendCooldownRemainingSeconds($phone) > 0) {
            $this->restoreMaskedPhone = $this->maskPhone($phone);
            $this->restoreOtpSentAt = time();

            return;
        }

        try {
            $otp->send($phone);
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages([
                'restoreOtpCode' => $e->getMessage(),
            ]);
        }

        RateLimiter::hit($key, 300);
        $this->restoreOtpCode = '';
        $this->restoreMaskedPhone = $this->maskPhone($phone);
        $this->restoreOtpSentAt = time();

        Notification::make()
            ->title('کد تأیید ارسال شد')
            ->body('همان کد ورود پیامکی (OTP) به شمارهٔ شما ارسال شد.')
            ->success()
            ->send();
    }

    public function confirmRestoreWithOtp(OtpService $otp, DatabaseRestoreService $restore): void
    {
        $phone = $this->adminPhoneForRestore($otp);

        $this->validate([
            'restoreOtpCode' => ['required', 'digits:'.config('shop.otp.length')],
        ], [
            'restoreOtpCode.required' => 'کد تأیید را وارد کنید.',
            'restoreOtpCode.digits' => 'کد تأیید باید '.config('shop.otp.length').' رقم باشد.',
        ]);

        $verifyKey = 'db-restore-otp-verify:'.auth()->id();

        if (RateLimiter::tooManyAttempts($verifyKey, 10)) {
            throw ValidationException::withMessages([
                'restoreOtpCode' => 'تلاش‌های زیاد. کد جدید درخواست کنید.',
            ]);
        }

        if (! $otp->verify($phone, $this->restoreOtpCode)) {
            RateLimiter::hit($verifyKey, 120);
            throw ValidationException::withMessages([
                'restoreOtpCode' => 'کد تأیید نامعتبر یا منقضی شده است.',
            ]);
        }

        $path = $this->resolvePendingRestorePath();
        if ($path === null) {
            $this->cancelRestoreModal();
            Notification::make()
                ->title('درخواست بازیابی نامعتبر')
                ->body('دوباره فایل یا نسخهٔ بک‌آپ را انتخاب کنید.')
                ->danger()
                ->send();

            return;
        }

        try {
            $restore->restoreFromPath($path, auth()->id());
        } catch (Throwable $e) {
            Notification::make()
                ->title('خطا در بازیابی دیتابیس')
                ->body($e->getMessage())
                ->danger()
                ->send();

            return;
        }

        $stagingToRemove = $this->restoreStagingBasename;
        $this->cancelRestoreModal();
        if ($stagingToRemove !== null) {
            $stagingPath = app(DatabaseBackupService::class)->resolveStagingUploadPath($stagingToRemove);
            if ($stagingPath !== null && is_file($stagingPath)) {
                @unlink($stagingPath);
            }
        }
        $this->refreshList();

        Notification::make()
            ->title('بازیابی دیتابیس انجام شد')
            ->body('قبل از بازیابی یک بک‌آپ خودکار با برچسب «قبل از بازیابی» ذخیره شد.')
            ->success()
            ->send();
    }

    public function cancelRestoreModal(): void
    {
        $this->cleanupStagingUpload();
        $this->resetRestoreSession();
    }

    public function formatSize(?int $bytes): string
    {
        return app(DatabaseBackupService::class)->formatFileSize($bytes);
    }

    protected function resetRestoreSession(): void
    {
        $this->restoreModalOpen = false;
        $this->restoreOtpCode = '';
        $this->restoreOtpSentAt = 0;
        $this->restoreMaskedPhone = '';
        $this->restorePendingSource = null;
        $this->restorePendingBasename = null;
        $this->restoreStagingBasename = null;
    }

    protected function cleanupStagingUpload(): void
    {
        if ($this->restoreStagingBasename === null) {
            return;
        }

        $path = app(DatabaseBackupService::class)->resolveStagingUploadPath($this->restoreStagingBasename);
        if ($path !== null && is_file($path)) {
            @unlink($path);
        }

        $this->restoreStagingBasename = null;
    }

    protected function resolvePendingRestorePath(): ?string
    {
        $backups = app(DatabaseBackupService::class);

        if ($this->restorePendingSource === 'server' && $this->restorePendingBasename !== null) {
            return $backups->resolvePathByBasename($this->restorePendingBasename);
        }

        if ($this->restorePendingSource === 'upload' && $this->restoreStagingBasename !== null) {
            return $backups->resolveStagingUploadPath($this->restoreStagingBasename);
        }

        return null;
    }

    protected function adminPhoneForRestore(OtpService $otp): string
    {
        $user = auth()->user();
        if ($user === null) {
            throw ValidationException::withMessages([
                'restoreOtpCode' => 'نشست کاربری منقضی شده است.',
            ]);
        }

        $phone = $otp->normalizePhone((string) ($user->phone ?? ''));
        if (! preg_match('/^09\d{9}$/', $phone)) {
            throw ValidationException::withMessages([
                'restoreOtpCode' => 'شمارهٔ موبایل حساب شما برای OTP تنظیم نشده است.',
            ]);
        }

        return $phone;
    }

    protected function maskPhone(string $phone): string
    {
        if (strlen($phone) !== 11) {
            return '09*********';
        }

        return substr($phone, 0, 4).'***'.substr($phone, -4);
    }

    protected function refreshList(
        ?DatabaseBackupService $databaseBackups = null,
        ?FilesBackupService $filesBackups = null,
    ): void {
        $databaseBackups ??= app(DatabaseBackupService::class);
        $filesBackups ??= app(FilesBackupService::class);

        $this->backupDirectory = $databaseBackups->backupDirectory();
        $this->backupEntries = $databaseBackups->listBackups($databaseBackups->keepCount() + 5);

        $time = (string) config('backup.database.schedule_time', '18:00');
        $tz = (string) config('backup.database.schedule_timezone', 'Asia/Tehran');
        $this->scheduleSummary = "هر روز ساعت {$time} ({$tz}) — نگه‌داری {$databaseBackups->keepCount()} نسخه آخر";

        $this->filesBackupDirectory = $filesBackups->backupDirectory();
        $this->filesBackupEntries = $filesBackups->listBackups($filesBackups->keepCount());

        $filesTime = (string) config('backup.files.schedule_time', '19:00');
        $filesTz = (string) config('backup.files.schedule_timezone', 'Asia/Tehran');
        $this->filesScheduleSummary = "هر روز ساعت {$filesTime} ({$filesTz}) — فقط {$filesBackups->keepCount()} نسخه آخر";

        $roots = $filesBackups->sourceRoots();
        $this->filesSourceSummary = $roots !== []
            ? implode('، ', $roots)
            : '—';
    }
}
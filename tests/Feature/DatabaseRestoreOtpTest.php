<?php

namespace Tests\Feature;

use App\Filament\Pages\ViewDatabaseBackups;
use App\Models\User;
use App\Services\Auth\OtpService;
use App\Services\Backup\DatabaseBackupService;
use App\Services\Backup\DatabaseRestoreService;
use App\Support\AdminAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

class DatabaseRestoreOtpTest extends TestCase
{
    use RefreshDatabase;

    protected string $backupDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->backupDir = storage_path('framework/testing/db-restore-'.uniqid('', true));
        Config::set('backup.database.directory', $this->backupDir);
        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', database_path('database.sqlite'));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->backupDir)) {
            File::deleteDirectory($this->backupDir);
        }

        parent::tearDown();
    }

    public function test_sqlite_restore_round_trip(): void
    {
        $backups = app(DatabaseBackupService::class);
        $backupPath = $backups->create(manual: true);

        $this->assertFileExists($backupPath);

        $restore = app(DatabaseRestoreService::class);
        $restore->restoreFromPath($backupPath, 1);

        $preRestore = collect(File::files($this->backupDir))
            ->map(fn (\SplFileInfo $f) => $f->getFilename())
            ->first(fn (string $name) => str_contains($name, '-pre-restore.'));

        $this->assertNotNull($preRestore);
    }

    public function test_confirm_restore_requires_valid_otp(): void
    {
        $admin = User::factory()->create([
            'is_admin' => true,
            'status' => true,
            'phone' => '09123456789',
        ]);
        AdminAccess::flushMemo();

        $backups = app(DatabaseBackupService::class);
        $backupPath = $backups->create(manual: true);
        $basename = basename($backupPath);

        Livewire::actingAs($admin)
            ->test(ViewDatabaseBackups::class)
            ->call('requestRestoreFromServer', $basename)
            ->assertSet('restoreModalOpen', true)
            ->set('restoreOtpCode', '000000')
            ->call('confirmRestoreWithOtp')
            ->assertHasErrors(['restoreOtpCode']);

        $otp = app(OtpService::class);
        $code = '123456';
        Cache::put('otp:phone:09123456789', $code, now()->addMinutes(5));

        Livewire::actingAs($admin)
            ->test(ViewDatabaseBackups::class)
            ->call('requestRestoreFromServer', $basename)
            ->set('restoreOtpCode', $code)
            ->call('confirmRestoreWithOtp')
            ->assertHasNoErrors();

        $this->assertFileExists($backupPath);
    }
}
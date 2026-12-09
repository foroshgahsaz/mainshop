<?php

namespace App\Services\Admin;

use App\Models\AdminEditLock;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class AdminRecordEditLockService
{
    public function ttlSeconds(): int
    {
        return max(60, (int) config('shop.admin_edit_lock.ttl_seconds', 120));
    }

    public function heartbeatIntervalSeconds(): int
    {
        return max(15, (int) config('shop.admin_edit_lock.heartbeat_seconds', 45));
    }

    public function acquire(Model $record, ?int $userId = null): AdminRecordEditLockResult
    {
        if (! $this->locksTableReady()) {
            return new AdminRecordEditLockResult(acquired: true);
        }

        $userId = $userId ?? auth()->id();
        if ($userId === null) {
            throw new RuntimeException('برای قفل ویرایش باید وارد شوید.');
        }

        return DB::transaction(function () use ($record, $userId) {
            $lock = AdminEditLock::query()
                ->where('lockable_type', $record->getMorphClass())
                ->where('lockable_id', $record->getKey())
                ->lockForUpdate()
                ->first();

            if ($lock === null) {
                $this->storeLock($record, $userId);

                return new AdminRecordEditLockResult(acquired: true);
            }

            if ((int) $lock->user_id === (int) $userId) {
                $lock->update(['heartbeat_at' => now()]);

                return new AdminRecordEditLockResult(acquired: true);
            }

            if ($this->isStale($lock)) {
                $lock->delete();
                $this->storeLock($record, $userId);

                return new AdminRecordEditLockResult(acquired: true);
            }

            return new AdminRecordEditLockResult(
                acquired: false,
                heldBy: $lock->user()->first(),
            );
        });
    }

    public function heartbeat(Model $record, ?int $userId = null): bool
    {
        if (! $this->locksTableReady()) {
            return true;
        }

        $userId = $userId ?? auth()->id();
        if ($userId === null) {
            return false;
        }

        $lock = $this->findLock($record);
        if ($lock === null) {
            return $this->acquire($record, $userId)->acquired;
        }

        if ((int) $lock->user_id !== (int) $userId) {
            return false;
        }

        $lock->update(['heartbeat_at' => now()]);

        return true;
    }

    public function release(Model $record, ?int $userId = null): void
    {
        if (! $this->locksTableReady()) {
            return;
        }

        $userId = $userId ?? auth()->id();
        if ($userId === null) {
            return;
        }

        AdminEditLock::query()
            ->where('lockable_type', $record->getMorphClass())
            ->where('lockable_id', $record->getKey())
            ->where('user_id', $userId)
            ->delete();
    }

    public function assertHeldByCurrentUser(Model $record, ?int $userId = null): void
    {
        if (! $this->locksTableReady()) {
            return;
        }

        $userId = $userId ?? auth()->id();
        if ($userId === null) {
            throw new RuntimeException('نشست ویرایش منقضی شده است.');
        }

        $lock = $this->findLock($record);
        if ($lock === null || $this->isStale($lock)) {
            throw new RuntimeException('نشست قفل ویرایش منقضی شده است. صفحه را دوباره باز کنید.');
        }

        if ((int) $lock->user_id !== (int) $userId) {
            $holder = $lock->user;
            $label = $this->holderLabel($holder);

            throw new RuntimeException(
                '«'.$label.'» هم‌اکنون این مورد را ویرایش می‌کند. ذخیره امکان‌پذیر نیست.'
            );
        }
    }

    public function holderLabel(?User $user): string
    {
        if ($user === null) {
            return 'کاربر دیگر';
        }

        $name = trim((string) ($user->name ?? ''));
        if ($name !== '') {
            return $name;
        }

        $phone = trim((string) ($user->phone ?? ''));

        return $phone !== '' ? $phone : 'کاربر #'.$user->id;
    }

    protected function locksTableReady(): bool
    {
        return once(fn (): bool => Schema::hasTable('admin_edit_locks'));
    }

    protected function findLock(Model $record): ?AdminEditLock
    {
        if (! $this->locksTableReady()) {
            return null;
        }

        return AdminEditLock::query()
            ->where('lockable_type', $record->getMorphClass())
            ->where('lockable_id', $record->getKey())
            ->first();
    }

    protected function isStale(AdminEditLock $lock): bool
    {
        return $lock->heartbeat_at->lte(now()->subSeconds($this->ttlSeconds()));
    }

    protected function storeLock(Model $record, int $userId): void
    {
        AdminEditLock::query()->create([
            'lockable_type' => $record->getMorphClass(),
            'lockable_id' => $record->getKey(),
            'user_id' => $userId,
            'heartbeat_at' => now(),
        ]);
    }
}
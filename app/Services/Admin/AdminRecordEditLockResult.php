<?php

namespace App\Services\Admin;

use App\Models\User;

final class AdminRecordEditLockResult
{
    public function __construct(
        public readonly bool $acquired,
        public readonly ?User $heldBy = null,
    ) {}
}
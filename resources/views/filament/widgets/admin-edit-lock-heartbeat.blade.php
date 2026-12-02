@php
    $interval = max(15, (int) config('shop.admin_edit_lock.heartbeat_seconds', 45));
@endphp

<div
    wire:poll.{{ $interval }}s="refreshAdminEditLockHeartbeat"
    class="sr-only"
    aria-hidden="true"
></div>
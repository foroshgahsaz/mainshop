<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_edit_locks', function (Blueprint $table) {
            $table->id();
            $table->string('lockable_type', 191);
            $table->unsignedBigInteger('lockable_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('heartbeat_at');
            $table->timestamps();

            $table->unique(['lockable_type', 'lockable_id']);
            $table->index('heartbeat_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_edit_locks');
    }
};
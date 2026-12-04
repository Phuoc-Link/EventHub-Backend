<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            // Giữ nội dung thông báo để người nhận đọc lại sau khi buổi bị xóa.
            $table->foreignId('schedule_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 32);
            $table->text('message');
            $table->dateTime('created_at');
            $table->dateTime('read_at')->nullable();

            $table->index(['recipient_id', 'created_at', 'id']);
            $table->index(['recipient_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('schedule_id')->constrained()->restrictOnDelete();
            $table->dateTime('registered_at');
            // Thời điểm người dùng hủy đăng ký, lưu theo UTC. NULL nghĩa là đăng ký còn hiệu lực.
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();

            // Mỗi người chỉ có một bản ghi cho mỗi buổi. Đăng ký lại dùng lại bản ghi này.
            $table->unique(['user_id', 'schedule_id']);
            $table->index(['user_id', 'cancelled_at']);
            $table->index(['schedule_id', 'cancelled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registrations');
    }
};

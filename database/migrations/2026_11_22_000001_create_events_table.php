<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creator_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 120);
            $table->text('description');
            $table->string('image_url')->nullable();
            // Thời điểm chủ hủy sự kiện, lưu theo UTC. NULL nghĩa là sự kiện chưa hủy.
            $table->dateTime('cancelled_at')->nullable();
            // Số phiên bản dùng để chặn biểu mẫu cũ ghi đè dữ liệu mới.
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->index(['creator_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};

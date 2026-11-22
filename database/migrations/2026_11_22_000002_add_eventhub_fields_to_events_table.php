<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('events')->exists()) {
            throw new RuntimeException('Bảng events hiện có dữ liệu từ lược đồ cũ, thiếu chủ sự kiện và nội dung. Cần bổ sung dữ liệu trước khi chuyển lược đồ.');
        }

        Schema::table('events', function (Blueprint $table) {
            $table->foreignId('creator_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 120);
            $table->text('description');
            $table->string('image_url')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->index(['creator_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropForeign(['creator_id']);
            $table->dropIndex(['creator_id', 'created_at']);
            $table->dropColumn(['creator_id', 'title', 'description', 'image_url', 'cancelled_at', 'version']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('schedules')->exists()) {
            throw new RuntimeException('Bảng schedules hiện có dữ liệu từ lược đồ cũ, thiếu sự kiện và lịch. Cần bổ sung dữ liệu trước khi chuyển lược đồ.');
        }

        Schema::table('schedules', function (Blueprint $table) {
            $table->foreignId('event_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('location', 200);
            $table->unsignedSmallInteger('capacity');
            $table->unique(['event_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::table('schedules', function (Blueprint $table) {
            $table->dropForeign(['event_id']);
            $table->dropUnique(['event_id', 'date']);
            $table->dropColumn(['event_id', 'date', 'start_time', 'end_time', 'location', 'capacity']);
        });
    }
};

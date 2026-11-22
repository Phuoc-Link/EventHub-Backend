<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('registrations')) {
            Schema::create('registrations', function (Blueprint $table) {
                $table->id();
                $table->timestamps();
                $this->eventHubColumns($table);
            });

            return;
        }

        if (DB::table('registrations')->exists()) {
            throw new RuntimeException('Bảng registrations hiện có dữ liệu từ lược đồ cũ, thiếu người dùng, buổi và thời điểm đăng ký. Cần bổ sung dữ liệu trước khi chuyển lược đồ.');
        }

        Schema::table('registrations', $this->eventHubColumns(...));
    }

    public function down(): void
    {
        if (! in_array('2026_11_15_133948_create_registrations_table', app('migration.repository')->getRan(), true)) {
            Schema::dropIfExists('registrations');

            return;
        }

        Schema::table('registrations', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropForeign(['schedule_id']);
            $table->dropUnique(['user_id', 'schedule_id']);
            $table->dropIndex(['user_id', 'cancelled_at']);
            $table->dropIndex(['schedule_id', 'cancelled_at']);
            $table->dropColumn(['user_id', 'schedule_id', 'registered_at', 'cancelled_at']);
        });
    }

    private function eventHubColumns(Blueprint $table): void
    {
        $table->foreignId('user_id')->constrained()->restrictOnDelete();
        $table->foreignId('schedule_id')->constrained()->restrictOnDelete();
        $table->dateTime('registered_at');
        $table->dateTime('cancelled_at')->nullable();
        $table->unique(['user_id', 'schedule_id']);
        $table->index(['user_id', 'cancelled_at']);
        $table->index(['schedule_id', 'cancelled_at']);
    }
};

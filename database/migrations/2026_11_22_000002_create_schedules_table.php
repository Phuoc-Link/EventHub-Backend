<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->restrictOnDelete();
            // Ngày và giờ lưu theo giờ Việt Nam. Mỗi sự kiện chỉ có một buổi trong một ngày.
            $table->date('date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('location', 200);
            $table->string('google_place_id', 512)->nullable();
            $table->unsignedSmallInteger('capacity');
            $table->timestamps();

            $table->unique(['event_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedules');
    }
};

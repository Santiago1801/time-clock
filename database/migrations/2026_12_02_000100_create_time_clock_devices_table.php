<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('time_clock_devices', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->char('token_hash', 64)->unique(); // SHA-256 of the device token
            $table->dateTime('last_used_at')->nullable(); // UTC
            $table->dateTime('revoked_at')->nullable(); // UTC
            // No foreign key: consumer apps keep users in different tables.
            $table->unsignedBigInteger('enrolled_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_clock_devices');
    }
};

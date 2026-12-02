<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('time_clock_credentials', function (Blueprint $table) {
            $table->id();
            // No foreign key: consumer apps keep users in different tables.
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('employee_code', 32)->unique();
            $table->string('pin_hash');
            $table->unsignedInteger('failed_attempts')->default(0);
            $table->dateTime('locked_until')->nullable(); // UTC
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_clock_credentials');
    }
};

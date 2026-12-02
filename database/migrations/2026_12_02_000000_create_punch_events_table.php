<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('punch_events', function (Blueprint $table) {
            $table->id();
            // No foreign key: consumer apps keep users in different tables.
            $table->unsignedBigInteger('user_id')->index();
            $table->string('type', 3); // in | out
            $table->dateTime('occurred_at'); // UTC
            $table->unsignedBigInteger('device_id')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('status', 20)->default('ok'); // ok | needs_review
            $table->timestamps();

            $table->index(['user_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('punch_events');
    }
};

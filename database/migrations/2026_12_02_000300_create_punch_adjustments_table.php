<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only corrections. Originals in `punch_events` are never edited.
        Schema::create('punch_adjustments', function (Blueprint $table) {
            $table->id();
            $table->string('action', 10); // add | void | retime | confirm
            // No foreign keys: consumer apps keep users in different tables.
            $table->unsignedBigInteger('user_id')->index(); // employee
            $table->unsignedBigInteger('punch_event_id')->nullable()->index(); // void | retime | confirm of an original
            $table->unsignedBigInteger('adjustment_id')->nullable()->index(); // void of an `add`
            $table->string('type', 3)->nullable(); // in | out, for add
            $table->dateTime('occurred_at')->nullable(); // UTC, for add | retime
            $table->string('reason', 500);
            $table->unsignedBigInteger('created_by'); // admin user id
            $table->timestamps(); // UTC, from the server Clock
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('punch_adjustments');
    }
};

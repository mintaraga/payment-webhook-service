<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->string('event_id', 100)->primary();
            $table->string('payload_hash', 64);
            $table->timestamp('received_at');
        });

        Schema::create('payment_receipts', function (Blueprint $table) {
            $table->string('payment_id', 100)->primary();
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3);
            $table->string('first_event_id', 100);
            $table->timestamp('recorded_at');
            $table->foreign('first_event_id')->references('event_id')->on('webhook_events');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_receipts');
        Schema::dropIfExists('webhook_events');
    }
};

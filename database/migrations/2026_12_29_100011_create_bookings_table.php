<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('user_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('showtime_id')->constrained()->restrictOnDelete();
            $table->string('customer_name')->nullable();
            $table->string('customer_phone', 20)->nullable()->index();
            $table->string('customer_email')->nullable();
            $table->string('channel', 20)->default('online');
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('subtotal')->comment('In paisa');
            $table->unsignedBigInteger('discount')->default(0)->comment('In paisa');
            $table->unsignedBigInteger('total')->comment('In paisa');
            $table->dateTime('confirmed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['showtime_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};

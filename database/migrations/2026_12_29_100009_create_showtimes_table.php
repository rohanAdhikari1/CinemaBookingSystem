<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('showtimes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('movie_id')->constrained()->restrictOnDelete();
            $table->foreignId('hall_id')->constrained()->restrictOnDelete();
            $table->dateTime('starts_at')->index();
            $table->dateTime('ends_at')->comment('Includes cleaning time');
            $table->dateTime('booking_opens_at')->comment('Start of advance booking');
            $table->dateTime('booking_closes_at');
            $table->string('format', 20)->default('2d');
            $table->string('language', 50)->nullable();
            $table->string('status', 20)->default('scheduled');
            $table->timestamps();

            $table->index(['hall_id', 'starts_at']);
            $table->index(['movie_id', 'starts_at']);
        });

        $this->preventOverlappingShowtimes();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('showtimes');
    }

    /**
     * Reject overlapping showtimes in the same hall. Only PostgreSQL supports this constraint.
     */
    private function preventOverlappingShowtimes(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        DB::statement(<<<'SQL'
            ALTER TABLE showtimes
            ADD CONSTRAINT showtimes_no_hall_overlap
            EXCLUDE USING gist (hall_id WITH =, tsrange(starts_at, ends_at) WITH &&)
            WHERE (status <> 'cancelled')
            SQL);
    }
};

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
        Schema::create('seats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hall_id')->constrained()->restrictOnDelete();
            $table->string('row_label', 5);
            $table->unsignedSmallInteger('number');
            $table->unsignedSmallInteger('grid_x');
            $table->unsignedSmallInteger('grid_y');
            $table->string('type', 20)->default('standard');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['hall_id', 'row_label', 'number']);
            $table->unique(['hall_id', 'grid_x', 'grid_y']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('seats');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Corrections to the egg stock: broken or eaten eggs (negative), eggs found or missed (positive).
        Schema::create('egg_adjustments', function (Blueprint $table) {
            $table->id();
            $table->date('adjusted_on');
            $table->integer('quantity'); // signed: +5 adds eggs, -3 removes eggs
            $table->text('reason');
            $table->foreignId('created_by_id')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('egg_adjustments');
    }
};

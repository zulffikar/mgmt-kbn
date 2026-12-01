<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per purchase (a lot of chicken feed). started_on and finished_on give how long it lasted.
        Schema::create('feed_purchases', function (Blueprint $table) {
            $table->id();
            $table->date('purchased_on');
            $table->decimal('quantity_kg', 8, 2);
            $table->unsignedBigInteger('price')->nullable(); // total, in rupiah; optional
            $table->text('notes')->nullable();
            $table->date('started_on')->nullable();
            $table->date('finished_on')->nullable();
            $table->timestamp('low_notified_at')->nullable(); // admins were told this lot is running low
            $table->foreignId('created_by_id')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feed_purchases');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A batch is one round of handing eggs to the members. The highest number is the running batch.
        Schema::create('egg_batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('number')->unique();
            $table->date('started_on');
            // Earlier rounds from before the app: only the date is known, not who got how many eggs.
            $table->boolean('is_archive')->default(false);
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::table('egg_distributions', function (Blueprint $table) {
            $table->foreignId('egg_batch_id')->nullable()->after('user_id')->constrained('egg_batches')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('egg_distributions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('egg_batch_id');
        });
        Schema::dropIfExists('egg_batches');
    }
};

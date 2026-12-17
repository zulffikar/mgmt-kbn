<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            // A report cannot be saved without the required tasks; optional ones (watering when it rains) may be left out.
            $table->boolean('is_required')->default(false)->after('is_active');
        });

        DB::table('tasks')->where('name', 'Memberi Makan dan Minum Ayam')->update(['is_required' => true]);

        if (DB::table('tasks')->exists() && ! DB::table('tasks')->where('name', 'Cuci Tempat Pakan dan Minum Ayam')->exists()) {
            DB::table('tasks')->insert([
                'name' => 'Cuci Tempat Pakan dan Minum Ayam',
                'sort' => (int) DB::table('tasks')->max('sort') + 1,
                'is_active' => true,
                'is_required' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn('is_required');
        });
    }
};

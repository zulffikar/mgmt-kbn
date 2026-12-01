<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            // When someone last pressed "Remind" for this shift. A shift can be reminded again after an hour.
            $table->timestamp('manual_reminded_at')->nullable()->after('reminded_at');
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn('manual_reminded_at');
        });
    }
};

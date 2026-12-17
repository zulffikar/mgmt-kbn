<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // any, morning, or evening: which sessions newly generated schedules give this member.
            $table->string('shift_preference', 10)->default('any')->after('on_schedule');
            // Away (for example out of town): their shifts in this range need a backup, and new schedules skip these days.
            $table->date('away_from')->nullable()->after('shift_preference');
            $table->date('away_until')->nullable()->after('away_from');
            $table->string('away_note')->nullable()->after('away_until');
        });

        Schema::table('shifts', function (Blueprint $table) {
            // The member asked everyone for a backup for this one shift.
            $table->timestamp('backup_requested_at')->nullable()->after('backup_note');
            $table->string('backup_request_note')->nullable()->after('backup_requested_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['shift_preference', 'away_from', 'away_until', 'away_note']);
        });

        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn(['backup_requested_at', 'backup_request_note']);
        });
    }
};

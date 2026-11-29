<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // false = the member turned email off; in-app notifications still arrive.
            $table->boolean('email_notifications')->default(true)->after('on_schedule');
            // Set when the member finished the first-login pop-up (real email, own password, email choice).
            $table->timestamp('onboarded_at')->nullable()->after('email_notifications');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['email_notifications', 'onboarded_at']);
        });
    }
};

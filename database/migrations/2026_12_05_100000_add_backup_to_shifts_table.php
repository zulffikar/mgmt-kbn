<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            // A member who covers the shift while the assigned member is away. The assigned member stays the owner.
            $table->foreignId('backup_user_id')->nullable()->after('assigned_user_id')->constrained('users')->nullOnDelete();
            $table->string('backup_note')->nullable()->after('backup_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('backup_user_id');
            $table->dropColumn('backup_note');
        });
    }
};

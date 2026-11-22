<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('schedule_months', function (Blueprint $table) {
            $table->id();
            $table->date('month')->unique(); // first day of the month
            $table->string('status')->default('draft'); // draft, published
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_month_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('session'); // morning, evening
            $table->time('starts_at');
            $table->time('ends_at');
            $table->foreignId('assigned_user_id')->constrained('users');
            $table->timestamps();

            $table->unique(['date', 'session']);
            $table->index('assigned_user_id');
        });

        Schema::create('shift_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('performed_by_id')->constrained('users'); // who actually did the shift
            $table->foreignId('reported_by_id')->constrained('users'); // who filled in the form
            $table->unsignedInteger('eggs_collected')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('shift_report_task', function (Blueprint $table) {
            $table->foreignId('shift_report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->constrained();
            $table->primary(['shift_report_id', 'task_id']);
        });

        Schema::create('egg_distributions', function (Blueprint $table) {
            $table->id();
            $table->date('distributed_on');
            $table->text('notes')->nullable();
            $table->foreignId('created_by_id')->constrained('users');
            $table->timestamps();
        });

        Schema::create('egg_distribution_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('egg_distribution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->unsignedInteger('quantity');
            $table->timestamps();

            $table->unique(['egg_distribution_id', 'user_id']);
        });

        Schema::create('swap_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requester_id')->constrained('users');
            $table->foreignId('requester_shift_id')->constrained('shifts')->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained('users');
            $table->foreignId('recipient_shift_id')->nullable()->constrained('shifts')->cascadeOnDelete(); // null = take over, no shift in return
            $table->string('status')->default('pending'); // pending, accepted, declined, cancelled, expired
            $table->text('message')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('swap_requests');
        Schema::dropIfExists('egg_distribution_items');
        Schema::dropIfExists('egg_distributions');
        Schema::dropIfExists('shift_report_task');
        Schema::dropIfExists('shift_reports');
        Schema::dropIfExists('shifts');
        Schema::dropIfExists('schedule_months');
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('settings');
    }
};

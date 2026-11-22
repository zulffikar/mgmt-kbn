<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A distribution used to be one round with a line per family (egg_distribution_items).
 * It is now one record per family: date, family, eggs, notes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('egg_distributions', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('distributed_on')->constrained();
            $table->unsignedInteger('quantity')->nullable()->after('user_id');
        });

        // The first line of a round goes into the round's own row, the others into copies of it.
        foreach (DB::table('egg_distributions')->get() as $round) {
            foreach (DB::table('egg_distribution_items')->where('egg_distribution_id', $round->id)->orderBy('id')->get() as $i => $item) {
                if ($i === 0) {
                    DB::table('egg_distributions')->where('id', $round->id)->update(['user_id' => $item->user_id, 'quantity' => $item->quantity]);
                } else {
                    DB::table('egg_distributions')->insert([
                        'distributed_on' => $round->distributed_on,
                        'user_id' => $item->user_id,
                        'quantity' => $item->quantity,
                        'notes' => $round->notes,
                        'created_by_id' => $round->created_by_id,
                        'created_at' => $round->created_at,
                        'updated_at' => $round->updated_at,
                    ]);
                }
            }
        }
        DB::table('egg_distributions')->whereNull('user_id')->delete(); // a round without lines held no eggs

        Schema::drop('egg_distribution_items');

        Schema::table('egg_distributions', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
            $table->unsignedInteger('quantity')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::create('egg_distribution_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('egg_distribution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->unsignedInteger('quantity');
            $table->timestamps();

            $table->unique(['egg_distribution_id', 'user_id']);
        });

        // One round with a single line per record (records are not merged back into rounds).
        foreach (DB::table('egg_distributions')->get() as $row) {
            DB::table('egg_distribution_items')->insert([
                'egg_distribution_id' => $row->id,
                'user_id' => $row->user_id,
                'quantity' => $row->quantity,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ]);
        }

        Schema::table('egg_distributions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn('quantity');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One row per game played on a deck; finished ones make up the history. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deck_id')->constrained()->cascadeOnDelete();
            // the game in the browser uses this to load the deck and send the result
            $table->string('token', 64)->unique();
            $table->string('status')->default('playing'); // playing -> finished
            $table->unsignedInteger('correct')->default(0);
            $table->unsignedInteger('total')->default(0);
            $table->unsignedTinyInteger('stars')->default(0);
            $table->json('results')->nullable(); // per computer: room, mode, correct, total
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plays');
    }
};

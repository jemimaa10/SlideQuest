<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('decks', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('original_name');
            $table->string('file_path');
            // queued -> processing -> review -> published, or failed
            $table->string('status')->default('queued');
            $table->text('error')->nullable();
            $table->string('extractor')->nullable();
            $table->json('slides')->nullable();   // every slide's text, for the review screen
            $table->json('pack')->nullable();     // the game pack (data/sample_pack.json format)
            $table->json('warnings')->nullable(); // what validation dropped or fixed
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('decks');
    }
};

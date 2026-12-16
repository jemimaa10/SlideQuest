<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sharing decks (many-to-many): a deck can be played by many users who joined it
 * with its share code, and a user can play many shared decks. The owner shares it
 * by turning on a share code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('decks', function (Blueprint $table) {
            $table->string('share_code', 12)->nullable()->unique()->after('status');
        });
        Schema::create('deck_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deck_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['deck_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deck_user');
        Schema::table('decks', function (Blueprint $table) {
            $table->dropUnique(['share_code']);
            $table->dropColumn('share_code');
        });
    }
};

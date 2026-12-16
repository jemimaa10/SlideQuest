<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Practice games: replay only what was missed in an earlier game. focus_slides
 * lists the slides whose items are played; practice games stay off the leaderboard.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plays', function (Blueprint $table) {
            $table->boolean('practice')->default(false)->after('map');
            $table->json('focus_slides')->nullable()->after('practice');
        });
    }

    public function down(): void
    {
        Schema::table('plays', function (Blueprint $table) {
            $table->dropColumn(['practice', 'focus_slides']);
        });
    }
};

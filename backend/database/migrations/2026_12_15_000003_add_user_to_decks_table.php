<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Decks now belong to the user who uploaded them (one user, many decks), and are
 * played on the website instead of being published to a public list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('decks', function (Blueprint $table) {
            // nullable only so decks uploaded before accounts existed survive the migration
            $table->foreignId('user_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });
        DB::table('decks')->where('status', 'published')->update(['status' => 'ready']);
        Schema::table('decks', function (Blueprint $table) {
            $table->dropColumn('published_at');
        });
    }

    public function down(): void
    {
        Schema::table('decks', function (Blueprint $table) {
            $table->timestamp('published_at')->nullable();
        });
        DB::table('decks')->where('status', 'ready')->update(['status' => 'published']);
        Schema::table('decks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};

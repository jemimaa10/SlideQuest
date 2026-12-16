<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Classes: a lecturer (the class's user) makes a class, students join it with its
 * code (classroom_user, many-to-many) and play the decks the lecturer gave it
 * (classroom_deck, many-to-many). The lecturer sees everyone's scores.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classrooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('code', 12)->unique();
            $table->timestamps();
        });
        Schema::create('classroom_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['classroom_id', 'user_id']);
        });
        Schema::create('classroom_deck', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deck_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['classroom_id', 'deck_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classroom_deck');
        Schema::dropIfExists('classroom_user');
        Schema::dropIfExists('classrooms');
    }
};

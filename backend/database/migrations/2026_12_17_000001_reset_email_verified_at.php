<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Older versions marked an email verified on every Google login, even after the
 * address was changed on the profile page, so the flag can't be trusted. It is
 * only used to decide whether Google login may link to an account; Google login
 * sets it again for the address Google checks.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->update(['email_verified_at' => null]);
    }

    public function down(): void
    {
        // the old values were not trustworthy, so there is nothing to restore
    }
};

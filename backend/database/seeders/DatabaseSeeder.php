<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** A demo account: log in as "demo" (or demo@slidequest.test) with the password "password". */
    public function run(): void
    {
        $user = User::firstOrCreate(
            ['username' => 'demo'],
            ['name' => 'Demo Student', 'email' => 'demo@slidequest.test', 'password' => env('DEMO_PASSWORD', 'password')],
        );
        $user->profile()->firstOrCreate([], ['institution' => 'BINUS University', 'major' => 'Computer Science', 'locale' => 'id']);
    }
}

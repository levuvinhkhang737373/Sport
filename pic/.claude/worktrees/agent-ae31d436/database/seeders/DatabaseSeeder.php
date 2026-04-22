<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['username' => 'admin'],
            [
                'name' => 'Administrator',
                'email' => 'admin@example.com',
                'role' => 'admin',
                'password' => Hash::make('12345678'),
            ]
        );

        User::query()->updateOrCreate(
            ['username' => 'member'],
            [
                'name' => 'Member',
                'email' => 'member@example.com',
                'role' => 'member',
                'password' => Hash::make('12345678'),
            ]
        );

        $this->call(TournamentSeeder::class);
    }
}

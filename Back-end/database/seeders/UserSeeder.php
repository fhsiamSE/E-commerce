<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $adminEmail = config('app.seed_admin.email');
        $adminPassword = config('app.seed_admin.password');

        if ($adminEmail && $adminPassword) {
            // firstOrCreate: running the seeder again never resets the password.
            User::firstOrCreate(
                ['email' => $adminEmail],
                [
                    'name' => 'Admin User',
                    'password' => Hash::make($adminPassword),
                    'role' => 'admin',
                    'email_verified_at' => now(),
                ]
            );
        } else {
            $this->command?->warn('Admin not seeded: set SEED_ADMIN_EMAIL and SEED_ADMIN_PASSWORD in .env.');
        }

        // Demo accounts have publicly known passwords, so never create them on a live site.
        if (!app()->environment(['local', 'testing'])) {
            return;
        }

        User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => Hash::make('password123'),
            'address' => 'Dhaka, Bangladesh',
            'phone_number' => '01700000000',
        ]);

        User::create([
            'name' => 'Siam Hossain',
            'email' => 'siam@example.com',
            'password' => Hash::make('password123'),
            'address' => 'Dhaka, Bangladesh',
            'phone_number' => '01800000000',
        ]);

        User::create([
            'name' => 'Demo User',
            'email' => 'demo@example.com',
            'password' => Hash::make('password123'),
            'address' => 'Chittagong, Bangladesh',
            'phone_number' => '01900000000',
        ]);
    }
}
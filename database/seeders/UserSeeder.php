<?php

namespace Database\\Seeders;

use Illuminate\\Database\\Seeder;
use Illuminate\\Support\\Facades\\Hash;
use App\\Models\\User;

class UserSeeder extends Seeder
{
    /**
     * Seed an administrator only when explicit environment credentials exist.
     */
    public function run()
    {
        $email = env('ADMIN_EMAIL');
        $password = env('ADMIN_PASSWORD');

        if (!$email || !$password) {
            return;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12) {
            throw new \\RuntimeException('Set a valid ADMIN_EMAIL and an ADMIN_PASSWORD of at least 12 characters.');
        }

        User::updateOrCreate(
            ['email' => $email],
            ['name' => 'Administrator', 'password' => Hash::make($password)]
        );
    }
}

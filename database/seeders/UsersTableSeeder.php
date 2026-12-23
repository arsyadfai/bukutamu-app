<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UsersTableSeeder extends Seeder
{
    /**
     * Create an initial administrator only when explicit credentials are
     * supplied through the deployment environment. Never seed a known password.
     */
    public function run()
    {
        $email = config('admin.email');
        $password = config('admin.password');

        if (!$email || !$password) {
            return;
        }

        if (strlen($password) < 12 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('ADMIN_EMAIL must be valid and ADMIN_PASSWORD must contain at least 12 characters.');
        }

        DB::table('users')->updateOrInsert(
            ['email' => $email],
            [
                'name' => 'Administrator',
                'password' => Hash::make($password),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }
}

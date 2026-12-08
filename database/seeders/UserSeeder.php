<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        User::create([
            'username' => 'super.admin',
            'firstName' => 'POS',
            'lastName' => 'Admin',
            'email' => 'admin@gmail.com',
            'password' => Hash::make('admin@168'),
            'email_verified_at' => now(),
            'isActive' => true,
            'phoneNumber' => '012345678',
            'isSuperAdmin' => true
        ]);
    }
}

<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Activitylog\Facades\Activity;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Activity::withoutLogging(function (): void {
            $user = User::firstOrCreate([
                'email' => 'wpamin5@gmail.com',
            ], [
                'name' => 'Super Admin',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
            ]);

            $user->syncRoles([UserRole::SuperAdmin->value]);
        });
    }
}

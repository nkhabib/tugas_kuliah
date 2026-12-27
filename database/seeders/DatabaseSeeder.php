<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            UserSeeder::class,
            CategorySeeder::class,
            SiteSettingSeeder::class,
            AdvertisementSeeder::class,
        ]);

        $accounts = [
            [
                'name' => 'Super Admin',
                'email' => 'superadmin@example.com',
                'role' => UserRole::SuperAdmin,
            ],
            [
                'name' => 'Admin',
                'email' => 'admin@example.com',
                'role' => UserRole::Admin,
            ],
            [
                'name' => 'Editor',
                'email' => 'editor@example.com',
                'role' => UserRole::Editor,
            ],
            [
                'name' => 'Creator',
                'email' => 'creator@example.com',
                'role' => UserRole::Creator,
            ],
        ];

        foreach ($accounts as $account) {
            $user = User::query()->firstOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'email_verified_at' => now(),
                    'password' => 'password',
                ],
            );

            $user->syncRoles([$account['role']->value]);
        }
    }
}

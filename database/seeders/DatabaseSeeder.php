<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RoleAndPermissionSeeder::class);

        /** @var User $admin */
        $admin = User::query()->firstOrCreate(
            ['email' => (string) config('seeding.admin_email')],
            [
                'name' => (string) config('seeding.admin_name'),
                'password' => (string) config('seeding.admin_password'),
                'email_verified_at' => now(),
            ]
        );

        $admin->syncRoles(['admin']);
    }
}

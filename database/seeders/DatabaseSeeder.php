<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    /**
     * Creates the admin account from SEED_ADMIN_* (see config/store.php).
     * Outside production it also seeds a staff account and demo data.
     */
    public function run(): void
    {
        $this->seedUser('admin', Role::Admin);

        if (! app()->isProduction()) {
            $this->seedUser('staff', Role::Staff);
            $this->call(DemoSeeder::class);
        }
    }

    private function seedUser(string $key, Role $role): void
    {
        /** @var array{name: string, email: ?string, password: ?string} $account */
        $account = config("store.seed.$key");

        if (blank($account['email']) || blank($account['password'])) {
            if ($role === Role::Admin) {
                throw new RuntimeException('Set SEED_ADMIN_EMAIL and SEED_ADMIN_PASSWORD in .env before seeding.');
            }

            return;
        }

        User::query()->updateOrCreate(
            ['email' => $account['email']],
            ['name' => $account['name'], 'password' => $account['password'], 'role' => $role],
        );
    }
}

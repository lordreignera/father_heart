<?php

namespace Database\Seeders;

use App\Models\User;
use Database\Seeders\Concerns\SeedsOnlyNewDatabase;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

class SuperAdminSeeder extends Seeder
{
    use SeedsOnlyNewDatabase;

    public function run(): void
    {
        $this->assertNewDatabase();

        $name = trim((string) config('admin.name'));
        $email = trim((string) config('admin.email'));
        $password = (string) config('admin.password');

        if ($name === '' && $this->command) {
            $name = trim((string) $this->command->ask('Super administrator name', 'Cedar'));
        }

        while (! filter_var($email, FILTER_VALIDATE_EMAIL) && $this->command) {
            $email = trim((string) $this->command->ask('Super administrator email'));
        }

        if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Provide SUPER_ADMIN_NAME and a valid SUPER_ADMIN_EMAIL in .env, or run this seeder interactively.');
        }

        $existing = User::where('email', $email)->first();

        if ($existing && ! $existing->isSuperAdmin()) {
            throw new LogicException('That email belongs to a non-admin user. No account or role was changed; review the account manually.');
        }

        if (! $existing && strlen($password) < 12) {
            if (! $this->command) {
                throw new InvalidArgumentException('Set SUPER_ADMIN_PASSWORD in .env or run this seeder interactively to enter a password.');
            }

            do {
                $password = (string) $this->command->secret('Super administrator password (at least 12 characters)');
                $confirmation = (string) $this->command->secret('Confirm password');
                if ($password !== $confirmation || strlen($password) < 12) {
                    $this->command->error('Passwords must match and be at least 12 characters.');
                    $password = '';
                }
            } while (strlen($password) < 12);
        }

        DB::transaction(function () use ($name, $email, $password): void {
            $this->call(RoleSeeder::class);

            $user = User::firstOrCreate(['email' => $email], [
                'name' => $name,
                'password' => $password,
            ]);

            if (! $user->wasRecentlyCreated && ! $user->isSuperAdmin()) {
                throw new LogicException('The admin email was claimed by another user during seeding; no role was assigned.');
            }

            // Rerunning this seeder never changes an existing name or password.
            $user->assignRole('Super Administrator');
        });
    }
}

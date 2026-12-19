<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

final class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('auth.seed.email');
        $password = config('auth.seed.password');

        // config(), not env(): after `config:cache` — which both CI and
        // `composer setup:production` run — env() returns null, and this would
        // insert a null into a NOT NULL column.
        if (! is_string($email) || $email === '') {
            throw new RuntimeException('DEFAULT_USER_EMAIL is not set; cannot seed the administrator.');
        }

        if (User::query()->where('email', $email)->exists()) {
            return;
        }

        if ((! is_string($password) || $password === '') && app()->isLocal()) {
            $password = Str::password(16);

            $this->command?->warn("Seeded {$email} with the generated password: {$password}");
        }

        if (! is_string($password) || $password === '') {
            throw new RuntimeException('DEFAULT_USER_PASSWORD is not set; cannot seed the administrator.');
        }

        if (! app()->environment('local', 'testing')) {
            $knownWeak = ['password', '12345678', 'admin', 'secret'];

            if (mb_strlen($password) < 12 || in_array(mb_strtolower($password), $knownWeak, true)) {
                throw new RuntimeException('DEFAULT_USER_PASSWORD is too weak for this environment; use at least 12 characters.');
            }
        }

        User::query()->create([
            'email' => $email,
            'name' => 'Admin',
            'password' => bcrypt($password),
        ]);
    }
}

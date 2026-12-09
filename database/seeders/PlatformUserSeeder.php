<?php

namespace Database\Seeders;

use App\Domain\Platform\Models\PlatformUser;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * First platform operator. Email/password come from the environment; when no password
 * is configured a random one is generated and printed once (never logged).
 */
class PlatformUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('PLATFORM_ADMIN_EMAIL', 'platform@pokeun.test');

        if (PlatformUser::where('email', $email)->exists()) {
            return;
        }

        $password = env('PLATFORM_ADMIN_PASSWORD') ?: Str::password(20);

        PlatformUser::create([
            'name' => 'Platform Owner',
            'email' => $email,
            'password' => $password,
            'role' => 'owner',
            'status' => 'active',
        ]);

        if ($this->command && ! env('PLATFORM_ADMIN_PASSWORD')) {
            $this->command->warn("Platform operator created: {$email}");
            $this->command->warn("One-time password (shown once, store it safely): {$password}");
        }
    }
}

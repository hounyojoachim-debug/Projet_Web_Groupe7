<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database without committing credentials to the repository.
     */
    public function run(): void
    {
        $adminEmail = env('SEED_ADMIN_EMAIL', 'admin@school-presence.local');
        $adminName = env('SEED_ADMIN_NAME', 'Administrateur');
        $configuredPassword = env('SEED_ADMIN_PASSWORD');
        $adminPassword = is_string($configuredPassword) && $configuredPassword !== ''
            ? $configuredPassword
            : Str::password(16);

        $admin = User::query()->firstOrNew(['email' => $adminEmail]);
        $isNewAdmin = ! $admin->exists;

        $admin->fill([
            'name' => $adminName,
            'role' => 'admin',
            'password' => Hash::make($adminPassword),
        ])->save();

        if ($isNewAdmin && (! is_string($configuredPassword) || $configuredPassword === '')) {
            $this->command?->warn("Compte admin créé : {$adminEmail} | Mot de passe temporaire : {$adminPassword}");
        }

        AcademicYear::query()->firstOrCreate(
            ['name' => '2026-2027'],
            [
                'starts_on' => '2026-09-01',
                'ends_on' => '2027-06-30',
                'is_current' => true,
            ]
        );
    }
}

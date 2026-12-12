<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_is_idempotent_and_creates_admin_and_academic_year(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('users', [
            'email' => 'admin@school-presence.local',
            'role' => 'admin',
        ]);
        $this->assertSame(1, User::where('role', 'admin')->count());

        $this->assertDatabaseHas('academic_years', [
            'name' => '2026-2027',
            'is_current' => true,
        ]);
    }
}

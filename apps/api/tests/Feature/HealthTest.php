<?php

namespace Tests\Feature;

use App\Models\Region;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_reports_real_database_connection(): void
    {
        $res = $this->getJson('/api/v1/health');

        $res->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database.connected', true);

        // It must be the isolated test database, never `nu`.
        $this->assertSame('nu_test', $res->json('checks.database.database'));
    }

    public function test_regions_endpoint_returns_active_public_regions(): void
    {
        Region::create([
            'level' => 'governorate',
            'code' => 'C',
            'name_ar' => 'القاهرة',
            'name_en' => 'Cairo',
            'is_active' => true,
        ]);
        Region::create([
            'level' => 'city',
            'code' => 'X',
            'name_ar' => 'غير نشطة',
            'name_en' => 'Inactive',
            'is_active' => false,
        ]);

        $this->getJson('/api/v1/regions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name_en', 'Cairo')
            ->assertJsonMissing(['name_en' => 'Inactive']);
    }

    public function test_ping_requires_authentication(): void
    {
        $this->getJson('/api/v1/ping')->assertStatus(401);
    }
}
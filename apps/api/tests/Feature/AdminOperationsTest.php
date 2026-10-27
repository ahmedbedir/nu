<?php

namespace Tests\Feature;

use App\Domain\Coverage\Services\CoverageService;
use App\Domain\Financials\Services\PayoutService;
use App\Models\Permission;
use App\Models\ProfessionalCredential;
use App\Models\ProfessionalProfile;
use App\Models\ProviderServiceApproval;
use App\Models\Region;
use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Payout batches, coverage simulation and administrative gates. */
class AdminOperationsTest extends TestCase
{
    use RefreshDatabase;

    private function staff(array $permissions): User
    {
        $user = User::factory()->create();
        $role = Role::create([
            'code' => 'staff_'.substr(md5(implode(',', $permissions)), 0, 8),
            'name_ar' => 'موظف', 'name_en' => 'Staff', 'scope' => 'staff', 'is_system' => false,
        ]);

        $ids = [];
        foreach ($permissions as $code) {
            $ids[] = Permission::firstOrCreate(['code' => $code], [
                'name_ar' => $code, 'name_en' => $code, 'group' => 'admin',
            ])->id;
        }

        $role->permissions()->sync($ids);
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_customer_token_is_rejected_from_admin_finance(): void
    {
        $customer = User::factory()->create();
        Sanctum::actingAs($customer);

        $this->getJson('/api/v1/admin/finance/refunds')->assertStatus(403);
        $this->getJson('/api/v1/admin/audit-events')->assertStatus(403);
    }

    public function test_finance_queue_lists_are_permission_gated_and_empty_when_clean(): void
    {
        $finance = $this->staff(['finance.view']);
        Sanctum::actingAs($finance);

        $this->getJson('/api/v1/admin/finance/refunds')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/finance/disputes')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_payout_batch_requires_payout_permission(): void
    {
        $viewer = $this->staff(['finance.view']);
        Sanctum::actingAs($viewer);

        $this->postJson('/api/v1/admin/finance/payout-batches', [
            'period_start' => now()->subMonth()->toDateString(),
            'period_end' => now()->toDateString(),
        ])->assertStatus(403);
    }

    public function test_payout_batch_builds_and_approves_with_two_permissions(): void
    {
        $builder = $this->staff(['finance.payout']);
        Sanctum::actingAs($builder);

        $created = $this->postJson('/api/v1/admin/finance/payout-batches', [
            'period_start' => now()->subMonth()->toDateString(),
            'period_end' => now()->toDateString(),
        ])->assertCreated();

        $publicId = $created->json('batch.public_id');
        $this->assertSame('draft', $created->json('batch.status'));

        $approved = $this->postJson("/api/v1/admin/finance/payout-batches/{$publicId}/approve")->assertOk();
        $this->assertSame('approved', $approved->json('batch.status'));
    }

    public function test_coverage_simulation_blocks_region_without_supply(): void
    {
        $staff = $this->staff(['ops.dashboard']);
        $region = Region::create([
            'level' => 'city', 'name_ar' => 'المعادي', 'name_en' => 'Maadi',
            'center_lat' => 29.9602, 'center_lng' => 31.2569, 'is_active' => true,
        ]);

        Sanctum::actingAs($staff);

        $res = $this->postJson('/api/v1/admin/coverage/simulate', [
            'region_public_id' => $region->public_id,
            'service_code' => 'vitals_check',
            'minimum' => 2,
            'activate' => true,
        ])->assertOk();

        $this->assertFalse($res->json('simulation.bookable'));
        $this->assertFalse($res->json('activated'));
        $this->assertContains('insufficient_verified_supply', $res->json('simulation.reasons'));
    }

    public function test_coverage_simulation_activates_when_supply_is_online(): void
    {
        $staff = $this->staff(['ops.dashboard']);
        $region = Region::create([
            'level' => 'city', 'name_ar' => 'المعادي', 'name_en' => 'Maadi',
            'center_lat' => 29.9602, 'center_lng' => 31.2569, 'is_active' => true,
        ]);
        $service = Service::factory()->create(['code' => 'vitals_check']);

        foreach ([0, 1] as $i) {
            $profile = ProfessionalProfile::factory()->create([
                'profession_id' => $service->profession_id,
                'status' => 'active',
                'home_lat' => 29.9602 + ($i / 1000),
                'home_lng' => 31.2569,
            ]);
            ProfessionalCredential::factory()->create(['professional_profile_id' => $profile->id]);
            ProviderServiceApproval::create([
                'professional_profile_id' => $profile->id,
                'service_code' => 'vitals_check',
                'status' => 'approved',
                'approved_at' => now(),
            ]);
            \App\Models\ProviderPresence::create([
                'professional_profile_id' => $profile->id,
                'status' => 'online',
                'latitude' => 29.9602,
                'longitude' => 31.2569,
                'captured_at' => now(),
            ]);
        }

        Sanctum::actingAs($staff);

        $res = $this->postJson('/api/v1/admin/coverage/simulate', [
            'region_public_id' => $region->public_id,
            'service_code' => 'vitals_check',
            'minimum' => 2,
            'activate' => true,
        ])->assertOk();

        $this->assertTrue($res->json('simulation.bookable'));
        $this->assertTrue($res->json('activated'));
    }

    public function test_audit_view_returns_chain_integrity(): void
    {
        $officer = $this->staff(['audit.view']);
        Sanctum::actingAs($officer);

        $res = $this->getJson('/api/v1/admin/audit-events')->assertOk();
        $this->assertTrue($res->json('chain_intact'));
    }

    public function test_privacy_request_handling_requires_permission(): void
    {
        $customer = User::factory()->create();
        Sanctum::actingAs($customer);

        $created = $this->postJson('/api/v1/privacy-requests', ['type' => 'access'])->assertCreated();
        $id = $created->json('request.public_id');

        $this->postJson("/api/v1/admin/privacy-requests/{$id}/handle", ['state' => 'reviewing'])->assertStatus(403);

        $officer = $this->staff(['privacy.requests.manage']);
        Sanctum::actingAs($officer);

        $this->postJson("/api/v1/admin/privacy-requests/{$id}/handle", [
            'state' => 'fulfilled',
            'resolution' => 'تم تصدير البيانات للعميل',
        ])->assertOk()->assertJsonPath('request.state', 'fulfilled');
    }
}
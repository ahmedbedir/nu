<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ProfessionalProfile;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitProcedure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Clinical documentation rules (T-038): append-only corrections and the rule that
 * nothing can be documented before the verified session starts.
 */
class ProcedureDocumentationTest extends TestCase
{
    use RefreshDatabase;

    private function scenario(bool $started = true): array
    {
        $customer = User::factory()->create();
        $providerAccount = User::factory()->create();
        $profile = ProfessionalProfile::factory()->create(['user_id' => $providerAccount->id]);

        $booking = Booking::factory()->create([
            'customer_user_id' => $customer->id,
            'professional_profile_id' => $profile->id,
            'state' => 'confirmed',
            'confirmed_at' => now(),
        ]);

        $visit = Visit::create([
            'booking_id' => $booking->id,
            'professional_profile_id' => $profile->id,
            'state' => $started ? 'in_session' : 'scheduled',
            'arrival_claimed_at' => $started ? now() : null,
            'arrival_confirmed_at' => $started ? now() : null,
            'session_started_at' => $started ? now() : null,
        ]);

        return [$customer, $providerAccount, $visit];
    }

    public function test_procedure_cannot_be_documented_before_the_session_starts(): void
    {
        [, $providerAccount, $visit] = $this->scenario(started: false);

        Sanctum::actingAs($providerAccount);
        $this->postJson("/api/v1/visits/{$visit->public_id}/procedures", [
            'code' => 'dressing',
            'name_ar' => 'غيار',
            'name_en' => 'Dressing',
        ])->assertStatus(409)->assertJsonPath('code', 'session_not_started');
    }

    public function test_provider_records_a_procedure_during_the_session(): void
    {
        [, $providerAccount, $visit] = $this->scenario();

        Sanctum::actingAs($providerAccount);
        $this->postJson("/api/v1/visits/{$visit->public_id}/procedures", [
            'code' => 'dressing',
            'name_ar' => 'غيار جرح',
            'name_en' => 'Wound dressing',
            'notes' => 'تم التنظيف والتغطية',
            'minutes' => 20,
        ])->assertCreated();

        $this->assertDatabaseHas('visit_procedures', ['visit_id' => $visit->id, 'code' => 'dressing']);
    }

    public function test_T038_correction_preserves_the_original_snapshot(): void
    {
        [, $providerAccount, $visit] = $this->scenario();

        $procedure = VisitProcedure::create([
            'visit_id' => $visit->id,
            'code' => 'dressing',
            'name_ar' => 'غيار جرح',
            'name_en' => 'Wound dressing',
            'notes' => 'ملاحظة أصلية',
        ]);

        Sanctum::actingAs($providerAccount);
        $this->postJson("/api/v1/visits/{$visit->public_id}/procedures/{$procedure->public_id}/correct", [
            'notes' => 'ملاحظة مصححة',
            'reason' => 'خطأ في الوصف',
        ])->assertOk()->assertJsonPath('original_preserved', true);

        $this->assertSame('ملاحظة مصححة', $procedure->fresh()->notes);

        $correction = \App\Models\VisitProcedureCorrection::query()->firstOrFail();
        $this->assertStringContainsString('ملاحظة أصلية', $correction->original_snapshot);
        $this->assertSame('خطأ في الوصف', $correction->reason);
    }

    public function test_customer_cannot_write_procedures_or_corrections(): void
    {
        [$customer, $providerAccount, $visit] = $this->scenario();

        $procedure = VisitProcedure::create([
            'visit_id' => $visit->id,
            'code' => 'dressing', 'name_ar' => 'غيار', 'name_en' => 'Dressing', 'notes' => 'x',
        ]);

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/visits/{$visit->public_id}/procedures", [
            'code' => 'x', 'name_ar' => 'x', 'name_en' => 'x',
        ])->assertStatus(403);

        $this->postJson("/api/v1/visits/{$visit->public_id}/procedures/{$procedure->public_id}/correct", [
            'notes' => 'y', 'reason' => 'z',
        ])->assertStatus(403);
    }

    public function test_customer_can_read_procedures_for_their_own_visit(): void
    {
        [$customer, , $visit] = $this->scenario();

        VisitProcedure::create([
            'visit_id' => $visit->id,
            'code' => 'dressing', 'name_ar' => 'غيار', 'name_en' => 'Dressing',
        ]);

        Sanctum::actingAs($customer);
        $this->getJson("/api/v1/visits/{$visit->public_id}/procedures")->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_unrelated_account_cannot_read_procedures(): void
    {
        [, , $visit] = $this->scenario();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/visits/{$visit->public_id}/procedures")->assertStatus(403);
    }

    public function test_handover_records_the_procedures_done(): void
    {
        [, $providerAccount, $visit] = $this->scenario();

        VisitProcedure::create([
            'visit_id' => $visit->id,
            'code' => 'dressing', 'name_ar' => 'غيار', 'name_en' => 'Dressing',
        ]);

        Sanctum::actingAs($providerAccount);
        $this->postJson("/api/v1/visits/{$visit->public_id}/handover", [
            'summary' => 'الحالة مستقرة، تم الغيار، لا شكاوى.',
            'to_professional_name' => 'أ. سارة',
        ])->assertCreated();

        $handover = \App\Models\ClinicalHandover::query()->firstOrFail();
        $this->assertSame(['dressing'], $handover->procedures_done);
    }
}
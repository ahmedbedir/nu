<?php

namespace Tests\Feature;

use App\Domain\Booking\Services\CancellationService;
use App\Domain\Subscriptions\Services\SubscriptionService;
use App\Models\Booking;
use App\Models\ChatConversation;
use App\Models\CustomerSubscription;
use App\Models\Patient;
use App\Models\PatientAddress;
use App\Models\ProfessionalProfile;
use App\Models\Review;
use App\Models\SubscriptionPlan;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Cancellation phases (T-051), review gating (T-039), chat scope, subscription
 * consumption idempotency (T-043) and support ticket scoping.
 */
class LifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function bookingWithVisit(bool $departed = false, bool $arrived = false): array
    {
        $customer = User::factory()->create();
        $profile = ProfessionalProfile::factory()->create();

        $booking = Booking::factory()->create([
            'customer_user_id' => $customer->id,
            'professional_profile_id' => $profile->id,
            'state' => 'confirmed',
            'confirmed_at' => now(),
        ]);

        $visit = Visit::create([
            'booking_id' => $booking->id,
            'professional_profile_id' => $profile->id,
            'state' => $arrived ? 'arrival_claimed' : ($departed ? 'en_route' : 'scheduled'),
            'departed_at' => $departed ? now()->subMinutes(10) : null,
            'arrival_claimed_at' => $arrived ? now()->subMinutes(2) : null,
        ]);

        return [$customer, $profile, $booking, $visit];
    }

    public function test_T051_free_cancellation_before_departure(): void
    {
        [$customer, , $booking] = $this->bookingWithVisit();

        $quote = app(CancellationService::class)->quote($booking);

        $this->assertSame('before_departure', $quote['phase']);
        $this->assertSame('0.00', $quote['fee']);
    }

    public function test_T051_fee_after_departure(): void
    {
        [, , $booking] = $this->bookingWithVisit(departed: true);

        $quote = app(CancellationService::class)->quote($booking);

        $this->assertSame('en_route', $quote['phase']);
        $this->assertNotSame('0.00', $quote['fee']);
    }

    public function test_T051_fee_after_arrival_claim(): void
    {
        [, , $booking] = $this->bookingWithVisit(arrived: true);

        $this->assertSame('arrived', app(CancellationService::class)->quote($booking)['phase']);
    }

    public function test_customer_cancellation_releases_the_provider_hold(): void
    {
        [$customer, , $booking] = $this->bookingWithVisit();

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/bookings/{$booking->public_id}/cancel", ['reason' => 'changed plans'])
            ->assertOk()
            ->assertJsonPath('booking.state', 'cancelled_customer');

        $this->assertSame(0, $booking->holds()->where('status', 'active')->count());
    }

    public function test_T039_review_requires_a_completed_visit(): void
    {
        [$customer, , $booking] = $this->bookingWithVisit();

        Sanctum::actingAs($customer);

        $this->postJson("/api/v1/bookings/{$booking->public_id}/reviews", ['overall' => 5])
            ->assertStatus(409)
            ->assertJsonPath('code', 'visit_not_completed');
    }

    public function test_review_is_created_pending_and_not_published_before_moderation(): void
    {
        [$customer, $profile, $booking] = $this->bookingWithVisit();
        $booking->update(['state' => 'provider_completed']);

        Sanctum::actingAs($customer);
        $res = $this->postJson("/api/v1/bookings/{$booking->public_id}/reviews", [
            'overall' => 4,
            'comment' => 'كانت الزيارة منظمة',
        ])->assertCreated();

        $this->assertSame('pending', $res->json('review.moderation_status'));

        // Approved reviews only are publicly visible.
        $public = $this->getJson("/api/v1/professionals/{$profile->public_id}/reviews")->assertOk();
        $this->assertCount(0, $public->json('data'));

        Review::query()->first()->update(['moderation_status' => 'approved']);

        $after = $this->getJson("/api/v1/professionals/{$profile->public_id}/reviews")->assertOk();
        $this->assertCount(1, $after->json('data'));
    }

    public function test_unrelated_account_cannot_review_a_booking(): void
    {
        [, , $booking] = $this->bookingWithVisit();
        $booking->update(['state' => 'provider_completed']);

        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/v1/bookings/{$booking->public_id}/reviews", ['overall' => 1])->assertStatus(403);
    }

    public function test_chat_is_limited_to_participants(): void
    {
        [$customer, , $booking] = $this->bookingWithVisit();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/bookings/{$booking->public_id}/conversation")->assertStatus(403);

        Sanctum::actingAs($customer);
        $this->getJson("/api/v1/bookings/{$booking->public_id}/conversation")->assertOk();
    }

    public function test_participant_can_send_and_read_a_message(): void
    {
        [$customer, , $booking] = $this->bookingWithVisit();

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/bookings/{$booking->public_id}/conversation/messages", ['body' => 'أنا في الانتظار'])
            ->assertCreated();

        $res = $this->getJson("/api/v1/bookings/{$booking->public_id}/conversation")->assertOk();
        $this->assertSame('أنا في الانتظار', $res->json('conversation.messages.0.body'));
    }

    public function test_T043_subscription_unit_is_consumed_exactly_once(): void
    {
        $user = User::factory()->create();
        $plan = SubscriptionPlan::create([
            'code' => 'visits_5', 'name_ar' => '٥ زيارات', 'name_en' => '5 visits',
            'kind' => 'visit_units', 'units' => 5, 'price' => 1000, 'currency' => 'EGP', 'status' => 'active',
        ]);

        $subscription = app(SubscriptionService::class)->purchase($user, $plan);
        $this->assertSame(5, $subscription->units_remaining);
        $this->assertNotNull($subscription->purchased_at);

        [, , $booking] = $this->bookingWithVisit();
        $visit = $booking->visit;

        $first = app(SubscriptionService::class)->consumeForVisit($subscription, $visit);
        $this->assertTrue($first['consumed']);
        $this->assertSame(4, $first['units_remaining']);

        $second = app(SubscriptionService::class)->consumeForVisit($subscription->fresh(), $visit);
        $this->assertFalse($second['consumed']);
        $this->assertSame('already_consumed', $second['reason']);

        $this->assertSame(4, CustomerSubscription::query()->first()->units_remaining);
    }

    public function test_subscription_pause_respects_the_plan_cap(): void
    {
        $user = User::factory()->create();
        $plan = SubscriptionPlan::create([
            'code' => 'visits_3', 'name_ar' => '٣ زيارات', 'name_en' => '3 visits',
            'kind' => 'visit_units', 'units' => 3, 'price' => 700, 'currency' => 'EGP',
            'status' => 'active', 'max_pauses' => 1,
        ]);

        $subscription = app(SubscriptionService::class)->purchase($user, $plan);
        app(SubscriptionService::class)->pause($subscription, $user);

        $this->expectException(\DomainException::class);
        app(SubscriptionService::class)->pause($subscription->fresh(), $user);
    }

    public function test_support_ticket_is_scoped_to_the_creator(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/support-tickets', [
            'subject' => 'تأخر الممرض',
            'description' => 'انتظرت ٣٠ دقيقة',
            'category' => 'general',
        ])->assertCreated();

        $this->assertSame(1, SupportTicket::query()->count());

        Sanctum::actingAs(User::factory()->create());
        $other = $this->getJson('/api/v1/support-tickets')->assertOk();
        $this->assertCount(0, $other->json('data'));
    }

    public function test_provider_wallet_uses_recorded_ledger_values_only(): void
    {
        $account = User::factory()->create();
        ProfessionalProfile::factory()->create(['user_id' => $account->id]);

        Sanctum::actingAs($account);
        $res = $this->getJson('/api/v1/professionals/wallet')->assertOk();

        // No settlement happened, so no earnings are claimed.
        $this->assertSame('0.00', $res->json('wallet.recognised_earnings'));
        $this->assertSame('0.00', $res->json('wallet.commission_owed'));
    }
}
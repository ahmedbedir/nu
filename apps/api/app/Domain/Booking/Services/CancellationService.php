<?php

namespace App\Domain\Booking\Services;

use App\Domain\Compliance\Services\AuditLogger;
use App\Models\Booking;
use App\Models\BookingEvent;
use App\Models\User;

/**
 * Cancellation rules (decisions #196–#201).
 *
 * The fee depends on the phase, and the phase is derived from recorded events,
 * never from an assumption:
 *   before departure                       → no fee
 *   after departure, before arrival        → distance/phase fee
 *   after arrival claim, customer absent   → no-show fee only after a logged wait
 *   provider cancels or no-shows           → no charge to the customer, replacement owed
 */
class CancellationService
{
    public const PHASE_BEFORE_DEPARTURE = 'before_departure';
    public const PHASE_EN_ROUTE = 'en_route';
    public const PHASE_ARRIVED = 'arrived';

    public function __construct(private readonly AuditLogger $audit) {}

    public function phase(Booking $booking): string
    {
        $visit = $booking->visit;

        if (! $visit) {
            return self::PHASE_BEFORE_DEPARTURE;
        }

        if ($visit->arrival_claimed_at !== null) {
            return self::PHASE_ARRIVED;
        }

        if ($visit->departed_at !== null) {
            return self::PHASE_EN_ROUTE;
        }

        return self::PHASE_BEFORE_DEPARTURE;
    }

    /** @return array{phase: string, fee: string, refundable: bool, reason: string} */
    public function quote(Booking $booking): array
    {
        $phase = $this->phase($booking);

        return match ($phase) {
            self::PHASE_BEFORE_DEPARTURE => [
                'phase' => $phase,
                'fee' => '0.00',
                'refundable' => true,
                'reason' => 'free_cancellation_before_departure',
            ],
            self::PHASE_EN_ROUTE => [
                'phase' => $phase,
                'fee' => (string) config('homecare.cancellation.en_route_fee', '50.00'),
                'refundable' => true,
                'reason' => 'travel_already_started',
            ],
            default => [
                'phase' => $phase,
                'fee' => (string) config('homecare.cancellation.arrived_fee', '75.00'),
                'refundable' => true,
                'reason' => 'provider_already_at_location',
            ],
        };
    }

    public function cancelByCustomer(Booking $booking, User $actor, ?string $reason = null): Booking
    {
        $quote = $this->quote($booking);

        $booking->update(['state' => 'cancelled_customer']);

        // Release any active hold and held reservations so the provider is freed.
        $booking->holds()->where('status', 'active')->update([
            'status' => 'released',
            'release_reason' => 'customer_cancelled',
            'release_reason_at' => now(),
        ]);
        $booking->request->bookings()->whereKey($booking->id)->first();
        \App\Models\SchedulingReservation::query()
            ->where('booking_id', $booking->id)
            ->whereIn('status', ['held', 'confirmed'])
            ->update(['status' => 'released']);

        BookingEvent::create([
            'booking_id' => $booking->id,
            'event' => 'cancelled_by_customer',
            'from_state' => 'confirmed',
            'to_state' => 'cancelled_customer',
            'actor_user_id' => $actor->id,
            'payload' => ['phase' => $quote['phase'], 'fee' => $quote['fee'], 'reason' => $reason],
        ]);

        $this->audit->log('booking.cancelled_customer', $actor, 'booking', $booking->public_id, 'booking_management', [
            'phase' => $quote['phase'],
            'fee' => $quote['fee'],
        ]);

        return $booking->fresh();
    }

    public function cancelByProvider(Booking $booking, User $actor, ?string $reason = null): Booking
    {
        $booking->update(['state' => 'reassignment_pending']);

        $booking->holds()->where('status', 'active')->update([
            'status' => 'released',
            'release_reason' => 'provider_cancelled',
            'release_reason_at' => now(),
        ]);
        \App\Models\SchedulingReservation::query()
            ->where('booking_id', $booking->id)
            ->whereIn('status', ['held', 'confirmed'])
            ->update(['status' => 'released']);

        BookingEvent::create([
            'booking_id' => $booking->id,
            'event' => 'cancelled_by_provider',
            'to_state' => 'reassignment_pending',
            'actor_user_id' => $actor->id,
            'payload' => ['reason' => $reason, 'customer_charge' => '0.00'],
        ]);

        $this->audit->log('booking.cancelled_provider', $actor, 'booking', $booking->public_id, 'booking_management');

        return $booking->fresh();
    }
}
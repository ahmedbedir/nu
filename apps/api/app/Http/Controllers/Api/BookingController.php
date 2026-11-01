<?php

namespace App\Http\Controllers\Api;

use App\Domain\Booking\Services\BookingService;
use App\Domain\Booking\Services\DispatchService;
use App\Domain\Clinical\Services\EligibilityScreening;
use App\Domain\Patients\Services\PatientAccess;
use App\Models\Booking;
use App\Models\BookingQuote;
use App\Models\Patient;
use App\Models\PatientAddress;
use App\Models\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly DispatchService $dispatch,
        private readonly PatientAccess $patients,
        private readonly EligibilityScreening $screening,
    ) {}

    /**
     * GET /api/v1/bookings — the caller's own bookings only.
     * A professional sees bookings assigned to their profile; a customer sees
     * bookings they own. Never a cross-account listing.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = \App\Models\ProfessionalProfile::query()->where('user_id', $user->id)->first();

        $bookings = Booking::query()
            ->when(
                $profile,
                fn ($q) => $q->where('professional_profile_id', $profile->id),
                fn ($q) => $q->where('customer_user_id', $user->id),
            )
            ->with(['request.service', 'visitAddress', 'professional'])
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (Booking $b) => $this->summary($b) + [
                'service_name_ar' => $b->request?->service?->name_ar,
                'service_name_en' => $b->request?->service?->name_en,
                'visit_area' => $b->visitAddress?->label,
            ]);

        return response()->json(['data' => $bookings]);
    }

    /** POST /api/v1/bookings/{booking}/cancel */
    public function cancel(Request $request, Booking $booking): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
            'cancelled_by' => ['sometimes', \Illuminate\Validation\Rule::in(['customer', 'provider'])],
        ]);

        $cancellations = app(\App\Domain\Booking\Services\CancellationService::class);

        if (($data['cancelled_by'] ?? 'customer') === 'provider') {
            $profile = \App\Models\ProfessionalProfile::query()->where('user_id', $request->user()->id)->first();

            if (! $profile || (int) $booking->professional_profile_id !== (int) $profile->id) {
                abort(403);
            }

            $updated = $cancellations->cancelByProvider($booking, $request->user(), $data['reason'] ?? null);
        } else {
            $this->authorize('manage', $booking);
            $updated = $cancellations->cancelByCustomer($booking, $request->user(), $data['reason'] ?? null);
        }

        return response()->json(['booking' => $this->summary($updated)]);
    }

    /** GET /api/v1/bookings/{booking}/cancellation-quote */
    public function cancellationQuote(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('view', $booking);

        return response()->json(app(\App\Domain\Booking\Services\CancellationService::class)->quote($booking));
    }

    /**
     * POST /api/v1/bookings/eligibility
     *
     * Runs the deterministic screen without creating anything, so the UI can show
     * the safety outcome (and emergency guidance) before a booking exists.
     */
    public function eligibility(Request $request): JsonResponse
    {
        $data = $request->validate([
            'patient_public_id' => ['required', 'string'],
            'service_public_id' => ['required', 'string'],
            'form_answers' => ['nullable', 'array'],
        ]);

        $patient = Patient::query()->where('public_id', $data['patient_public_id'])->firstOrFail();

        if (! $this->patients->canBook($request->user(), $patient)) {
            abort(403);
        }

        $service = Service::query()->where('public_id', $data['service_public_id'])->firstOrFail();

        $result = $this->screening->screen($service, $patient, $data['form_answers'] ?? []);

        return response()->json([
            'outcome' => $result['outcome'],
            'reasons' => $result['reasons'],
            'missing' => $result['missing'],
            'guidance' => $result['guidance'],
            'can_dispatch' => $this->screening->canDispatch($result),
        ]);
    }

    /** POST /api/v1/bookings */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'patient_public_id' => ['required', 'string'],
            'address_public_id' => ['required', 'string'],
            'service_public_id' => ['required', 'string'],
            'required_gender' => ['required', Rule::in(['male', 'female'])],
            'gender_consent_for_alternate' => ['sometimes', 'boolean'],
            'mode' => ['sometimes', Rule::in(['instant', 'advanced', 'choose'])],
            'requested_for' => ['nullable', 'date', 'after:now'],
            'form_answers' => ['nullable', 'array'],
            'booking_device_lat' => ['nullable', 'numeric', 'between:22,31.9'],
            'booking_device_lng' => ['nullable', 'numeric', 'between:24.6,36.9'],
        ]);

        $patient = Patient::query()->where('public_id', $data['patient_public_id'])->firstOrFail();

        if (! $this->patients->canBook($request->user(), $patient)) {
            abort(403);
        }

        $address = PatientAddress::query()
            ->where('public_id', $data['address_public_id'])
            ->where('patient_id', $patient->id)
            ->firstOrFail();
        $service = Service::query()->where('public_id', $data['service_public_id'])->firstOrFail();

        $booking = $this->bookings->createRequest($request->user(), $patient, $address, $service, $data);

        return response()->json(['booking' => $this->summary($booking)], 201);
    }

    /** POST /api/v1/bookings/{booking}/search */
    public function search(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('manage', $booking);

        $result = $this->bookings->search($booking);

        return response()->json([
            'booking' => $this->summary($result['booking']),
            'candidates' => $result['candidates'],
            'wave' => $result['wave'] ? [
                'public_id' => $result['wave']->public_id,
                'expires_at' => $result['wave']->expires_at?->toIso8601String(),
                'offers' => $result['wave']->offers->map(fn ($offer) => [
                    'public_id' => $offer->public_id,
                    'expires_at' => $offer->expires_at?->toIso8601String(),
                    'eta_seconds' => $offer->eta_seconds,
                    'distance_m' => $offer->distance_m,
                ]),
            ] : null,
        ]);
    }

    /** POST /api/v1/bookings/{booking}/confirm */
    public function confirm(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('manage', $booking);

        $data = $request->validate(['quote_id' => ['required', 'integer']]);
        $confirmed = $this->dispatch->customerConfirm($booking, (int) $data['quote_id']);

        return response()->json(['booking' => $this->summary($confirmed)]);
    }

    /** GET /api/v1/bookings/{booking} */
    public function show(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('view', $booking);

        $booking->load(['request.service', 'visitAddress', 'professional']);

        return response()->json(['booking' => $this->summary($booking)]);
    }

    /** POST /api/v1/bookings/{booking}/quote */
    public function quote(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('manage', $booking);

        $quote = $this->bookings->price($booking);

        return response()->json(['quote' => [
            'id' => $quote->id,
            'public_id' => $quote->public_id,
            'version' => $quote->version,
            'lines' => $quote->lines,
            'subtotal' => $quote->subtotal,
            'total' => $quote->total,
            'currency' => $quote->currency,
            'expires_at' => $quote->expires_at?->toIso8601String(),
        ]]);
    }

    private function summary(Booking $booking): array
    {
        return [
            'public_id' => $booking->public_id,
            'state' => $booking->state,
            'scheduled_for' => $booking->scheduled_for?->toIso8601String(),
            'confirmed_at' => $booking->confirmed_at?->toIso8601String(),
            'professional_profile_id' => $booking->professional_profile_id,
            'visit_address_id' => $booking->visit_address?->public_id,
        ];
    }
}
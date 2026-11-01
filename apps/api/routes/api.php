<?php

use App\Http\Controllers\Api\AddressController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\PatientController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\ConsentController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AdminOperationsController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OfferController;
use App\Http\Controllers\Api\OperationsController;
use App\Http\Controllers\Api\ProfessionalController;
use App\Http\Controllers\Api\PrivacyController;
use App\Http\Controllers\Api\ProcedureController;
use App\Http\Controllers\Api\ProviderDashboardController;
use App\Http\Controllers\Api\PublicProfessionalController;
use App\Http\Controllers\Api\RegionController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\SubscriptionController;
use App\Http\Controllers\Api\SupportController;
use App\Http\Controllers\Api\ProviderOfferController;
use App\Http\Controllers\Api\ProviderPresenceController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\SosController;
use App\Http\Controllers\Api\VisitController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Versioned API — /api/v1
|--------------------------------------------------------------------------
| Strict authorization on every protected route via auth:sanctum + policies.
*/

Route::prefix('v1')->group(function () {

    // Public ---------------------------------------------------------------
    Route::get('health', HealthController::class);
    Route::get('services', [ServiceController::class, 'index']);
    Route::get('services/{service}', [ServiceController::class, 'show']);
    Route::get('regions', [RegionController::class, 'index']);
    Route::get('professionals', [PublicProfessionalController::class, 'index']);
    Route::get('professionals/{professional}', [PublicProfessionalController::class, 'show'])->whereUlid('professional');

    // Public / pre-auth -----------------------------------------------------
    Route::prefix('auth')->group(function () {
        Route::post('otp/request', [AuthController::class, 'requestOtp']);
        Route::post('otp/verify', [AuthController::class, 'verifyOtp']);
    });

    // Authenticated ----------------------------------------------------------
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('auth/me', [AuthController::class, 'me']);

        Route::apiResource('patients', PatientController::class);

        // Bookings, visits and invoices
        Route::get('bookings', [BookingController::class, 'index']);
        Route::post('bookings/{booking}/cancel', [BookingController::class, 'cancel']);
        Route::get('bookings/{booking}/cancellation-quote', [BookingController::class, 'cancellationQuote']);
        Route::get('visits', [VisitController::class, 'index']);
        Route::get('visits/{visit}', [VisitController::class, 'show']);
        Route::get('invoices', [FinanceController::class, 'invoices']);

        // Visit addresses (the destination, never the booker's device position)
        Route::get('patients/{patient}/addresses', [AddressController::class, 'index']);
        Route::post('patients/{patient}/addresses', [AddressController::class, 'store']);
        Route::delete('patients/{patient}/addresses/{address}', [AddressController::class, 'destroy']);

        // Provider presence and incoming offers
        Route::put('professionals/presence', [ProviderPresenceController::class, 'update']);
        Route::get('professionals/offers', [OfferController::class, 'index']);

        // Booking and dispatch
        Route::post('bookings/eligibility', [BookingController::class, 'eligibility']);
        Route::post('bookings', [BookingController::class, 'store']);
        Route::get('bookings/{booking}', [BookingController::class, 'show']);
        Route::post('bookings/{booking}/search', [BookingController::class, 'search']);
        Route::post('bookings/{booking}/quote', [BookingController::class, 'quote']);
        Route::post('bookings/{booking}/confirm', [BookingController::class, 'confirm']);
        Route::post('offers/{offer}/accept', [ProviderOfferController::class, 'accept']);
        Route::post('offers/{offer}/decline', [ProviderOfferController::class, 'decline']);

        // Visits: arrival claim and customer confirmation are intentionally separate.
        Route::post('visits/{visit}/departure-eta', [VisitController::class, 'departureEta']);
        Route::post('visits/{visit}/depart', [VisitController::class, 'depart']);
        Route::post('visits/{visit}/arrive', [VisitController::class, 'arrive']);
        Route::post('visits/{visit}/confirm-arrival', [VisitController::class, 'confirmArrival']);
        Route::post('visits/{visit}/complete', [VisitController::class, 'complete']);
        Route::get('visits/{visit}/procedures', [ProcedureController::class, 'index']);
        Route::post('visits/{visit}/procedures', [ProcedureController::class, 'store']);
        Route::post('visits/{visit}/procedures/{procedure}/correct', [ProcedureController::class, 'correct']);
        Route::post('visits/{visit}/handover', [ProcedureController::class, 'handover']);

        // SOS
        Route::post('sos', [SosController::class, 'store']);
        Route::post('sos/{incident}/ack', [SosController::class, 'acknowledge']);
        Route::post('sos/{incident}/close', [SosController::class, 'close']);

        // Reviews, chat, subscriptions and support
        Route::post('bookings/{booking}/reviews', [ReviewController::class, 'store']);
        Route::get('professionals/{profile}/reviews', [ReviewController::class, 'forProfessional']);
        Route::get('bookings/{booking}/conversation', [ChatController::class, 'show']);
        Route::post('bookings/{booking}/conversation/messages', [ChatController::class, 'send']);
        Route::get('subscription-plans', [SubscriptionController::class, 'plans']);
        Route::get('subscriptions', [SubscriptionController::class, 'mine']);
        Route::post('subscriptions', [SubscriptionController::class, 'purchase']);
        Route::post('subscriptions/{subscription}/pause', [SubscriptionController::class, 'pause']);
        Route::post('subscriptions/{subscription}/resume', [SubscriptionController::class, 'resume']);
        Route::get('support-tickets', [SupportController::class, 'index']);
        Route::post('support-tickets', [SupportController::class, 'store']);

        // Provider dashboard and wallet
        Route::get('professionals/dashboard', [ProviderDashboardController::class, 'dashboard']);
        Route::get('professionals/wallet', [ProviderDashboardController::class, 'wallet']);

        // Professional onboarding and verification
        Route::post('professionals/onboarding', [ProfessionalController::class, 'onboard']);
        Route::get('professionals/me', [ProfessionalController::class, 'me']);
        Route::post('professionals/credentials', [ProfessionalController::class, 'storeCredential']);
        Route::post('professional-credentials/{credential}/review', [ProfessionalController::class, 'reviewCredential']);
        Route::post('provider-service-approvals', [ProfessionalController::class, 'approveService']);

        // Privacy requests
        Route::get('privacy-requests', [PrivacyController::class, 'index']);
        Route::post('privacy-requests', [PrivacyController::class, 'store']);

        // Consent (purpose-specific, revocable)
        Route::post('consents', [ConsentController::class, 'store']);
        Route::post('consents/{consent}/revoke', [ConsentController::class, 'revoke']);

        // Finance: cash attestation, refunds, disputes
        Route::post('invoices/{invoice}/cash-attestation', [FinanceController::class, 'cashAttestation']);
        Route::post('invoices/{invoice}/disputes', [FinanceController::class, 'openDispute']);
        Route::post('refund-requests', [FinanceController::class, 'requestRefund']);

        // Back office — staff-scoped roles only
        Route::middleware('staff')->prefix('admin')->group(function () {
            Route::post('catalog/services/{service}/publish', [CatalogController::class, 'publish']);
            Route::post('catalog/services/{service}/suspend', [CatalogController::class, 'suspend']);
            Route::post('finance/refunds/{refund}/approve', [FinanceController::class, 'approveRefund']);
            Route::get('operations/stream', [OperationsController::class, 'stream']);
            Route::get('queues', [AdminController::class, 'queues']);
            Route::post('reviews/{review}/moderate', [AdminController::class, 'moderateReview']);

            // Finance actions (not counters only)
            Route::get('finance/refunds', [AdminOperationsController::class, 'refunds']);
            Route::get('finance/disputes', [AdminOperationsController::class, 'disputes']);
            Route::post('finance/disputes/{dispute}/resolve', [AdminOperationsController::class, 'resolveDispute']);
            Route::get('finance/payout-batches', [AdminOperationsController::class, 'payoutBatches']);
            Route::post('finance/payout-batches', [AdminOperationsController::class, 'buildPayoutBatch']);
            Route::post('finance/payout-batches/{batch}/approve', [AdminOperationsController::class, 'approvePayoutBatch']);

            // Privacy, reviews, support, coverage, audit, notifications
            Route::get('privacy-requests', [AdminOperationsController::class, 'privacyRequests']);
            Route::post('privacy-requests/{privacyRequest}/handle', [AdminOperationsController::class, 'handlePrivacyRequest']);
            Route::get('reviews', [AdminOperationsController::class, 'reviews']);
            Route::get('support-tickets', [AdminOperationsController::class, 'supportTickets']);
            Route::post('support-tickets/{ticket}/update', [AdminOperationsController::class, 'updateTicket']);
            Route::get('coverage', [AdminOperationsController::class, 'coverage']);
            Route::post('coverage/simulate', [AdminOperationsController::class, 'simulateCoverage']);
            Route::get('audit-events', [AdminOperationsController::class, 'auditEvents']);
            Route::get('notifications', [NotificationController::class, 'index']);
            Route::post('notifications/{dispatch}/retry', [NotificationController::class, 'retry']);
        });

        Route::post('patients/{patient}/delegations', [PatientController::class, 'grantDelegation']);
        Route::delete('patients/{patient}/delegations/{delegation}', [PatientController::class, 'revokeDelegation']);

        // Health / capabilities (authenticated ping used by apps)
        Route::get('ping', fn () => response()->json(['ok' => true, 'time' => now()->toIso8601String()]));
    });
});
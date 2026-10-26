<?php

namespace App\Http\Controllers\Api;

use App\Models\Invoice;
use App\Models\ProfessionalProfile;
use App\Models\ProviderReceivable;
use App\Models\Visit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Provider dashboard and wallet.
 *
 * The wallet shows what the ledger actually recorded — earnings recognised, commission
 * owed and cash collected — never an optimistic projection.
 */
class ProviderDashboardController extends Controller
{
    /** GET /api/v1/professionals/dashboard */
    public function dashboard(Request $request): JsonResponse
    {
        $profile = ProfessionalProfile::query()
            ->where('user_id', $request->user()->id)
            ->with(['profession', 'credentials', 'serviceApprovals', 'presence'])
            ->firstOrFail();

        $todayVisits = Visit::query()
            ->where('professional_profile_id', $profile->id)
            ->whereDate('created_at', today())
            ->count();

        $openVisits = Visit::query()
            ->where('professional_profile_id', $profile->id)
            ->whereIn('state', ['scheduled', 'departing', 'en_route', 'arrival_claimed', 'arrival_confirmed', 'in_session'])
            ->count();

        return response()->json([
            'profile' => [
                'public_id' => $profile->public_id,
                'display_name' => $profile->display_name,
                'status' => $profile->status,
                'profession' => $profile->profession?->name_ar,
                'experience_label' => 'self_declared_not_verified',
                'years_experience_self_declared' => $profile->years_experience_self_declared,
            ],
            'readiness' => [
                'has_valid_credential' => $profile->validCredentials()->exists(),
                'approved_services' => $profile->serviceApprovals->where('status', 'approved')->pluck('service_code')->values(),
                'presence_status' => $profile->presence?->status ?? 'offline',
                'fresh_for_instant' => (bool) $profile->presence?->hasFreshLocation(),
            ],
            'today' => ['visits' => $todayVisits, 'open' => $openVisits],
        ]);
    }

    /** GET /api/v1/professionals/wallet */
    public function wallet(Request $request): JsonResponse
    {
        $profile = ProfessionalProfile::query()->where('user_id', $request->user()->id)->firstOrFail();

        $commissionOwed = ProviderReceivable::query()
            ->where('professional_profile_id', $profile->id)
            ->where('status', 'open')
            ->sum('amount');

        // Recognised provider earnings come straight from the ledger.
        $earned = DB::table('ledger_entries')
            ->where('reference_type', 'provider_earning')
            ->where('side', 'debit')
            ->whereIn('reference_id', Invoice::query()
                ->whereHas('visit', fn ($q) => $q->where('professional_profile_id', $profile->id))
                ->pluck('id'))
            ->sum('amount');

        $collected = DB::table('ledger_entries')
            ->where('reference_type', 'cash_collected')
            ->where('side', 'debit')
            ->whereIn('reference_id', Invoice::query()
                ->whereHas('visit', fn ($q) => $q->where('professional_profile_id', $profile->id))
                ->pluck('id'))
            ->sum('amount');

        return response()->json([
            'wallet' => [
                'currency' => config('homecare.billing.currency', 'EGP'),
                'recognised_earnings' => number_format((float) $earned, 2, '.', ''),
                'cash_collected' => number_format((float) $collected, 2, '.', ''),
                'commission_owed' => number_format((float) $commissionOwed, 2, '.', ''),
                'payout_hold_note' => 'disputed_amounts_are_withheld_until_resolved',
            ],
        ]);
    }
}
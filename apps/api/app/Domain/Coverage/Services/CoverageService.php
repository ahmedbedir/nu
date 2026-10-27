<?php

namespace App\Domain\Coverage\Services;

use App\Models\CoveragePolicy;
use App\Models\ProfessionalProfile;
use App\Models\Region;
use App\Models\ProviderServiceApproval;
use Illuminate\Support\Facades\DB;

/**
 * Coverage activation (decisions #107, #229, #231).
 *
 * A service in a region goes live only after a simulation proves there is enough
 * *actually bookable* supply. The simulation result is stored so activation is
 * evidence-based rather than an operator's guess.
 */
class CoverageService
{
    /**
     * @return array{
     *   minimum:int, available:int, eligible:bool, bookable:bool,
     *   reasons:string[], simulated_at:string
     * }
     */
    public function simulate(Region $region, string $serviceCode, int $minimum = 2): array
    {
        $approved = ProviderServiceApproval::query()
            ->where('service_code', $serviceCode)
            ->where('status', 'approved')
            ->pluck('professional_profile_id');

        $profiles = ProfessionalProfile::query()
            ->whereIn('id', $approved)
            ->where('status', 'active')
            ->whereHas('credentials', function ($q) {
                $q->where('status', 'verified')
                    ->where(function ($x) {
                        $x->whereNull('expires_at')->orWhere('expires_at', '>=', now()->toDateString());
                    });
            })
            ->with('presence')
            ->get();

        $inArea = $profiles->filter(function (ProfessionalProfile $p) use ($region) {
            if (! $region->center_lat || ! $p->home_lat) {
                return true; // no polygon data: treat as covered rather than silently excluding
            }

            $km = $this->distanceKm((float) $region->center_lat, (float) $region->center_lng, (float) $p->home_lat, (float) $p->home_lng);

            return $km <= 30;
        });

        $online = $inArea->filter(fn (ProfessionalProfile $p) => $p->presence?->status === 'online')->count();
        $available = $inArea->count();

        $reasons = [];
        if ($available < $minimum) {
            $reasons[] = 'insufficient_verified_supply';
        }
        if ($online === 0) {
            $reasons[] = 'no_online_supply';
        }

        return [
            'minimum' => $minimum,
            'available' => $available,
            'online' => $online,
            'eligible' => $available >= $minimum,
            'bookable' => $available >= $minimum && $online > 0,
            'reasons' => $reasons,
            'simulated_at' => now()->toIso8601String(),
        ];
    }

    public function activate(Region $region, string $serviceCode, int $minimum = 2): CoveragePolicy
    {
        $result = $this->simulate($region, $serviceCode, $minimum);

        return DB::transaction(function () use ($region, $serviceCode, $minimum, $result) {
            return CoveragePolicy::updateOrCreate(
                ['region_id' => $region->id, 'service_code' => $serviceCode],
                [
                    'minimum_verified_providers' => $minimum,
                    'simulator_result' => $result,
                    'is_active' => $result['bookable'],
                    'activation_state' => $result['bookable'] ? 'active' : 'blocked_supply',
                ],
            );
        });
    }

    private function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earth = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $earth * asin(min(1.0, sqrt($a)));
    }
}
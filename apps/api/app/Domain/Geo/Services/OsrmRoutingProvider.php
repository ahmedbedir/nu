<?php

namespace App\Domain\Geo\Services;

use App\Domain\Geo\Contracts\RoutingProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Configurable OSRM-compatible routing adapter.
 *
 * The public OSRM demo endpoint is intentionally not a production fallback. Without
 * a configured, SLA-backed Egypt routing host, this adapter reports `is_estimate=true`.
 */
class OsrmRoutingProvider implements RoutingProvider
{
    public function __construct(private readonly ?string $baseUrl) {}

    public function route(float $fromLat, float $fromLng, float $toLat, float $toLng): array
    {
        if (! $this->baseUrl) {
            $distance = $this->haversine($fromLat, $fromLng, $toLat, $toLng);

            return [
                'seconds' => (int) round(($distance / 1000) / 25 * 3600 + 180),
                'metres' => (int) round($distance),
                'source' => 'straight_line_fallback',
                'is_estimate' => true,
            ];
        }

        try {
            $coords = "{$fromLng},{$fromLat};{$toLng},{$toLat}";
            $response = Http::timeout(8)->get(rtrim($this->baseUrl, '/')."/route/v1/driving/{$coords}", [
                'overview' => 'false',
                'alternatives' => 'false',
                'steps' => 'false',
            ]);

            $route = $response->json('routes.0');
            if (! $response->successful() || ! is_array($route)) {
                throw new \RuntimeException('routing_provider_no_route');
            }

            return [
                'seconds' => (int) round((float) $route['duration']),
                'metres' => (int) round((float) $route['distance']),
                'source' => 'configured_osrm',
                'is_estimate' => false,
            ];
        } catch (\Throwable $e) {
            Log::warning('routing.provider_failed', ['reason' => $e->getMessage()]);
            $distance = $this->haversine($fromLat, $fromLng, $toLat, $toLng);

            return [
                'seconds' => (int) round(($distance / 1000) / 25 * 3600 + 180),
                'metres' => (int) round($distance),
                'source' => 'straight_line_fallback',
                'is_estimate' => true,
            ];
        }
    }

    private function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earth = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $earth * asin(min(1.0, sqrt($a)));
    }
}
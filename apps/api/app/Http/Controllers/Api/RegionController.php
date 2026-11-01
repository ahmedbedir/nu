<?php

namespace App\Http\Controllers\Api;

use App\Models\Region;
use Illuminate\Http\JsonResponse;

class RegionController extends Controller
{
    /** GET /api/v1/regions — public administrative geography list. */
    public function index(): JsonResponse
    {
        $rows = Region::query()
            ->where('is_active', true)
            ->orderBy('level')
            ->orderBy('name_ar')
            ->get(['public_id', 'level', 'name_ar', 'name_en'])
            ->map(fn (Region $r) => [
                'public_id' => $r->public_id,
                'level' => $r->level,
                'name_ar' => $r->name_ar,
                'name_en' => $r->name_en,
            ]);

        return response()->json(['data' => $rows]);
    }
}

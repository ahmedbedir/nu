<?php

namespace App\Http\Controllers\Api;

use App\Models\PrivacyRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PrivacyController extends Controller
{
    /** GET /api/v1/privacy-requests */
    public function index(Request $request): JsonResponse
    {
        $rows = PrivacyRequest::query()->where('user_id', $request->user()->id)->latest()->get();
        return response()->json(['data' => $rows->map(fn ($r) => [
            'public_id' => $r->public_id,
            'type' => $r->type,
            'state' => $r->state,
            'created_at' => $r->created_at?->toIso8601String(),
        ])]);
    }

    /** POST /api/v1/privacy-requests */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['access', 'correction', 'deletion', 'restriction', 'portability'])],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $row = PrivacyRequest::create([
            'user_id' => $request->user()->id,
            'type' => $data['type'],
            'description' => $data['description'] ?? null,
            'state' => 'open',
        ]);

        return response()->json(['request' => [
            'public_id' => $row->public_id,
            'type' => $row->type,
            'state' => $row->state,
        ]], 201);
    }
}
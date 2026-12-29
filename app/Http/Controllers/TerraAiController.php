<?php

namespace App\Http\Controllers;

use App\Services\TerraAi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /ai/assistant: one chat turn of Terra AI. */
class TerraAiController extends Controller
{
    public function __invoke(Request $request, TerraAi $ai): JsonResponse
    {
        abort_unless(config('terra.ai.enabled'), 404);

        $data = $request->validate([
            'message' => ['required', 'string', 'min:2', 'max:500'],
            'history' => ['nullable', 'array', 'max:12'],
            'history.*.role' => ['required', 'in:user,assistant'],
            'history.*.content' => ['required', 'string', 'max:1500'],
        ]);

        return response()->json($ai->respond(trim($data['message']), $data['history'] ?? []));
    }
}

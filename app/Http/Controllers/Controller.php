<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Return JSON for fetch/XHR callers, or redirect back for normal form posts.
     */
    protected function respond(Request $request, string $message, mixed $data = null, int $status = 200): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'data' => $data], $status);
        }

        return $status >= 400
            ? back()->withErrors(['message' => $message])
            : back()->with('success', $message);
    }
}

<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SsoSessionController extends Controller
{
  public function exchange(Request $request): JsonResponse
  {
    $validated = $request->validate([
      'token'    => 'required|string|max:500',
      'embedded' => 'sometimes|boolean',
    ]);

    $portalUrl = rtrim((string) config('app.portal_url', 'https://deoris.test'), '/');
    $response = Http::withHeaders([
      'Accept'        => 'application/json',
      'Authorization' => 'Bearer ' . $validated['token'],
    ])->post($portalUrl . '/api/v1/sso/exchange', [
      'token' => $validated['token'],
    ]);

    if (! $response->ok()) {
      Log::warning('[LibrarySys SSO] Exchange failed', ['status' => $response->status()]);
      return response()->json(['success' => false, 'message' => 'Invalid SSO token'], 401);
    }

    $payload = $response->json();
    $user = $payload['user'] ?? $payload['data']['user'] ?? null;
    if (! is_array($user) || empty($user['id'])) {
      return response()->json(['success' => false, 'message' => 'Invalid SSO response'], 401);
    }

    $mappedRole = strtolower((string) ($user['role'] ?? 'student'));
    if (! in_array($mappedRole, ['admin', 'librarian', 'student'], true)) {
      $mappedRole = $mappedRole === 'hr' ? 'librarian' : 'student';
    }

    $request->session()->flush();
    $request->session()->put([
      'sso_id'               => (string) $user['id'],
      'sso_name'             => (string) ($user['name'] ?? ''),
      'sso_email'            => strtolower((string) ($user['email'] ?? '')),
      'sso_role'             => $mappedRole,
      'sso_embedded'         => (bool) ($validated['embedded'] ?? false),
      'sso_authenticated_at' => now()->timestamp,
    ]);
    $request->session()->regenerateToken();

    return response()->json([
      'success'   => true,
      'csrfToken' => csrf_token(),
      'user'      => [
        'id'    => (string) $user['id'],
        'name'  => (string) ($user['name'] ?? ''),
        'email' => strtolower((string) ($user['email'] ?? '')),
        'role'  => $mappedRole,
      ],
    ]);
  }

  /**
   * Bind DEORIS portal identity to this module session after iframe SSO completes.
   */
  public function store(Request $request): JsonResponse
  {
    $validated = $request->validate([
      'id'    => 'required|integer|min:1',
      'name'  => 'required|string|max:255',
      'email' => 'required|email|max:255',
      'role'  => 'required|in:admin,librarian,student',
    ]);

    $role = strtolower($validated['role']);
    if (! in_array($role, ['admin', 'librarian', 'student'], true)) {
      $role = 'student';
    }

    $request->session()->flush();
    $request->session()->put([
      'sso_id'    => (int) $validated['id'],
      'sso_name'  => $validated['name'],
      'sso_email' => strtolower($validated['email']),
      'sso_role'  => $role,
    ]);
    $request->session()->regenerateToken();

    return response()->json([
      'success'   => true,
      'csrfToken' => csrf_token(),
      'user'      => [
        'id'    => (int) $validated['id'],
        'name'  => $validated['name'],
        'email' => strtolower($validated['email']),
        'role'  => $role,
      ],
    ]);
  }
}

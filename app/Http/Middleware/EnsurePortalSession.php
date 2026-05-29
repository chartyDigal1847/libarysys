<?php

namespace App\Http\Middleware;

use App\Support\PortalIdentity;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePortalSession
{
  protected array $except = [
    '/',
    'library-sys/api/sso/session',
  ];

  public function handle(Request $request, Closure $next): Response
  {
    foreach ($this->except as $path) {
      if ($request->is($path)) {
        return $next($request);
      }
    }

    if (! PortalIdentity::fromRequest($request)) {
      return response()->json([
        'success' => false,
        'error'   => 'unauthenticated',
        'message' => 'DEORIS portal authentication required.',
      ], 401);
    }

    return $next($request);
  }
}

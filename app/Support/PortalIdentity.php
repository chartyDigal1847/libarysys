<?php

namespace App\Support;

use Illuminate\Http\Request;

final class PortalIdentity
{
  /**
   * Resolve authenticated DEORIS portal user from session or trusted gateway headers.
   *
   * @return array{id: int, name: string, email: string, role: string}|null
   */
  public static function fromRequest(Request $request): ?array
  {
    if ($request->hasSession() && $request->session()->has('sso_id')) {
      return self::normalize(
        (int) $request->session()->get('sso_id'),
        (string) $request->session()->get('sso_name', ''),
        (string) $request->session()->get('sso_email', ''),
        (string) $request->session()->get('sso_role', 'student'),
      );
    }

    $forwardedBy = strtolower((string) $request->header('X-Forwarded-By', ''));
    $portalUserId = $request->header('X-Portal-User-Id');

    if ($portalUserId && ($forwardedBy === 'deoris-portal' || $request->header('X-Portal-User-Email'))) {
      return self::normalize(
        (int) $portalUserId,
        (string) $request->header('X-Portal-User-Name', ''),
        (string) $request->header('X-Portal-User-Email', ''),
        (string) $request->header('X-Portal-User-Role', 'student'),
      );
    }

    return null;
  }

  /**
   * @return array{id: int, name: string, email: string, role: string}|null
   */
  private static function normalize(int $id, string $name, string $email, string $role): ?array
  {
    if ($id <= 0 || $email === '') {
      return null;
    }

    $role = strtolower($role);
    if (! in_array($role, ['admin', 'librarian', 'student'], true)) {
      $role = 'student';
    }

    return [
      'id'    => $id,
      'name'  => $name !== '' ? $name : $email,
      'email' => strtolower($email),
      'role'  => $role,
    ];
  }
}

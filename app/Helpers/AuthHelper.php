<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Auth;

/**
 * Returns the logged-in user as a typed model, so callers don't have to handle a nullable user
 * on pages that are only reachable after logging in.
 */
final class AuthHelper
{
    /**
     * @throws AuthenticationException
     */
    public static function user(): User
    {
        $user = Auth::user();

        if (!$user instanceof User) {
            throw new AuthenticationException();
        }

        return $user;
    }
}

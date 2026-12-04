<?php

namespace App\Http\Controllers\Api\V1\Console;

use App\Domain\Accounts\AccountManager;
use App\Domain\DomainActionException;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * My account: the signed-in super-admin changes their own password.
 *
 * Not a manuscript figure (see AccountManager::changeOwnPassword). Super-admin
 * only, by the console route group: a sub-admin's password is still set and
 * reset by a super-admin from User management (Figure 38).
 */
class MyAccountController extends Controller
{
    /** Wrong current passwords allowed per account before lockout, as for login. */
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    public function __construct(private readonly AccountManager $accounts)
    {
    }

    public function password(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $key = 'own-password|'.$user->getKey();

        // An open session on a shared machine must not become a way to guess
        // the password it was opened with.
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);

            return response()->json([
                'message' => "Too many attempts. Try again in {$seconds} seconds.",
            ], 429);
        }

        try {
            // The signed-in instance itself, so the current session keeps the
            // new hash and stays signed in (AccountManager explains why).
            $this->accounts->changeOwnPassword(
                $user,
                (string) $request->input('currentPassword'),
                (string) $request->input('password'),
            );
        } catch (DomainActionException $e) {
            if (array_key_exists('currentPassword', $e->errors)) {
                RateLimiter::hit($key, self::DECAY_SECONDS);
            }

            throw $e;
        }

        RateLimiter::clear($key);

        // A new session id for the new credentials; the session's contents,
        // including who is signed in, carry over.
        $request->session()->regenerate();

        return response()->json([
            'message' => 'Password changed. Any other browser signed in to this account has been signed out.',
        ]);
    }
}

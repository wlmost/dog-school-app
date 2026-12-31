<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Events\UserRegistered;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use App\Services\ActivityLogRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Authentication Controller
 *
 * Handles user authentication including login, logout, registration,
 * password reset, and email verification.
 */
class AuthController extends Controller
{
    /**
     * Handle user login.
     *
     * @throws ValidationException
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->only('email', 'password');

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => ['Die angegebenen Anmeldedaten sind ungültig.'],
            ]);
        }

        $user = Auth::user();

        // Check if user is soft deleted
        if ($user->trashed()) {
            Auth::logout();
            throw ValidationException::withMessages([
                'email' => ['Dieser Account ist deaktiviert.'],
            ]);
        }

        // Create API token
        $token = $user->createToken('api-token')->plainTextToken;

        return response()->json([
            'message' => 'Erfolgreich angemeldet.',
            'user' => [
                'id' => $user->id,
                'email' => $user->email,
                'role' => $user->role,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'full_name' => $user->full_name,
                'phone' => $user->phone,
                'email_verified_at' => $user->email_verified_at,
            ],
            'token' => $token,
        ], 200);
    }

    /**
     * Handle user logout.
     */
    public function logout(Request $request, ActivityLogRecorder $recorder): JsonResponse
    {
        // Revoke all tokens or current token if available
        if ($request->user()->currentAccessToken()) {
            $request->user()->currentAccessToken()->delete();
        } else {
            $request->user()->tokens()->delete();
        }

        // Logout is a deliberate exception to "no controller changes"
        // (see design.md Decision D2): this method revokes Sanctum
        // tokens directly instead of calling Auth::logout(), so no
        // Illuminate\Auth\Events\Logout event fires that a listener
        // could hook into.
        $recorder->recordSecurityEvent(ActivityAction::Logout, ActivityOutcome::Success, $request, $request->user()->id, $request->user()->email);

        return response()->json([
            'message' => 'Erfolgreich abgemeldet.',
        ], 200);
    }

    /**
     * Register a new user (Admins and Trainers only; Trainers may only assign the customer role).
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        // Generate temporary password if not provided
        $password = $request->password ?? Str::random(12);

        $user = User::create([
            'email' => $request->email,
            'password' => Hash::make($password),
            'role' => $request->role,
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'phone' => $request->phone,
        ]);

        // Dispatch event to send welcome email with credentials
        UserRegistered::dispatch($user, $password);

        return response()->json([
            'message' => 'Benutzer erfolgreich registriert.',
            'user' => [
                'id' => $user->id,
                'email' => $user->email,
                'role' => $user->role,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'phone' => $user->phone,
            ],
        ], 201);
    }

    /**
     * Get the authenticated user.
     */
    public function user(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'email' => $user->email,
                'role' => $user->role,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'full_name' => $user->full_name,
                'phone' => $user->phone,
                'email_verified_at' => $user->email_verified_at,
            ],
        ], 200);
    }

    /**
     * Send password reset link.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        $status = Password::sendResetLink(
            $request->only('email')
        );

        if ($status === Password::RESET_LINK_SENT) {
            return response()->json([
                'message' => 'Passwort-Reset-Link wurde per E-Mail versendet.',
            ], 200);
        }

        throw ValidationException::withMessages([
            'email' => [__($status)],
        ]);
    }

    /**
     * Reset password.
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => 'required|confirmed|min:8',
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                ])->save();
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return response()->json([
                'message' => 'Passwort erfolgreich zurückgesetzt.',
            ], 200);
        }

        throw ValidationException::withMessages([
            'email' => [__($status)],
        ]);
    }

    /**
     * Resend email verification notification.
     */
    public function resendVerification(Request $request): JsonResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'E-Mail-Adresse bereits verifiziert.',
            ], 200);
        }

        $request->user()->sendEmailVerificationNotification();

        return response()->json([
            'message' => 'Verifizierungs-E-Mail wurde versendet.',
        ], 200);
    }
}

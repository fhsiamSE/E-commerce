<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use App\Mail\EmailVerificationCodeMail;
use App\Models\User;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $validateUser = validator::make(
            $request->all(),
            [
                'name' => 'required|string|max:255',
                'email' => 'required|string|email|max:255|unique:users',
                'phone_number' => 'required|string|max:30',
                'address' => 'required|string|max:255',
                'password' => 'required|string|min:8',
                'confirm_password' => 'required|string|same:password',
            ]
        );
        if($validateUser->fails()){
            return response()->json([
                'status' => false,
                'message' => 'Validation error',
                'errors' => $validateUser->errors()
            ], 401);
        }
        $user = User::create([
            'name' => $request->name,
            'email' => strtolower(trim($request->email)),
            'phone_number' => $request->phone_number,
            'address' => $request->address,
            'password' => $request->password,
            'role' => 'customer',
        ]);

        $emailSent = $this->sendEmailVerificationCode($user);

        return response()->json([
            'status' => true,
            'message' => $emailSent
                ? 'Account created. Check your email for the verification code.'
                : 'Account created, but the verification email could not be sent. Request a new code.',
            'verification_required' => true,
            'verification_email_sent' => $emailSent,
            'email' => $user->email,
        ], 201);
    }

    public function verifyEmailCode(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email|max:255',
            'code' => 'required|digits:6',
        ]);

        return DB::transaction(function () use ($validated) {
            $user = User::where('email', strtolower(trim($validated['email'])))
                ->lockForUpdate()
                ->first();

            $verification = $user
                ? DB::table('email_verification_codes')
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->first()
                : null;

            if (!$user || $user->email_verified_at || !$verification) {
                return response()->json([
                    'status' => false,
                    'message' => 'The verification code is invalid or expired.',
                ], 422);
            }

            if (now()->greaterThanOrEqualTo($verification->expires_at)) {
                DB::table('email_verification_codes')
                    ->where('user_id', $user->id)
                    ->delete();

                return response()->json([
                    'status' => false,
                    'message' => 'The verification code is invalid or expired. Request a new code.',
                ], 422);
            }

            if (!Hash::check($validated['code'], $verification->code_hash)) {
                $attempts = $verification->attempts + 1;

                if ($attempts >= 5) {
                    DB::table('email_verification_codes')
                        ->where('user_id', $user->id)
                        ->delete();

                    return response()->json([
                        'status' => false,
                        'message' => 'Too many incorrect codes. Request a new code.',
                    ], 422);
                }

                DB::table('email_verification_codes')
                    ->where('user_id', $user->id)
                    ->update([
                        'attempts' => $attempts,
                        'updated_at' => now(),
                    ]);

                return response()->json([
                    'status' => false,
                    'message' => 'The verification code is invalid.',
                ], 422);
            }

            $user->forceFill([
                'email_verified_at' => now(),
            ])->save();

            DB::table('email_verification_codes')
                ->where('user_id', $user->id)
                ->delete();

            return response()->json([
                'status' => true,
                'message' => 'Email verified. You can now sign in.',
            ]);
        });
    }

    public function resendEmailVerificationCode(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email|max:255',
        ]);

        $user = User::where('email', strtolower(trim($validated['email'])))->first();

        if ($user && !$user->email_verified_at) {
            $this->sendEmailVerificationCode($user);
        }

        return response()->json([
            'status' => true,
            'message' => 'If this email needs verification, a new code has been sent.',
        ]);
    }

    private function sendEmailVerificationCode(User $user): bool
    {
        $code = (string) random_int(100000, 999999);
        $now = now();

        DB::table('email_verification_codes')->updateOrInsert(
            ['user_id' => $user->id],
            [
                'code_hash' => Hash::make($code),
                'expires_at' => $now->copy()->addMinutes(10),
                'attempts' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        try {
            Mail::to($user->email)->send(new EmailVerificationCodeMail($user, $code));

            return true;
        } catch (\Throwable $exception) {
            Log::error('Registration verification email could not be sent.', [
                'user_id' => $user->id,
                'exception' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    public function login(Request $request)
    {
         $validateUser = validator::make(
            $request->all(),
            [
                'email' => 'required|string|email|max:255',
                'password' => 'required|string|min:8',
            ]
        );
         if($validateUser->fails()){
            return response()->json([
                'status' => false,
                'message' => 'Authentication Fails',
                'errors' => $validateUser->errors()
            ], 404);
        }
        if(Auth::attempt([ 'email' => $request->email, 'password' => $request->password])){
            $authUser = Auth::user();

            if (!$authUser->email_verified_at) {
                Auth::logout();

                return response()->json([
                    'status' => false,
                    'email_not_verified' => true,
                    'email' => $authUser->email,
                    'message' => 'Verify your email address before signing in.',
                ], 403);
            }

            return response()->json([
                'status' => true,
                'message' => 'User logged in successfully',
                'token' => $authUser->createToken('MyApp')->plainTextToken,
                'token_type' => 'bearer'
            ], 200);
        }else{
             return response()->json([
                'status' => false,
                'message' => 'Email id and password dose not matched',
                'errors' => $validateUser->errors()
            ], 404);
        }

    }
     public function logout(Request $request)
    {
        $user = $request->user();
        $user->tokens()->delete();

        return response()->json([
            'status' => true,
            'message' => 'User logged out successfully'
        ], 200);
    }

    public function user(Request $request)
    {
        return response()->json([
            'status' => true,
            'user' => $request->user()
        ], 200);
    }
    public function update(Request $request)
{
    $user = $request->user();

    $validated = $request->validate([
        'name' => 'required|string|max:255',
        'email' => 'required|email|max:255|unique:users,email,' . $user->id,
        'phone_number' => 'nullable|string|max:30',
        'address' => 'nullable|string|max:500',
    ]);

    $user->update($validated);

    return response()->json([
        'success' => true,
        'message' => 'Profile updated successfully.',
        'user' => $user,
    ]);
}
}

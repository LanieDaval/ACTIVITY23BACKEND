<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Tymon\JWTAuth\Facades\JWTAuth;
use Tymon\JWTAuth\Exceptions\JWTException;
use Carbon\Carbon;
use DB;

class AuthController extends Controller
{
    // POST /api/register
    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|max:100',
            'last_name'  => 'required|string|max:100',
            'email'      => 'required|email|unique:users,email',
            'password'   => 'required|min:6',
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()->first()], 422);
        }

        $verificationToken = Str::random(64);
        $tokenExpiry = Carbon::now()->addHours(24);

        $user = User::create([
            'first_name'         => $request->first_name,
            'last_name'          => $request->last_name,
            'email'              => $request->email,
            'password'           => Hash::make($request->password),
            'is_verified'        => false,
            'verification_token' => $verificationToken,
            'token_expiry'       => $tokenExpiry,
        ]);

        $emailSent = false;
        try {
            $verificationLink = config('app.url') . '/verify-email.html?token=' . $verificationToken . '&userId=' . $user->id;
            Mail::send([], [], function ($message) use ($user, $verificationLink) {
                $message->to($user->email)
                    ->subject('Email Verification - Software Shop')
                    ->html($this->getVerificationEmailHTML($user->first_name, $verificationLink));
            });
            $emailSent = true;
        } catch (\Exception $e) {
            \Log::error('Verification email failed: ' . $e->getMessage());
        }

        return response()->json([
            'message'           => $emailSent
                ? 'Registration successful! Check your email to verify your account.'
                : 'Registration successful! Email could not be sent. Use the verification link.',
            'userId'            => $user->id,
            'emailSent'         => $emailSent,
            'verificationToken' => $verificationToken,
            'verificationLink'  => config('app.url') . '/verify-email.html?token=' . $verificationToken . '&userId=' . $user->id,
        ], 201);
    }

    // POST /api/login
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email'    => 'required|email',
            'password' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()->first()], 422);
        }

        $user = User::where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json(['error' => 'Invalid email or password'], 401);
        }

        if (!$user->is_verified) {
            return response()->json(['error' => 'Please verify your email before logging in.'], 403);
        }

        try {
            $token = JWTAuth::fromUser($user);
        } catch (JWTException $e) {
            return response()->json(['error' => 'Could not create token'], 500);
        }

        return response()->json([
            'message' => 'Login successful',
            'token'   => $token,
            'user'    => [
                'id'         => $user->id,
                'first_name' => $user->first_name,
                'last_name'  => $user->last_name,
                'email'      => $user->email,
                'is_verified'=> $user->is_verified,
                'profile_picture' => $user->profile_picture,
            ],
        ]);
    }

    // POST /api/logout
    public function logout(Request $request)
    {
        try {
            JWTAuth::invalidate(JWTAuth::getToken());
            return response()->json(['message' => 'Logged out successfully']);
        } catch (JWTException $e) {
            return response()->json(['error' => 'Failed to logout'], 500);
        }
    }

    // GET /api/verify-email?token=&userId=
    public function verifyEmail(Request $request)
    {
        $token  = $request->query('token');
        $userId = $request->query('userId');

        if (!$token || !$userId) {
            return response()->json(['error' => 'Invalid verification link'], 400);
        }

        $user = User::find($userId);

        if (!$user) {
            return response()->json(['error' => 'User not found'], 404);
        }

        if ($user->is_verified) {
            return response()->json(['message' => 'Email already verified. You can login.']);
        }

        if ($user->verification_token !== $token) {
            return response()->json(['error' => 'Invalid verification token'], 400);
        }

        if ($user->token_expiry && Carbon::now()->isAfter($user->token_expiry)) {
            return response()->json(['error' => 'Verification link has expired. Please register again.'], 400);
        }

        $user->is_verified        = true;
        $user->verification_token = null;
        $user->token_expiry       = null;
        $user->save();

        return response()->json(['message' => 'Email verified successfully! You can now login.']);
    }

    // POST /api/forgot-password
    public function forgotPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()->first()], 422);
        }

        $user = User::where('email', $request->email)->first();

        // Always return success to prevent user enumeration
        if (!$user) {
            return response()->json(['message' => 'If this email exists, a reset link has been sent.']);
        }

        $token = Str::random(64);
        $expiry = Carbon::now()->addHour();

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $request->email],
            ['token' => $token, 'user_id' => $user->id, 'expires_at' => $expiry, 'created_at' => Carbon::now(), 'updated_at' => Carbon::now()]
        );

        $emailSent = false;
        try {
            $resetLink = config('app.url') . '/reset-password.html?token=' . $token . '&email=' . urlencode($request->email);
            Mail::send([], [], function ($message) use ($user, $resetLink) {
                $message->to($user->email)
                    ->subject('Password Reset - Software Shop')
                    ->html($this->getPasswordResetEmailHTML($user->first_name, $resetLink));
            });
            $emailSent = true;
        } catch (\Exception $e) {
            \Log::error('Password reset email failed: ' . $e->getMessage());
        }

        return response()->json([
            'message'   => 'If this email exists, a reset link has been sent.',
            'emailSent' => $emailSent,
        ]);
    }

    // POST /api/reset-password
    public function resetPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'token'    => 'required',
            'email'    => 'required|email',
            'password' => 'required|min:6',
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()->first()], 422);
        }

        $record = DB::table('password_reset_tokens')
            ->where('email', $request->email)
            ->where('token', $request->token)
            ->first();

        if (!$record) {
            return response()->json(['error' => 'Invalid or expired reset token'], 400);
        }

        if (Carbon::now()->isAfter($record->expires_at)) {
            return response()->json(['error' => 'Reset link has expired. Please request a new one.'], 400);
        }

        $user = User::where('email', $request->email)->first();
        if (!$user) {
            return response()->json(['error' => 'User not found'], 404);
        }

        $user->password = Hash::make($request->password);
        $user->save();

        DB::table('password_reset_tokens')->where('email', $request->email)->delete();

        return response()->json(['message' => 'Password reset successfully! You can now login.']);
    }

    private function getVerificationEmailHTML($name, $link)
    {
        return '
        <div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;background:#fff;padding:30px;border-radius:10px;">
            <div style="background:#8B0000;padding:20px;border-radius:8px 8px 0 0;text-align:center;">
                <h1 style="color:#fff;margin:0;">Software Shop</h1>
            </div>
            <div style="padding:30px;">
                <h2 style="color:#8B0000;">Welcome, ' . htmlspecialchars($name) . '!</h2>
                <p>Thank you for registering. Please verify your email address:</p>
                <div style="text-align:center;margin:30px 0;">
                    <a href="' . $link . '" style="background:#8B0000;color:#fff;padding:14px 32px;text-decoration:none;border-radius:6px;font-weight:bold;display:inline-block;">Verify Email Address</a>
                </div>
                <p>Or copy this link: <br><small style="color:#555;">' . $link . '</small></p>
                <p style="color:#999;font-size:0.85rem;">This link expires in 24 hours. If you did not create this account, ignore this email.</p>
            </div>
        </div>';
    }

    private function getPasswordResetEmailHTML($name, $link)
    {
        return '
        <div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;background:#fff;padding:30px;border-radius:10px;">
            <div style="background:#8B0000;padding:20px;border-radius:8px 8px 0 0;text-align:center;">
                <h1 style="color:#fff;margin:0;">Software Shop</h1>
            </div>
            <div style="padding:30px;">
                <h2 style="color:#8B0000;">Password Reset, ' . htmlspecialchars($name) . '</h2>
                <p>We received a request to reset your password. Click below to proceed:</p>
                <div style="text-align:center;margin:30px 0;">
                    <a href="' . $link . '" style="background:#8B0000;color:#fff;padding:14px 32px;text-decoration:none;border-radius:6px;font-weight:bold;display:inline-block;">Reset Password</a>
                </div>
                <p>Or copy this link: <br><small style="color:#555;">' . $link . '</small></p>
                <p style="color:#999;font-size:0.85rem;">This link expires in 1 hour. If you did not request this, ignore this email.</p>
            </div>
        </div>';
    }
}

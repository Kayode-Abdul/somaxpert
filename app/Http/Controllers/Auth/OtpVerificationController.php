<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Otp;
use App\Mail\AccountChangeOtpMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class OtpVerificationController extends Controller
{
    /**
     * Send an OTP to the authenticated user.
     */
    public function send(Request $request)
    {
        $request->validate([
            'action' => 'required|string',
        ]);

        $user = $request->user();
        $action = $request->action;

        // Invalidate any existing OTPs for this user and action
        Otp::where('user_id', $user->id)
            ->where('action', $action)
            ->delete();

        // Generate a 6-digit OTP
        $otpCode = (string) random_int(100000, 999999);

        // Store OTP in database
        Otp::create([
            'user_id' => $user->id,
            'action' => $action,
            'otp_code' => Hash::make($otpCode),
            'expires_at' => now()->addMinutes(10),
        ]);

        // Send Email
        Mail::to($user->email)->send(new AccountChangeOtpMail($otpCode));

        return response()->json(['message' => 'OTP sent successfully.']);
    }

    /**
     * Verify the provided OTP.
     */
    public function verify(Request $request)
    {
        $request->validate([
            'action' => 'required|string',
            'otp_code' => 'required|string|size:6',
        ]);

        $user = $request->user();
        $action = $request->action;

        $otpRecord = Otp::where('user_id', $user->id)
            ->where('action', $action)
            ->latest()
            ->first();

        if (!$otpRecord) {
            return response()->json(['message' => 'No OTP found for this action.'], 400);
        }

        if ($otpRecord->expires_at->isPast()) {
            return response()->json(['message' => 'OTP has expired. Please request a new one.'], 400);
        }

        $attemptKey = "otp_attempts_{$user->id}_{$action}";
        $attempts = (int) $request->session()->get($attemptKey, 0);
        if ($attempts >= 5) {
            $otpRecord->delete();
            $request->session()->forget($attemptKey);

            return response()->json(['message' => 'Too many invalid OTP attempts. Please request a new code.'], 429);
        }

        if (!Hash::check($request->otp_code, $otpRecord->otp_code)) {
            $request->session()->put($attemptKey, $attempts + 1);

            return response()->json(['message' => 'Invalid OTP code.'], 400);
        }

        // OTP is valid. Mark the session as verified for this action (one-time until consumed).
        $request->session()->put("otp_verified_{$action}", true);
        $request->session()->forget($attemptKey);

        // Delete the OTP record to prevent reuse
        $otpRecord->delete();

        return response()->json(['message' => 'OTP verified successfully.']);
    }
}

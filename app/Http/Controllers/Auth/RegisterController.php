<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\OtpMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;

class RegisterController extends Controller
{
    // Show register form
    public function showRegistrationForm()
    {
         if (Auth::check()) {
        return redirect()->route('home'); // already logged in
    }

        return view('auth.register');
    }

    


    /**
     * Handle initial registration form submission.
     */
    public function register(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|min:8|confirmed',
        ]);

        // Store data in session for multi-step registration
        session(['register_data' => [
            'name' => $request->name,
            'email' => $request->email,
        ]]);

        // Create the account while the user completes their personal details.
        User::updateOrCreate(
            ['email' => $request->email],
            [
                'name' => $request->name,
                'password' => bcrypt($request->password),
                'account_status' => 'pending',
            ]
        );

        return redirect()->route('personal.info');
    }

    /**
     * Show personal info form.
     */
    public function personalInfo()
    {
        if (!session()->has('register_data')) {
            return redirect()->route('show.register');
        }

        return view('auth.personal-info');
    }

    /**
     * Store personal info and complete registration.
     */
    public function storePersonalInfo(Request $request)
    {
        $request->validate([
            'phone' => 'required',
            'address' => 'required',
            'dob' => 'required|date',
            'country' => 'required|string|max:255',
        ]);

        $data = session('register_data');

        if (!$data) {
            return redirect()->route('show.register');
        }

        $user = User::where('email', $data['email'])->first();

        if (!$user) {
            return redirect()->route('show.register');
        }

        $user->update([
            'phone' => $request->phone,
            'address' => $request->address,
            'dob' => $request->dob,
            'country' => $request->country,
            'email_verified_at' => now(),
            'otp' => null,
            'otp_expires_at' => null,
            'account_status' => 'approved',
            'approved_at' => now(),
        ]);

        session()->forget('register_data');
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('home');
    }

    /**
     * Show OTP verification form.
     */
    public function showOtpForm()
    {
        return view('auth.verify-otp');
    }

    /**
     * Verify OTP and complete registration.
     */
    public function verifyOtp(Request $request)
    {
        $request->validate([
            'otp' => 'required|digits:6',
        ]);

        $data = session('register_data');

        if (!$data) {
            return redirect()->route('show.register');
        }

        $user = User::where('email', $data['email'])->first();

        if (!$user) {
            return redirect()->route('show.register');
        }

        // If OTP expired, generate a new one and resend
        if (now()->greaterThan($user->otp_expires_at)) {
            $otp = rand(100000, 999999);
            $user->update([
                'otp' => $otp,
                'otp_expires_at' => now()->addMinutes(5),
            ]);

            Mail::to($user->email)->send(new OtpMail($otp));

            session()->put('register_data.otp', $otp);
            session()->put('register_data.otp_expires_at', now()->addMinutes(5));

            return back()->with('success', 'Your OTP expired. A new OTP has been sent to your email.');
        }

        // Check if OTP matches
        if ($request->otp != $user->otp) {
            return back()->withErrors(['otp' => 'Invalid verification code']);
        }

        // Complete registration
        $user->update([
            'phone' => $data['phone'],
            'address' => $data['address'],
            'dob' => $data['dob'],
            'country' => $data['country'],
            'email_verified_at' => now(),
            'otp' => null,
            'otp_expires_at' => null,
        ]);

        session()->forget('register_data');

        // Send welcome email
        Mail::to($user->email)->send(new WelcomeMail($user));

        // Show pending approval page instead of logging in
        return view('auth.pending-approval', ['user' => $user]);
    }
}



<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    public function showLogin(Request $request)
    {
        if (Auth::guard('admin')->check()) {
            return redirect('/admin');
        }

        return response()->view('admin.login', [
            'next' => $request->query('next', '/admin'),
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, private');
    }

    public function login(Request $request)
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        $password = (string) $request->input('password', '');
        $next = (string) $request->input('next', '/admin');
        if (!str_starts_with($next, '/admin') && !str_starts_with($next, '/invoice')) {
            $next = '/admin';
        }

        $rateKey = 'admin-login:' . $request->ip() . '|' . $email;
        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            $seconds = RateLimiter::availableIn($rateKey);
            $mins = max(1, (int) ceil($seconds / 60));
            return back()
                ->withInput(['email' => $email, 'next' => $next])
                ->withErrors(['email' => "Too many failed sign-in attempts. Try again in {$mins} minute(s)."]);
        }

        $user = AdminUser::where('email', $email)->first();
        if (!$user || !$user->active || !Hash::check($password, $user->password)) {
            RateLimiter::hit($rateKey, 900);
            return back()
                ->withInput(['email' => $email, 'next' => $next])
                ->withErrors(['email' => 'Invalid email or password.']);
        }

        RateLimiter::clear($rateKey);
        Auth::guard('admin')->login($user, true);
        $request->session()->regenerate();
        $user->update(['last_login_at' => now()]);

        return redirect()->intended($next);
    }

    public function logout(Request $request)
    {
        Auth::guard('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}

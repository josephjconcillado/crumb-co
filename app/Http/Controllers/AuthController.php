<?php

namespace App\Http\Controllers;

use App\Models\{CustomerProfile, LoyaltyAccount, Role, User};
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB, Hash, Password};
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as Strong;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public static function me(Request $r): ?array
    {
        $u = $r->user();
        return $u ? ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone, 'role' => $u->role->name, 'verified' => (bool) $u->email_verified_at, 'points' => $u->loyalty?->points ?? 0, 'unread' => $u->unreadNotifications()->count()] : null;
    }

    public function register(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:120', 'email' => 'required|email:rfc|max:190|unique:users', 'phone' => 'nullable|string|max:30', 'password' => ['required', Strong::min(10)], 'birthday' => 'nullable|date|before:today', 'referral' => 'nullable|string|max:12', 'marketing' => 'boolean'], ['email.unique' => 'An account already uses this email. Log in instead.']);
        $u = DB::transaction(function () use ($d) {
            $u = User::create(['role_id' => Role::where('name', 'customer')->value('id'), 'name' => $d['name'], 'email' => strtolower($d['email']), 'phone' => $d['phone'] ?? null, 'password' => $d['password']]);
            do { $code = strtoupper(Str::random(8)); } while (CustomerProfile::where('referral_code', $code)->exists());
            CustomerProfile::create(['user_id' => $u->id, 'birthday' => $d['birthday'] ?? null, 'referral_code' => $code, 'marketing_opt_in' => $d['marketing'] ?? false, 'referred_by' => ($d['referral'] ?? null) ? CustomerProfile::where('referral_code', strtoupper($d['referral']))->value('user_id') : null]);
            LoyaltyAccount::create(['user_id' => $u->id]);
            return $u;
        });
        $u->notify(new \App\Notifications\VerifyAddress);
        Auth::login($u); $r->session()->regenerate();
        return ['user' => self::me($r)];
    }

    public function login(Request $r)
    {
        $d = $r->validate(['email' => 'required|email', 'password' => 'required|string', 'remember' => 'boolean']);
        if (! Auth::attempt(['email' => strtolower($d['email']), 'password' => $d['password'], 'is_active' => true], $d['remember'] ?? false)) throw ValidationException::withMessages(['email' => 'That email and password do not match.']);
        $r->session()->regenerate();
        return ['user' => self::me($r)];
    }

    public function logout(Request $r) { Auth::guard('web')->logout(); $r->session()->invalidate(); $r->session()->regenerateToken(); return ['ok' => true]; }

    public function forgot(Request $r)
    {
        Password::sendResetLink(['email' => strtolower($r->validate(['email' => 'required|email'])['email'])]);
        return ['message' => 'If an account uses that email, a reset link is on its way.'];
    }

    public function reset(Request $r)
    {
        $d = $r->validate(['email' => 'required|email', 'token' => 'required|string', 'password' => ['required', Strong::min(10)]]);
        $s = Password::reset($d, function (User $u, string $p) {
            $u->forceFill(['password' => $p, 'remember_token' => Str::random(60)])->save(); DB::table('sessions')->where('user_id', $u->id)->delete(); event(new PasswordReset($u));
        });
        if ($s !== Password::PASSWORD_RESET) throw ValidationException::withMessages(['email' => 'This reset link has expired. Ask for a new one.']);
        return ['message' => 'Password changed. You can log in now.'];
    }

    public function verify(Request $r, int $id, string $hash)
    {
        $u = User::findOrFail($id); abort_unless(hash_equals(sha1($u->email), $hash), 403);
        if (! $u->hasVerifiedEmail()) $u->markEmailAsVerified();
        return redirect('/account?verified=1');
    }

    public function resendVerification(Request $r) { if (! $r->user()->hasVerifiedEmail()) $r->user()->notify(new \App\Notifications\VerifyAddress); return ['message' => 'Verification email sent.']; }
}

<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\User;
use App\Support\Rules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;

class AccountController extends Controller
{
    public function index(Request $request)
    {
        return view('account.index', [
            'appointments' => $request->user()->allAppointments()->with('mechanic')->chronological('desc')->limit(50)->get(),
        ]);
    }

    public function register(Request $request)
    {
        $user = User::create($request->validate([
            'email' => 'required|unique:users,email|'.Rules::EMAIL,
            'password' => Rules::NEW_PASSWORD,
        ] + $this->detailRules(), Rules::MESSAGES));

        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/account')->with('success', 'Account created. Appointments you book while logged in appear here.');
    }

    public function details(Request $request)
    {
        return view('account.details', ['known' => $request->user()->knownDetails()]);
    }

    public function saveDetails(Request $request)
    {
        $user = $request->user();
        $data = $request->validate($this->detailRules($user), Rules::MESSAGES);
        // Bookings found by the old phone number stay with the account.
        $user->allAppointments()->whereNull('user_id')->update(['user_id' => $user->id]);
        $user->update($data);

        return redirect('/account/details')->with('success', 'Details saved. The booking form uses them from now on.');
    }

    public function login(Request $request)
    {
        ['login' => $login, 'password' => $password] = $request->validate([
            'login' => 'required|string|max:100',
            'password' => Rules::PASSWORD,
        ], ['login.required' => 'Enter your email or phone number.']);

        $who = str_contains($login, '@')
            ? ['email' => mb_strtolower($login)]
            : ['phone' => Appointment::normalizePhone($login)];

        if (! Auth::attempt($who + ['password' => $password], true)) {
            return back()->withErrors(['login' => 'That login and password do not match.'])->onlyInput('login');
        }

        $request->session()->regenerate();

        return redirect()->intended('/account');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    public function cancel(Request $request)
    {
        $ids = $request->validate(['ids' => 'required|array|max:20', 'ids.*' => 'integer'])['ids'];

        return back()->with(Appointment::cancel($request->user()->allAppointments()->with('mechanic')->whereKey($ids)->get()));
    }

    public function sendResetLink(Request $request)
    {
        $email = $request->validate(['email' => 'required|email|max:191']);
        // After the response, or the wait for the mail server would show which addresses exist.
        defer(fn () => rescue(fn () => Password::sendResetLink($email)));

        // Same answer either way, so this form does not reveal who has an account.
        return back()->with('success', 'If that email has an account, a reset link is on its way.');
    }

    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'token' => 'required|string|max:100',
            'email' => 'required|email|max:191',
            'password' => Rules::NEW_PASSWORD,
        ], Rules::MESSAGES);

        $status = Password::reset($data, function (User $user, string $password) {
            // A new remember token logs out every other device.
            $user->forceFill(['password' => $password])->setRememberToken(str()->random(60));
            $user->save();
        });

        return $status === Password::PasswordReset
            ? redirect()->route('login')->with('success', 'Password changed. Log in with the new one.')
            : back()->withErrors(['email' => 'This reset link is invalid or has expired. Ask for a new one.'])->onlyInput('email');
    }

    /** $user is the account being edited, which may keep its own phone number. */
    private function detailRules(?User $user = null): array
    {
        $unused = function (string $field, string $phone, \Closure $fail) use ($user) {
            if (User::where('phone', Appointment::normalizePhone($phone))->whereKeyNot($user?->id)->exists()) {
                $fail('Another account already uses this phone number.');
            }
        };

        return ['name' => Rules::NAME, 'phone' => ['bail', ...Rules::PHONE, $unused], 'address' => Rules::ADDRESS] + Rules::CAR;
    }
}

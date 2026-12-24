<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Support\Rules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email|max:191',
            'password' => Rules::PASSWORD,
        ]);

        $admin = Admin::where('email', $credentials['email'])->first();

        if (! $admin || $admin->isLeftFromDemo() || ! Hash::check($credentials['password'], $admin->password)) {
            return back()->withErrors(['email' => 'That email and password do not match.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        $request->session()->put(['admin_id' => $admin->id, 'admin_hash' => $admin->password]);

        return redirect()->route('admin.dashboard');
    }

    public function logout(Request $request)
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}

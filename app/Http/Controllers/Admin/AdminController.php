<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AdminLog;
use App\Support\Rules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public function store(Request $request)
    {
        $admin = Admin::create($request->validate([
            'name' => Rules::NAME,
            'email' => 'required|unique:admins,email|'.Rules::EMAIL,
            'password' => Rules::NEW_PASSWORD,
        ], Rules::MESSAGES));

        AdminLog::record("Added admin {$admin->name} ({$admin->email})");

        return back()->with('success', 'Admin added.');
    }

    public function password(Request $request)
    {
        $data = $request->validate(['current_password' => Rules::PASSWORD, 'password' => Rules::NEW_PASSWORD], Rules::MESSAGES);
        $admin = Admin::findOrFail($request->session()->get('admin_id'));

        if (! Hash::check($data['current_password'], $admin->password)) {
            return back()->withErrors(['current_password' => 'That is not your current password.']);
        }

        $admin->update(['password' => $data['password']]);
        $request->session()->regenerate();
        $request->session()->put('admin_hash', $admin->password);
        AdminLog::record('Changed their own password');

        return redirect('/admin/dashboard?tab=admins')->with('success', 'Password changed. Your other sessions are logged out.');
    }

    public function header(Request $request)
    {
        $data = $request->validate([
            'first' => ['required', Rule::in(array_keys(Admin::TABS))],
            'second' => ['required', Rule::in(array_keys(Admin::TABS)), 'different:first'],
        ], ['second.different' => 'Choose two different pages.', '*' => 'Choose a page from the list.']);

        $request->attributes->get('admin')->update(['header_tabs' => [$data['first'], $data['second']]]);

        return back()->with('success', 'Header links saved.');
    }

    public function destroy(Request $request, $id)
    {
        if ((int) $id === $request->session()->get('admin_id')) {
            return back()->with('error', 'You cannot delete your own admin account.');
        }

        $admin = Admin::findOrFail($id);
        $admin->delete();
        AdminLog::record("Deleted admin {$admin->name} ({$admin->email})");

        return back()->with('success', 'Admin deleted.');
    }
}

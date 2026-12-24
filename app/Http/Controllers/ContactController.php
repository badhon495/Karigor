<?php

namespace App\Http\Controllers;

use App\Models\ContactIssue;
use App\Support\Rules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class ContactController extends Controller
{
    private const PROBLEM_TYPES = ['Appointment Issue', 'Mechanic Complaint', 'Service Quality', 'Billing Problem', 'Other'];

    public function create()
    {
        return view('contact.create', ['types' => self::PROBLEM_TYPES]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_name' => Rules::NAME,
            'phone' => Rules::PHONE,
            'problem_type' => ['required', Rule::in(self::PROBLEM_TYPES)],
            'problem_description' => 'required|string|min:10|max:1000',
        ], Rules::MESSAGES);

        try {
            ContactIssue::create($validated);
        } catch (\Throwable $e) {
            // The outer message repeats the whole query, with the customer's name, phone and address.
            Log::error('Error saving contact issue', ['error' => ($e->getPrevious() ?? $e)->getMessage()]);

            return back()->withErrors(['error' => 'Your message was not saved. Send it again in a moment.'])->withInput();
        }

        return back()->with('success', 'Message sent. The workshop will call you on '.$validated['phone'].'.');
    }
}

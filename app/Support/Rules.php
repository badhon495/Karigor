<?php

namespace App\Support;

/** Limits for fields that appear in more than one form. The maxlength in the views must match. */
class Rules
{
    /** Letters, spaces, dots, dashes and apostrophes, so "Md. Karim" and "O'Neil" pass. */
    public const NAME = ['required', 'string', 'min:2', 'max:60', "regex:/^[A-Za-z][A-Za-z .'’-]*$/u"];

    /** 6 to 15 digits, so "0-----" is not a phone number. No number in the world is longer. */
    public const PHONE = ['required', 'string', 'max:20', 'regex:/^(?=(?:\D*\d){6})(?!(?:\D*\d){16})\+?[0-9][0-9 \-()]{5,}$/'];

    public const EMAIL = 'email|max:100';

    public const ADDRESS = 'nullable|string|min:5|max:150';

    public const CAR = [
        'car_model' => ['required', 'string', 'min:2', 'max:60', 'regex:/[A-Za-z0-9]/'],
        'car_license' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[A-Za-z0-9][A-Za-z0-9 .\/-]*$/'],
        'car_engine' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9][A-Za-z0-9 \/-]{2,}$/'],
    ];

    /** The password hash ignores everything after 72 bytes, and crashes on a null byte. */
    public const NEW_PASSWORD = 'required|string|min:8|max:72|not_regex:/\0/|confirmed';

    /** Looser, so nobody with an older, longer password is locked out. */
    public const PASSWORD = 'required|string|max:255';

    public const MESSAGES = [
        'min' => ['string' => 'Enter at least :min characters.', 'numeric' => 'Enter :min or more.', 'array' => 'Choose at least :min.', 'file' => 'This file is too small.'],
        'max' => ['string' => 'Keep this to :max characters or fewer.', 'numeric' => 'Enter :max or less.', 'array' => 'Choose :max or fewer.', 'file' => 'This file is too big.'],
        'name.regex' => 'Use letters, spaces, dots and dashes only.',
        'user_name.regex' => 'Use letters, spaces, dots and dashes only.',
        'car_model.regex' => 'Enter the make and model, for example Toyota Axio 2015.',
        'car_license.regex' => 'Enter the licence number, for example DHAKA METRO-GA-11-1200.',
        'car_engine.regex' => 'Use letters, numbers, spaces and dashes only, at least 3 characters.',
        'phone.regex' => 'Enter a phone number, for example 01712 345678.',
    ];
}

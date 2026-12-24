<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class CheckInput
{
    /** Keyboard characters, plus the curly quotes and dashes that phones type by themselves. */
    private const ENGLISH = '/^[\x20-\x7E\s‘’“”–—…]*$/u';

    public function handle(Request $request, Closure $next)
    {
        // No person types a null byte, and dates and PostgreSQL crash on one.
        abort_if(str_contains(rawurldecode($request->getQueryString() ?? ''), "\0"), 400);

        // PostgreSQL compares case, so A@x.com and a@x.com would be two accounts.
        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower($request->input('email'))]);
        }

        // Browsers send a line break as two characters but count it as one, so text at the limit would be refused.
        $body = $request->request->all();
        array_walk_recursive($body, function (&$value) {
            $value = is_string($value) ? str_replace("\r\n", "\n", $value) : $value;
        });
        $request->request->replace($body);

        // Every form is checked here, so a new one cannot forget it. Passwords may hold anything.
        if (! $request->isMethodSafe()) {
            $fields = Arr::dot($request->except('password', 'password_confirmation', 'current_password'));
            $wrong = array_filter($fields, fn ($v) => is_string($v) && ! preg_match(self::ENGLISH, $v));
            if ($wrong) {
                throw ValidationException::withMessages(array_fill_keys(array_keys($wrong), 'Use English letters and numbers only.'));
            }
        }

        return $next($request);
    }
}

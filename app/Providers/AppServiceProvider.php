<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Without a mail server, emails only reach the log, so pages must not promise them.
        View::share('sendsMail', ! in_array(config('mail.default'), ['log', 'array']));

        // Built from APP_URL, not the request: a forged Host header must not decide where the link goes.
        ResetPassword::createUrlUsing(fn ($user, string $token) => rtrim(config('app.url'), '/')
            .route('password.reset', ['token' => $token, 'email' => $user->email], false));

        if ($this->app->isProduction()) {
            URL::forceHttps();
        }
    }
}

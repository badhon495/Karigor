<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@hasSection('title')@yield('title') | Karigor @else Karigor car workshop @endif</title>
    <meta name="description" content="Book a two-hour slot with a mechanic at Karigor car workshop. No account needed.">
    <meta name="theme-color" content="#5b1027">
    <link rel="icon" href="{{ asset('favicon.svg') }}?v={{ filemtime(public_path('favicon.svg')) }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="preload" href="{{ asset('fonts/anek-bangla-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    <script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}" defer></script>
</head>
<body>
    <a class="skip" href="#main">Skip to content</a>
    <header class="site-header">
        <div class="wrap">
            <a class="wordmark" href="{{ url('/') }}"><img src="{{ asset('logo.svg') }}?v={{ filemtime(public_path('logo.svg')) }}" alt="Karigor" width="117" height="38"></a>
            <nav aria-label="Main">
                @php
                    $signedIn = request()->attributes->get('admin');
                    // Pages below a link in the header mark that link too, as "true" because the link itself opens another page.
                    $section = match (true) {
                        request()->is('admin/mechanic/*') => 'mechanics',
                        request()->is('admin/block/*') => 'appointments',
                        request()->is('admin/car/*') => 'day',
                        request()->is('appointment/*') => 'account',
                        request()->is('account/register', 'account/forgot-password', 'account/reset-password/*') => 'login',
                        default => null,
                    };
                @endphp
                @if ($signedIn)
                    @foreach ($signedIn->headerTabs() as $key)
                        <a href="{{ route('admin.dashboard', $key === 'day' ? [] : ['tab' => $key]) }}" @if (($tab ?? null) === $key) aria-current="page" @elseif ($section === $key) aria-current="true" @endif>{{ $key === 'issues' ? 'Issues' : App\Models\Admin::TABS[$key] }}</a>
                    @endforeach
                @else
                    @foreach (['book-appointment' => 'Book appointment'] + (auth()->check() ? ['account' => 'My appointments'] : ['track' => 'Track appointment']) as $path => $label)
                        <a href="{{ url($path) }}" @if (request()->is($path)) aria-current="page" @elseif ($section === $path) aria-current="true" @endif>{{ $label }}</a>
                    @endforeach
                @endif
            </nav>
            @if ($signedIn)
                <div class="tools">
                    <details class="menu">
                        <summary>Admin</summary>
                        <div>
                            <a href="{{ route('admin.dashboard') }}" @if (request()->is('admin/dashboard')) aria-current="page" @elseif ($section) aria-current="true" @endif>Dashboard</a>
                            <a href="{{ url('/admin/profile') }}" @if (request()->is('admin/profile')) aria-current="page" @endif>Edit profile</a>
                            <form action="{{ route('admin.logout') }}" method="POST">@csrf <button>Log out</button></form>
                        </div>
                    </details>
                </div>
            @elseif (! request()->is('admin', 'admin/*'))
                <div class="tools">
                    @auth
                        <details class="menu">
                            <summary>My profile</summary>
                            <div>
                                <a href="{{ url('/account/details') }}" @if (request()->is('account/details')) aria-current="page" @endif>Edit profile</a>
                                <form action="{{ url('/account/logout') }}" method="POST">@csrf <button>Log out</button></form>
                            </div>
                        </details>
                    @else
                        <a href="{{ route('login') }}" @if (request()->routeIs('login')) aria-current="page" @elseif ($section === 'login') aria-current="true" @endif>Log in</a>
                    @endauth
                </div>
            @endif
        </div>
    </header>

    <main id="main">
        @yield('content')
    </main>

    <footer class="site-footer">
        <div class="wrap">
            <address>
                <strong>Karigor car workshop</strong><br>
                Plot 12, Tejgaon Industrial Area, Dhaka 1208
            </address>
            <div>
                <p>Every day, 8 AM to 5 PM<br>{{ config('app.phone') }}<br>{{ config('app.email') }}</p>
                <a class="button" href="{{ url('/contact-admin') }}" @if (request()->is('contact-admin')) aria-current="page" @endif>Contact us</a>
            </div>
            <p class="demo-note">This is a demo project. The workshop, people and contact details are made up, so please don’t enter your real details.</p>
        </div>
    </footer>
</body>
</html>

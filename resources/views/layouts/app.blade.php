<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Track your volunteer hours">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if(isset($org) && $org)
        <meta name="theme-color" content="{{ $org->accent_color }}">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <link rel="manifest" href="{{ route('org.manifest', $org) }}">
    @endif

    <title>@yield('title', $org->name ?? 'Voluntrack') — {{ $org->name ?? 'Voluntrack' }}</title>

    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @if(isset($org) && $org)
    {{-- Override Bootstrap's primary colour using per-component CSS custom properties.
         No Sass compilation required — pure runtime theming. --}}
    <style>
        :root {
            --org-accent:     {{ $org->accent_color }};
            --org-accent-rgb: {{ $org->accent_color_rgb }};
            --bs-primary:     {{ $org->accent_color }};
            --bs-primary-rgb: {{ $org->accent_color_rgb }};
            --bs-link-color:       color-mix(in srgb, {{ $org->accent_color }} 40%, #10271d);
            --bs-link-hover-color: color-mix(in srgb, {{ $org->accent_color }} 25%, #10271d);
        }
        .btn-primary {
            --bs-btn-bg:                  {{ $org->accent_color }};
            --bs-btn-color:               {{ $org->accent_text_color }};
            --bs-btn-border-color:        {{ $org->accent_color }};
            --bs-btn-hover-bg:            {{ $org->accent_color }};
            --bs-btn-hover-color:         {{ $org->accent_text_color }};
            --bs-btn-hover-border-color:  {{ $org->accent_color }};
            --bs-btn-active-bg:           {{ $org->accent_color }};
            --bs-btn-active-color:        {{ $org->accent_text_color }};
            --bs-btn-active-border-color: {{ $org->accent_color }};
            --bs-btn-disabled-bg:         {{ $org->accent_color }};
            --bs-btn-disabled-color:      {{ $org->accent_text_color }};
            --bs-btn-disabled-border-color: {{ $org->accent_color }};
        }
        .btn-outline-primary {
            --bs-btn-color:              color-mix(in srgb, {{ $org->accent_color }} 40%, #10271d);
            --bs-btn-border-color:       color-mix(in srgb, {{ $org->accent_color }} 40%, #10271d);
            --bs-btn-hover-bg:           {{ $org->accent_color }};
            --bs-btn-hover-color:        {{ $org->accent_text_color }};
            --bs-btn-hover-border-color: {{ $org->accent_color }};
            --bs-btn-active-bg:          {{ $org->accent_color }};
            --bs-btn-active-color:       {{ $org->accent_text_color }};
        }
        .btn-primary:hover { box-shadow: 0 0 0 .15rem color-mix(in srgb, {{ $org->accent_color }} 25%, transparent); }
        .text-primary  { color: color-mix(in srgb, {{ $org->accent_color }} 40%, #10271d) !important; }
        .border-primary { border-color: {{ $org->accent_color }} !important; }
        .bg-primary    { background-color: {{ $org->accent_color }} !important; }
    </style>
    @endif

    @stack('styles')
</head>
<body class="public-shell @yield('body-class')">
    <a class="skip-link" href="#main-content">Skip to content</a>
    <nav class="navbar bg-body-tertiary border-bottom mb-4">
        <div class="container">
            <a href="{{ isset($org) && $org ? route('org.home', $org) : route('home') }}" class="navbar-brand fw-bold d-flex align-items-center gap-2">
                @if(isset($org) && $org?->logo_url)
                    <img src="{{ $org->logo_url }}" alt="{{ $org->name }} logo"
                         style="height:32px;width:auto;object-fit:contain;">
                @else
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                        <path d="M12 2L2 7L12 12L22 7L12 2Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M2 17L12 22L22 17" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M2 12L12 17L22 12" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                @endif
                {{ isset($org) && $org ? $org->name : 'Voluntrack' }}
            </a>
            <div class="d-flex align-items-center gap-2">
                @if(isset($org) && $org)
                    <nav class="d-flex align-items-center gap-1 me-1" aria-label="Organization">
                        <a href="{{ route('org.home', $org) }}" class="btn btn-sm btn-link text-decoration-none" @if(request()->routeIs('org.home')) aria-current="page" @endif>Home</a>
                        <a href="{{ route('org.hours.index', $org) }}" class="btn btn-sm btn-link text-decoration-none" @if(request()->routeIs('org.hours.index')) aria-current="page" @endif>Log hours</a>
                    </nav>
                @endif
                @auth
                    @include('layouts.account-menu')
                @else
                    @if(isset($org) && $org)
                        <a href="{{ route('org.account.login', $org) }}" class="btn btn-sm btn-outline-primary">Sign In</a>
                    @endif
                @endauth
                @stack('header-actions')
            </div>
        </div>
    </nav>

    @if(session('success'))
        <div class="container mb-3">
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        </div>
    @endif

    @if(session('error'))
        <div class="container mb-3">
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        </div>
    @endif

    <main id="main-content">
        @auth
            @unless(auth()->user()->hasVerifiedEmail())
                <div class="container">
                    <div class="verify-banner" role="status">
                        <p><strong>Confirm your email.</strong> Link sent to <span class="verify-banner-email">{{ auth()->user()->email }}</span>. Your hours are saved either way.</p>
                        <form method="POST" action="{{ route('verification.send') }}">@csrf<button type="submit" class="btn btn-sm btn-warning">Resend link</button></form>
                    </div>
                </div>
            @endunless
        @endauth
        <div class="container"><div class="alert alert-danger d-none" id="request-error" role="alert" tabindex="-1"></div></div>
        @yield('content')
    </main>

    <footer class="border-top mt-5 py-3 text-center text-muted">
        <div class="container">
            <small>@hasSection('footer-text')@yield('footer-text')@else&copy; {{ date('Y') }} {{ isset($org) && $org ? $org->name : 'Voluntrack' }}. Built for volunteers.@endif</small>
            <small class="d-block mt-1"><a class="text-muted text-decoration-underline" href="https://somethinguseful.io">by something useful</a></small>
        </div>
    </footer>

    <!-- Bootstrap 5.3 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" integrity="sha384-C6RzsynM9kWDrMNeT87bh95OGNyZPhcTNXj1NW7RuBCsyN/o0jlpcV8Qyq46cDfL" crossorigin="anonymous"></script>
    <!-- HTMX 2.0 -->
    <script src="https://unpkg.com/htmx.org@2.0.0" integrity="sha384-wS5l5IKJBvK6sPTKa2WZ1js3d947pvWXbPJ1OmWfEuxLgeHcEbjUUA5i9V5ZkpCw" crossorigin="anonymous"></script>
    @stack('scripts')
</body>
</html>

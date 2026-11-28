<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'KerjaBebas — Clean Freelance Marketplace')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    <header class="site-header">
        <div class="topbar-inner">
            <a href="{{ route('home') }}" class="brand-link">
                <span class="brand-mark">K</span>
                <span>KerjaBebas</span>
            </a>

            <nav class="topbar-nav" aria-label="Navigasi Utama">
                <a href="{{ route('jobs.index') }}" class="nav-link {{ request()->routeIs('home', 'jobs.index', 'jobs.show', 'jobs.edit') ? 'is-active' : '' }}">
                    Job Board
                </a>
                <a href="#messages" class="nav-link is-muted" title="Segera hadir di Phase 5" aria-disabled="true">
                    Messages
                </a>
                @auth
                    <a href="{{ route('contracts.index') }}" class="nav-link {{ request()->routeIs('contracts.*') ? 'is-active' : '' }}">
                        Contracts
                    </a>
                    @if (in_array(auth()->user()->role, ['client', 'admin'], true))
                        <a href="{{ route('jobs.create') }}" class="nav-link {{ request()->routeIs('jobs.create') ? 'is-active' : '' }}">
                            Post Job
                        </a>
                    @endif
                @else
                    <a href="{{ route('login') }}" class="nav-link">
                        Contracts
                    </a>
                @endauth
            </nav>

            <div class="topbar-user">
                @auth
                    @if (auth()->user()->role === 'freelancer')
                        <span class="quota-chip" title="Sisa kuota lamaran harian">
                            Kuota: <strong class="mono">{{ auth()->user()->daily_quota_remaining }}/5</strong>
                        </span>
                    @else
                        <span class="quota-chip">
                            Karma: <strong class="mono">{{ auth()->user()->karma_score }}</strong>
                        </span>
                    @endif

                    <a href="{{ route('profile.show', auth()->user()->username) }}" class="user-pill">
                        <span>u/{{ auth()->user()->username }}</span>
                    </a>

                    <form method="POST" action="{{ route('logout') }}" class="inline-form">
                        @csrf
                        <button type="submit" class="header-btn-outline">Logout</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="header-btn-outline">Login</a>
                    <a href="{{ route('register') }}" class="header-btn-primary">Daftar</a>
                @endauth
            </div>
        </div>

        @yield('subnav')
    </header>

    <main class="container">
        @auth
            @if (! auth()->user()->hasVerifiedEmail())
                <div class="notice notice-warn">
                    Email Anda (<span class="mono">{{ auth()->user()->email }}</span>) belum terverifikasi.
                    <form method="POST" action="{{ route('verification.send') }}" class="inline-form">
                        @csrf
                        <button type="submit" class="btn-outline-pill btn-sm" style="margin-left: 8px;">Kirim Ulang Email Verifikasi</button>
                    </form>
                </div>
            @endif
        @endauth

        @if (session('status'))
            <div class="notice notice-success">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="notice notice-error">
                <strong>Terjadi kesalahan:</strong>
                <ul style="margin: 6px 0 0 18px; padding: 0;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')

        <footer class="site-footer">
            <span>KerjaBebas &mdash; 100% Gratis, 0% Komisi, 0% Langganan.</span>
            <span class="mono">PHP {{ PHP_VERSION }}</span>
        </footer>
    </main>
</body>
</html>

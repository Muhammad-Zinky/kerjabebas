<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'KerjaBebas — Utilitarian Freelance Marketplace')</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <div class="topbar-nav">
                <a href="{{ route('home') }}" class="topbar-brand">KerjaBebas</a>
                <span class="muted mono">[0% komisi]</span>
                <span>|</span>
                <a href="{{ route('jobs.index') }}">lowongan</a>
                @auth
                    @if (in_array(auth()->user()->role, ['client', 'admin'], true))
                        <span>|</span>
                        <a href="{{ route('jobs.create') }}">[Pasang Lowongan]</a>
                    @endif
                @endauth
            </div>

            <div class="topbar-user">
                @auth
                    <a href="{{ route('profile.show', auth()->user()->username) }}">
                        u/{{ auth()->user()->username }}
                    </a>
                    <span class="muted mono">
                        (karma: {{ auth()->user()->karma_score }}@if(auth()->user()->role === 'freelancer'), kuota: {{ auth()->user()->daily_quota_remaining }}@endif)
                    </span>
                    <a href="{{ route('profile.edit') }}">[Edit Profil]</a>
                    <form method="POST" action="{{ route('logout') }}" class="inline-form">
                        @csrf
                        <button type="submit" class="btn-link">[Logout]</button>
                    </form>
                @else
                    <a href="{{ route('login') }}">[Login]</a>
                    <a href="{{ route('register') }}">[Daftar]</a>
                @endauth
            </div>
        </div>
    </header>

    <main class="container">
        @auth
            @if (! auth()->user()->hasVerifiedEmail())
                <div class="notice notice-warn">
                    Email Anda (<span class="mono">{{ auth()->user()->email }}</span>) belum terverifikasi.
                    <form method="POST" action="{{ route('verification.send') }}" class="inline-form">
                        @csrf
                        <button type="submit" class="btn-link">[Kirim Ulang Email Verifikasi]</button>
                    </form>
                </div>
            @endif
        @endauth

        @if (session('status'))
            <div class="notice">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="notice notice-error">
                <strong>Terjadi kesalahan:</strong>
                <ul style="margin: 4px 0 0 16px; padding: 0;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')

        <footer class="footer">
            KerjaBebas &mdash; 0% komisi, 0% langganan, 0% biaya lamar.
            <span class="mono">PHP {{ PHP_VERSION }}</span>
        </footer>
    </main>
</body>
</html>

@extends('layouts.app')

@section('title', 'Login — KerjaBebas')

@section('content')
    <div class="auth-card">
        <h1 class="page-title" style="margin-bottom: 6px;">Login</h1>
        <p class="page-subtitle" style="margin-bottom: 22px;">Masuk ke akun KerjaBebas Anda.</p>

        <form method="POST" action="{{ route('login') }}" class="form-stack">
            @csrf

            <div class="form-field">
                <label for="email" class="form-label">Email</label>
                <input type="email" id="email" name="email" class="form-control" value="{{ old('email') }}" required autofocus placeholder="nama@email.com">
            </div>

            <div class="form-field">
                <label for="password" class="form-label">Password</label>
                <input type="password" id="password" name="password" class="form-control" required placeholder="••••••••">
            </div>

            <label class="checkbox-item">
                <input type="checkbox" name="remember" value="1">
                <span>Ingat saya</span>
            </label>

            <div class="form-actions" style="justify-content: space-between; margin-top: 8px;">
                <button type="submit" class="btn-black-pill" style="flex: 1;">Login</button>
            </div>
        </form>

        <div class="auth-divider">atau</div>

        <a href="{{ route('auth.google.redirect') }}" class="btn-google-pill">
            <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
                <path fill="#EA4335" d="M12 10.2v3.9h5.4c-.2 1.3-1.5 3.8-5.4 3.8-3.3 0-6-2.7-6-6s2.7-6 6-6c1.9 0 3.1.8 3.8 1.5l2.6-2.5C16.7 3.4 14.5 2.5 12 2.5 6.8 2.5 2.5 6.8 2.5 12s4.3 9.5 9.5 9.5c5.5 0 9.1-3.9 9.1-9.3 0-.6-.1-1.1-.2-2H12z"/>
                <path fill="#34A853" d="M3.6 7.3l3.2 2.3C7.7 7.6 9.7 6 12 6c1.9 0 3.1.8 3.8 1.5l2.6-2.5C16.7 3.4 14.5 2.5 12 2.5 8.3 2.5 5.1 4.6 3.6 7.3z"/>
                <path fill="#FBBC05" d="M12 21.5c2.5 0 4.6-.8 6.1-2.2l-2.9-2.4c-.8.5-1.8.9-3.2.9-2.5 0-4.6-1.7-5.3-4l-3.2 2.5c1.5 3 4.7 5.2 8.5 5.2z"/>
                <path fill="#4285F4" d="M21.1 12.2c0-.6-.1-1.1-.2-2H12v3.9h5.4c-.3 1.2-1 2.2-2.2 2.8l2.9 2.4c1.7-1.6 3-3.9 3-7.1z"/>
            </svg>
            <span>Masuk dengan Google</span>
        </a>

        <div style="text-align: center; font-size: 13px; color: var(--text-secondary); margin-top: 16px;">
            Belum punya akun?
            <a href="{{ route('register') }}" style="font-weight: 600; color: var(--text-primary);">Daftar sekarang</a>
        </div>
    </div>
@endsection

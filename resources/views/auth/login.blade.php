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

            <div style="text-align: center; font-size: 13px; color: var(--text-secondary); margin-top: 6px;">
                Belum punya akun?
                <a href="{{ route('register') }}" style="font-weight: 600; color: var(--text-primary);">Daftar sekarang</a>
            </div>
        </form>
    </div>
@endsection

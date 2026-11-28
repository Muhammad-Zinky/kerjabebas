@extends('layouts.app')

@section('title', 'Daftar — KerjaBebas')

@section('content')
    <div class="auth-card">
        <h1 class="page-title" style="margin-bottom: 6px;">Daftar Akun Baru</h1>
        <p class="page-subtitle" style="margin-bottom: 22px;">Bergabung gratis tanpa biaya komisi atau langganan.</p>

        <form method="POST" action="{{ route('register') }}" class="form-stack">
            @csrf

            <div class="form-field">
                <label for="name" class="form-label">Nama Lengkap</label>
                <input type="text" id="name" name="name" class="form-control" value="{{ old('name') }}" required autofocus>
            </div>

            <div class="form-field">
                <label for="username" class="form-label">Username</label>
                <input type="text" id="username" name="username" class="form-control" value="{{ old('username') }}" required placeholder="mis: budi_dev">
                <span class="form-hint">Huruf kecil, angka, underscore/strip (tanpa spasi).</span>
            </div>

            <div class="form-field">
                <label for="email" class="form-label">Email</label>
                <input type="email" id="email" name="email" class="form-control" value="{{ old('email') }}" required>
            </div>

            <div class="form-field">
                <label for="role" class="form-label">Peran</label>
                <select id="role" name="role" class="form-control" required>
                    <option value="freelancer" @selected(old('role', 'freelancer') === 'freelancer')>Freelancer (melamar pekerjaan)</option>
                    <option value="client" @selected(old('role') === 'client')>Client (memasang lowongan)</option>
                </select>
            </div>

            <div class="form-field">
                <label for="password" class="form-label">Password</label>
                <input type="password" id="password" name="password" class="form-control" required>
            </div>

            <div class="form-field">
                <label for="password_confirmation" class="form-label">Ulangi Password</label>
                <input type="password" id="password_confirmation" name="password_confirmation" class="form-control" required>
            </div>

            <div class="form-actions" style="margin-top: 8px;">
                <button type="submit" class="btn-black-pill" style="width: 100%;">Daftar Gratis</button>
            </div>

            <div style="text-align: center; font-size: 13px; color: var(--text-secondary); margin-top: 6px;">
                Sudah punya akun?
                <a href="{{ route('login') }}" style="font-weight: 600; color: var(--text-primary);">Login</a>
            </div>
        </form>
    </div>
@endsection

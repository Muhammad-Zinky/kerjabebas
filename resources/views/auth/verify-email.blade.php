@extends('layouts.app')

@section('title', 'Verifikasi Email — KerjaBebas')

@section('content')
    <div class="auth-card">
        <h1 class="page-title" style="margin-bottom: 8px;">Verifikasi Email Diperlukan</h1>
        <p class="muted" style="margin: 0 0 20px 0;">
            Kami telah mengirimkan tautan verifikasi ke <strong class="mono" style="color: var(--text-primary);">{{ auth()->user()->email }}</strong>.
            Silakan periksa kotak masuk Anda dan klik tautan tersebut sebelum mengakses fitur penuh.
        </p>

        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <button type="submit" class="btn-black-pill" style="width: 100%;">Kirim Ulang Email Verifikasi</button>
        </form>
    </div>
@endsection

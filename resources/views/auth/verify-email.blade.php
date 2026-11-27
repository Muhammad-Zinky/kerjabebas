@extends('layouts.app')

@section('title', 'Verifikasi Email — KerjaBebas')

@section('content')
    <h1>Verifikasi Email Diperlukan</h1>

    <div class="notice">
        <p style="margin: 0 0 8px 0;">
            Kami telah mengirimkan tautan verifikasi ke <strong class="mono">{{ auth()->user()->email }}</strong>.
            Silakan periksa kotak masuk Anda dan klik tautan tersebut sebelum mengakses fitur penuh.
        </p>

        <form method="POST" action="{{ route('verification.send') }}" class="inline-form">
            @csrf
            <button type="submit">[Kirim Ulang Email Verifikasi]</button>
        </form>
    </div>
@endsection

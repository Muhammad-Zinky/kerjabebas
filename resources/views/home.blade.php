@extends('layouts.app')

@section('title', 'KerjaBebas — Utilitarian Retro Freelance Marketplace')

@section('content')
    <h1>KerjaBebas</h1>
    <p class="muted">Marketplace freelance 100% gratis (0% komisi, 0% langganan, 0% pay-to-apply).</p>

    <div class="notice">
        @auth
            Login sebagai <a href="{{ route('profile.show', auth()->user()->username) }}">u/{{ auth()->user()->username }}</a>
            (<span class="mono">{{ auth()->user()->role }}</span>).
        @else
            Silakan <a href="{{ route('login') }}">[Login]</a> atau <a href="{{ route('register') }}">[Daftar]</a> untuk mulai menggunakan KerjaBebas.
        @endauth
    </div>

    <h2>Pengguna Terdaftar (Contoh Seeder)</h2>
    <table class="retro-table">
        <thead>
            <tr>
                <th>Username</th>
                <th>Nama</th>
                <th>Role</th>
                <th>Karma</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($users as $user)
                <tr>
                    <td><a href="{{ route('profile.show', $user->username) }}">u/{{ $user->username }}</a></td>
                    <td>{{ $user->name }}</td>
                    <td class="mono">{{ $user->role }}</td>
                    <td class="mono">{{ $user->karma_score }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection

@extends('layouts.app')

@section('title', 'Daftar — KerjaBebas')

@section('content')
    <h1>Daftar Akun Baru</h1>

    <form method="POST" action="{{ route('register') }}">
        @csrf
        <table class="form-table">
            <tr>
                <td><label for="name">Nama Lengkap</label></td>
                <td><input type="text" id="name" name="name" value="{{ old('name') }}" required autofocus size="34"></td>
            </tr>
            <tr>
                <td><label for="username">Username</label></td>
                <td>
                    <input type="text" id="username" name="username" value="{{ old('username') }}" required size="34">
                    <div class="muted">Huruf kecil, angka, underscore/strip (tanpa spasi).</div>
                </td>
            </tr>
            <tr>
                <td><label for="email">Email</label></td>
                <td><input type="email" id="email" name="email" value="{{ old('email') }}" required size="34"></td>
            </tr>
            <tr>
                <td><label for="role">Peran</label></td>
                <td>
                    <select id="role" name="role" required>
                        <option value="freelancer" @selected(old('role', 'freelancer') === 'freelancer')>Freelancer (melamar pekerjaan)</option>
                        <option value="client" @selected(old('role') === 'client')>Client (memasang lowongan)</option>
                    </select>
                </td>
            </tr>
            <tr>
                <td><label for="password">Password</label></td>
                <td><input type="password" id="password" name="password" required size="34"></td>
            </tr>
            <tr>
                <td><label for="password_confirmation">Ulangi Password</label></td>
                <td><input type="password" id="password_confirmation" name="password_confirmation" required size="34"></td>
            </tr>
            <tr>
                <td></td>
                <td>
                    <button type="submit">[Daftar]</button>
                    <a href="{{ route('login') }}">Sudah punya akun? [Login]</a>
                </td>
            </tr>
        </table>
    </form>
@endsection

@extends('layouts.app')

@section('title', 'Login — KerjaBebas')

@section('content')
    <h1>Login</h1>

    <form method="POST" action="{{ route('login') }}">
        @csrf
        <table class="form-table">
            <tr>
                <td><label for="email">Email</label></td>
                <td><input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus size="34"></td>
            </tr>
            <tr>
                <td><label for="password">Password</label></td>
                <td><input type="password" id="password" name="password" required size="34"></td>
            </tr>
            <tr>
                <td></td>
                <td>
                    <label>
                        <input type="checkbox" name="remember" value="1"> Ingat saya
                    </label>
                </td>
            </tr>
            <tr>
                <td></td>
                <td>
                    <button type="submit">[Login]</button>
                    <a href="{{ route('register') }}">Belum punya akun? [Daftar]</a>
                </td>
            </tr>
        </table>
    </form>
@endsection

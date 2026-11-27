@extends('layouts.app')

@section('title', 'Edit Profil — KerjaBebas')

@section('content')
    <h1>Edit Profil: u/{{ $user->username }}</h1>

    <form method="POST" action="{{ route('profile.update') }}">
        @csrf
        @method('PUT')
        <table class="form-table">
            <tr>
                <td><label for="name">Nama</label></td>
                <td><input type="text" id="name" name="name" value="{{ old('name', $user->name) }}" required size="40"></td>
            </tr>
            <tr>
                <td><label for="bio">Bio</label></td>
                <td><textarea id="bio" name="bio" rows="5">{{ old('bio', $user->bio) }}</textarea></td>
            </tr>
            <tr>
                <td><label for="github">GitHub URL</label></td>
                <td><input type="url" id="github" name="portfolio_links[github]" value="{{ old('portfolio_links.github', $user->portfolio_links['github'] ?? '') }}" size="46" placeholder="https://github.com/username"></td>
            </tr>
            <tr>
                <td><label for="linkedin">LinkedIn URL</label></td>
                <td><input type="url" id="linkedin" name="portfolio_links[linkedin]" value="{{ old('portfolio_links.linkedin', $user->portfolio_links['linkedin'] ?? '') }}" size="46" placeholder="https://linkedin.com/in/username"></td>
            </tr>
            <tr>
                <td><label for="website">Website URL</label></td>
                <td><input type="url" id="website" name="portfolio_links[website]" value="{{ old('portfolio_links.website', $user->portfolio_links['website'] ?? '') }}" size="46" placeholder="https://example.com"></td>
            </tr>
            <tr>
                <td></td>
                <td>
                    <button type="submit">[Simpan]</button>
                    <a href="{{ route('profile.show', $user->username) }}">[Batal]</a>
                </td>
            </tr>
        </table>
    </form>
@endsection

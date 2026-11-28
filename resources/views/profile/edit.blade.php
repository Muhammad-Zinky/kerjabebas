@extends('layouts.app')

@section('title', 'Edit Profil — KerjaBebas')

@section('content')
    <div class="container-narrow">
        <div class="page-header">
            <div>
                <h1 class="page-title">Edit Profil</h1>
                <p class="page-subtitle mono">u/{{ $user->username }}</p>
            </div>
        </div>

        <div class="surface-card">
            <form method="POST" action="{{ route('profile.update') }}" class="form-stack">
                @csrf
                @method('PUT')

                <div class="form-field">
                    <label for="name" class="form-label">Nama Lengkap</label>
                    <input type="text" id="name" name="name" class="form-control" value="{{ old('name', $user->name) }}" required>
                </div>

                <div class="form-field">
                    <label for="bio" class="form-label">Bio</label>
                    <textarea id="bio" name="bio" rows="5" class="form-control" placeholder="Ceritakan keahlian dan pengalaman Anda...">{{ old('bio', $user->bio) }}</textarea>
                </div>

                <div class="form-field">
                    <label for="github" class="form-label">GitHub URL</label>
                    <input type="url" id="github" name="portfolio_links[github]" class="form-control" value="{{ old('portfolio_links.github', $user->portfolio_links['github'] ?? '') }}" placeholder="https://github.com/username">
                </div>

                <div class="form-field">
                    <label for="linkedin" class="form-label">LinkedIn URL</label>
                    <input type="url" id="linkedin" name="portfolio_links[linkedin]" class="form-control" value="{{ old('portfolio_links.linkedin', $user->portfolio_links['linkedin'] ?? '') }}" placeholder="https://linkedin.com/in/username">
                </div>

                <div class="form-field">
                    <label for="website" class="form-label">Website URL</label>
                    <input type="url" id="website" name="portfolio_links[website]" class="form-control" value="{{ old('portfolio_links.website', $user->portfolio_links['website'] ?? '') }}" placeholder="https://example.com">
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-black-pill">Simpan Perubahan</button>
                    <a href="{{ route('profile.show', $user->username) }}" class="btn-outline-pill">Batal</a>
                </div>
            </form>
        </div>
    </div>
@endsection

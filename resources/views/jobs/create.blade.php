@extends('layouts.app')

@section('title', 'Pasang Lowongan — KerjaBebas')

@section('content')
    <div class="container-narrow">
        <div class="page-header">
            <div>
                <h1 class="page-title">Pasang Lowongan Baru</h1>
                <p class="page-subtitle">Publikasikan proyek Anda secara gratis tanpa biaya komisi.</p>
            </div>
        </div>

        <div class="surface-card">
            <form method="POST" action="{{ route('jobs.store') }}" class="form-stack">
                @csrf

                <div class="form-field">
                    <label for="title" class="form-label">Judul Proyek</label>
                    <input type="text" id="title" name="title" class="form-control" value="{{ old('title') }}" required placeholder="Contoh: Bangun Landing Page SaaS dengan Laravel">
                </div>

                <div class="form-grid-2">
                    <div class="form-field">
                        <label for="budget_type" class="form-label">Tipe Budget</label>
                        <select id="budget_type" name="budget_type" class="form-control" required>
                            <option value="fixed" @selected(old('budget_type', 'fixed') === 'fixed')>Fixed Price</option>
                            <option value="hourly" @selected(old('budget_type') === 'hourly')>Hourly Rate</option>
                        </select>
                    </div>
                    <div></div>
                </div>

                <div class="form-grid-2">
                    <div class="form-field">
                        <label for="budget_min" class="form-label">Budget Minimum (Rp)</label>
                        <input type="number" id="budget_min" name="budget_min" class="form-control" value="{{ old('budget_min', 1000000) }}" min="0" required>
                    </div>
                    <div class="form-field">
                        <label for="budget_max" class="form-label">Budget Maksimum (Rp)</label>
                        <input type="number" id="budget_max" name="budget_max" class="form-control" value="{{ old('budget_max', 3000000) }}" min="0" required>
                    </div>
                </div>

                @if ($tags->isNotEmpty())
                    <div class="form-field">
                        <span class="form-label">Skill Tag yang Tersedia</span>
                        <div class="tag-checkbox-grid">
                            @foreach ($tags as $tag)
                                <label class="tag-checkbox-pill">
                                    <input type="checkbox" name="tag_ids[]" value="{{ $tag->id }}" @checked(in_array($tag->id, old('tag_ids', [])))>
                                    <span>{{ $tag->name }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="form-field">
                    <label for="tags_input" class="form-label">Tag Tambahan</label>
                    <input type="text" id="tags_input" name="tags_input" class="form-control" value="{{ old('tags_input') }}" placeholder="Pisahkan dengan koma, mis: Go, Docker, Figma">
                </div>

                <div class="form-field">
                    <label for="description" class="form-label">Deskripsi Pekerjaan (Markdown)</label>
                    <textarea id="description" name="description" rows="10" class="form-control" required>{{ old('description') }}</textarea>
                    <span class="form-hint">Mendukung Markdown standar. HTML mentah akan disanitasi otomatis.</span>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-black-pill">Publikasikan Lowongan</button>
                    <a href="{{ route('jobs.index') }}" class="btn-outline-pill">Batal</a>
                </div>
            </form>
        </div>
    </div>
@endsection

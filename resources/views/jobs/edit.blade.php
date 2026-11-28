@extends('layouts.app')

@section('title', 'Edit Lowongan — KerjaBebas')

@section('content')
    <div class="container-narrow">
        <div class="page-header">
            <div>
                <h1 class="page-title">Edit Lowongan</h1>
                <p class="page-subtitle">{{ $job->title }}</p>
            </div>
        </div>

        <div class="surface-card">
            <form method="POST" action="{{ route('jobs.update', $job) }}" class="form-stack">
                @csrf
                @method('PUT')

                <div class="form-field">
                    <label for="title" class="form-label">Judul Proyek</label>
                    <input type="text" id="title" name="title" class="form-control" value="{{ old('title', $job->title) }}" required>
                </div>

                <div class="form-grid-2">
                    <div class="form-field">
                        <label for="status" class="form-label">Status Lowongan</label>
                        <select id="status" name="status" class="form-control">
                            <option value="open" @selected(old('status', $job->status) === 'open')>Open</option>
                            <option value="in_progress" @selected(old('status', $job->status) === 'in_progress')>In Progress</option>
                            <option value="closed" @selected(old('status', $job->status) === 'closed')>Closed</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="budget_type" class="form-label">Tipe Budget</label>
                        <select id="budget_type" name="budget_type" class="form-control" required>
                            <option value="fixed" @selected(old('budget_type', $job->budget_type) === 'fixed')>Fixed Price</option>
                            <option value="hourly" @selected(old('budget_type', $job->budget_type) === 'hourly')>Hourly Rate</option>
                        </select>
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-field">
                        <label for="budget_min" class="form-label">Budget Minimum (Rp)</label>
                        <input type="number" id="budget_min" name="budget_min" class="form-control" value="{{ old('budget_min', $job->budget_min) }}" min="0" required>
                    </div>
                    <div class="form-field">
                        <label for="budget_max" class="form-label">Budget Maksimum (Rp)</label>
                        <input type="number" id="budget_max" name="budget_max" class="form-control" value="{{ old('budget_max', $job->budget_max) }}" min="0" required>
                    </div>
                </div>

                @if ($tags->isNotEmpty())
                    <div class="form-field">
                        <span class="form-label">Skill Tag</span>
                        @php
                            $selectedTags = old('tag_ids', $job->tags->pluck('id')->all());
                        @endphp
                        <div class="tag-checkbox-grid">
                            @foreach ($tags as $tag)
                                <label class="tag-checkbox-pill">
                                    <input type="checkbox" name="tag_ids[]" value="{{ $tag->id }}" @checked(in_array($tag->id, $selectedTags))>
                                    <span>{{ $tag->name }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="form-field">
                    <label for="tags_input" class="form-label">Tag Tambahan</label>
                    <input type="text" id="tags_input" name="tags_input" class="form-control" value="{{ old('tags_input') }}" placeholder="Pisahkan dengan koma">
                </div>

                <div class="form-field">
                    <label for="description" class="form-label">Deskripsi Pekerjaan (Markdown)</label>
                    <textarea id="description" name="description" rows="10" class="form-control" required>{{ old('description', $job->description) }}</textarea>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-black-pill">Simpan Perubahan</button>
                    <a href="{{ route('jobs.show', $job) }}" class="btn-outline-pill">Batal</a>
                </div>
            </form>
        </div>
    </div>
@endsection

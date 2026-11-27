@extends('layouts.app')

@section('title', 'Edit Lowongan — KerjaBebas')

@section('content')
    <h1>Edit Lowongan: {{ $job->title }}</h1>

    <form method="POST" action="{{ route('jobs.update', $job) }}">
        @csrf
        @method('PUT')
        <table class="form-table">
            <tr>
                <td><label for="title">Judul</label></td>
                <td><input type="text" id="title" name="title" value="{{ old('title', $job->title) }}" required size="54"></td>
            </tr>
            <tr>
                <td><label for="status">Status</label></td>
                <td>
                    <select id="status" name="status">
                        <option value="open" @selected(old('status', $job->status) === 'open')>open</option>
                        <option value="in_progress" @selected(old('status', $job->status) === 'in_progress')>in_progress</option>
                        <option value="closed" @selected(old('status', $job->status) === 'closed')>closed</option>
                    </select>
                </td>
            </tr>
            <tr>
                <td><label for="budget_type">Tipe Budget</label></td>
                <td>
                    <select id="budget_type" name="budget_type" required>
                        <option value="fixed" @selected(old('budget_type', $job->budget_type) === 'fixed')>Fixed</option>
                        <option value="hourly" @selected(old('budget_type', $job->budget_type) === 'hourly')>Hourly</option>
                    </select>
                </td>
            </tr>
            <tr>
                <td><label for="budget_min">Budget Min (Rp)</label></td>
                <td><input type="number" id="budget_min" name="budget_min" value="{{ old('budget_min', $job->budget_min) }}" min="0" required></td>
            </tr>
            <tr>
                <td><label for="budget_max">Budget Max (Rp)</label></td>
                <td><input type="number" id="budget_max" name="budget_max" value="{{ old('budget_max', $job->budget_max) }}" min="0" required></td>
            </tr>
            <tr>
                <td>Tag</td>
                <td>
                    @php
                        $selectedTags = old('tag_ids', $job->tags->pluck('id')->all());
                    @endphp
                    @foreach ($tags as $tag)
                        <label style="margin-right: 10px;">
                            <input type="checkbox" name="tag_ids[]" value="{{ $tag->id }}" @checked(in_array($tag->id, $selectedTags))>
                            {{ $tag->name }}
                        </label>
                    @endforeach
                </td>
            </tr>
            <tr>
                <td><label for="tags_input">Tag Tambahan</label></td>
                <td>
                    <input type="text" id="tags_input" name="tags_input" value="{{ old('tags_input') }}" size="40" placeholder="Pisahkan dengan koma">
                </td>
            </tr>
            <tr>
                <td><label for="description">Deskripsi (Markdown)</label></td>
                <td>
                    <textarea id="description" name="description" rows="10" required>{{ old('description', $job->description) }}</textarea>
                </td>
            </tr>
            <tr>
                <td></td>
                <td>
                    <button type="submit">[Simpan Perubahan]</button>
                    <a href="{{ route('jobs.show', $job) }}">[Batal]</a>
                </td>
            </tr>
        </table>
    </form>
@endsection

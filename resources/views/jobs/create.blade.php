@extends('layouts.app')

@section('title', 'Pasang Lowongan — KerjaBebas')

@section('content')
    <h1>Pasang Lowongan Baru</h1>

    <form method="POST" action="{{ route('jobs.store') }}">
        @csrf
        <table class="form-table">
            <tr>
                <td><label for="title">Judul</label></td>
                <td><input type="text" id="title" name="title" value="{{ old('title') }}" required size="54"></td>
            </tr>
            <tr>
                <td><label for="budget_type">Tipe Budget</label></td>
                <td>
                    <select id="budget_type" name="budget_type" required>
                        <option value="fixed" @selected(old('budget_type', 'fixed') === 'fixed')>Fixed</option>
                        <option value="hourly" @selected(old('budget_type') === 'hourly')>Hourly</option>
                    </select>
                </td>
            </tr>
            <tr>
                <td><label for="budget_min">Budget Min (Rp)</label></td>
                <td><input type="number" id="budget_min" name="budget_min" value="{{ old('budget_min', 1000000) }}" min="0" required></td>
            </tr>
            <tr>
                <td><label for="budget_max">Budget Max (Rp)</label></td>
                <td><input type="number" id="budget_max" name="budget_max" value="{{ old('budget_max', 3000000) }}" min="0" required></td>
            </tr>
            <tr>
                <td>Tag yang Ada</td>
                <td>
                    @foreach ($tags as $tag)
                        <label style="margin-right: 10px;">
                            <input type="checkbox" name="tag_ids[]" value="{{ $tag->id }}" @checked(in_array($tag->id, old('tag_ids', [])))>
                            {{ $tag->name }}
                        </label>
                    @endforeach
                </td>
            </tr>
            <tr>
                <td><label for="tags_input">Tag Tambahan</label></td>
                <td>
                    <input type="text" id="tags_input" name="tags_input" value="{{ old('tags_input') }}" size="40" placeholder="Pisahkan dengan koma, mis: Go, Docker">
                </td>
            </tr>
            <tr>
                <td><label for="description">Deskripsi (Markdown)</label></td>
                <td>
                    <textarea id="description" name="description" rows="10" required>{{ old('description') }}</textarea>
                    <div class="muted">Mendukung Markdown standar. HTML mentah akan disanitasi otomatis.</div>
                </td>
            </tr>
            <tr>
                <td></td>
                <td>
                    <button type="submit">[Publikasikan]</button>
                    <a href="{{ route('jobs.index') }}">[Batal]</a>
                </td>
            </tr>
        </table>
    </form>
@endsection

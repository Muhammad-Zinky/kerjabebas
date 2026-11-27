@extends('layouts.app')

@section('title', 'Lowongan Kerja — KerjaBebas')

@section('content')
    <h1>
        Lowongan Terbuka
        @auth
            @if (in_array(auth()->user()->role, ['client', 'admin'], true))
                <a href="{{ route('jobs.create') }}" style="font-size: 13px; font-weight: normal;">[+ Pasang Lowongan]</a>
            @endif
        @endauth
    </h1>

    <form method="GET" action="{{ route('jobs.index') }}" class="notice">
        <table class="form-table" style="margin: 0;">
            <tr>
                <td>
                    <label for="q">Cari:</label>
                    <input type="text" id="q" name="q" value="{{ $filters->search }}" placeholder="judul atau deskripsi..." size="24">
                </td>
                <td>
                    <label for="tag">Tag:</label>
                    <select id="tag" name="tag">
                        <option value="">-- semua --</option>
                        @foreach ($tags as $tag)
                            <option value="{{ $tag->slug }}" @selected($filters->tag === $tag->slug)>{{ $tag->name }}</option>
                        @endforeach
                    </select>
                </td>
                <td>
                    <label for="budget_type">Tipe:</label>
                    <select id="budget_type" name="budget_type">
                        <option value="">-- semua --</option>
                        <option value="fixed" @selected($filters->budgetType === 'fixed')>Fixed</option>
                        <option value="hourly" @selected($filters->budgetType === 'hourly')>Hourly</option>
                    </select>
                </td>
                <td>
                    <label for="budget_min">Min Rp:</label>
                    <input type="number" id="budget_min" name="budget_min" value="{{ $filters->budgetMin }}" min="0" style="width: 95px;">
                </td>
                <td>
                    <label for="budget_max">Max Rp:</label>
                    <input type="number" id="budget_max" name="budget_max" value="{{ $filters->budgetMax }}" min="0" style="width: 95px;">
                </td>
                <td>
                    <button type="submit">[Filter]</button>
                    <a href="{{ route('jobs.index') }}">[Reset]</a>
                </td>
            </tr>
        </table>
    </form>

    @if ($jobs->isEmpty())
        <p class="muted">Tidak ada lowongan yang cocok dengan filter saat ini.</p>
    @else
        <table class="retro-table">
            <thead>
                <tr>
                    <th style="width: 40px;">#</th>
                    <th>Judul &amp; Tag</th>
                    <th style="width: 65px;">Tipe</th>
                    <th style="width: 185px;">Budget (Rp)</th>
                    <th style="width: 70px;">Proposal</th>
                    <th style="width: 120px;">Client</th>
                    <th style="width: 95px;">Diposting</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($jobs as $job)
                    <tr>
                        <td class="mono muted">{{ $job->id }}</td>
                        <td>
                            <a href="{{ route('jobs.show', $job) }}"><strong>{{ $job->title }}</strong></a>
                            @if ($job->tags->isNotEmpty())
                                <div class="mono" style="font-size: 11px; margin-top: 2px;">
                                    @foreach ($job->tags as $tag)
                                        <a href="{{ route('jobs.index', array_merge(request()->query(), ['tag' => $tag->slug])) }}">[{{ $tag->name }}]</a>
                                    @endforeach
                                </div>
                            @endif
                        </td>
                        <td class="mono">{{ $job->budget_type }}</td>
                        <td class="mono">
                            {{ number_format($job->budget_min, 0, ',', '.') }} - {{ number_format($job->budget_max, 0, ',', '.') }}
                        </td>
                        <td class="mono">{{ $job->proposals_count }}</td>
                        <td>
                            <a href="{{ route('profile.show', $job->client->username) }}">u/{{ $job->client->username }}</a>
                            <span class="mono muted">({{ $job->client->karma_score }})</span>
                        </td>
                        <td class="mono muted">{{ $job->created_at?->format('Y-m-d') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if ($jobs->hasPages())
            <div class="notice mono">
                Halaman {{ $jobs->currentPage() }} dari {{ $jobs->lastPage() }}
                @if ($jobs->previousPageUrl())
                    | <a href="{{ $jobs->previousPageUrl() }}">[&lt; Sebelumnya]</a>
                @endif
                @if ($jobs->nextPageUrl())
                    | <a href="{{ $jobs->nextPageUrl() }}">[Berikutnya &gt;]</a>
                @endif
            </div>
        @endif
    @endif
@endsection

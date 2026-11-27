@extends('layouts.app')

@section('title', $job->title . ' — KerjaBebas')

@section('content')
    <h1>
        {{ $job->title }}
        @if ($isOwner)
            <span style="font-size: 13px; font-weight: normal;">
                <a href="{{ route('jobs.edit', $job) }}">[Edit]</a>
                <form method="POST" action="{{ route('jobs.destroy', $job) }}" class="inline-form" onsubmit="return confirm('Hapus lowongan ini?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn-link">[Hapus]</button>
                </form>
            </span>
        @endif
    </h1>

    <table class="retro-table" style="max-width: 720px;">
        <tr>
            <th style="width: 140px;">Client</th>
            <td>
                <a href="{{ route('profile.show', $job->client->username) }}">u/{{ $job->client->username }}</a>
                <span class="mono muted">(karma: {{ $job->client->karma_score }})</span>
            </td>
            <th style="width: 110px;">Status</th>
            <td class="mono">{{ $job->status }}</td>
        </tr>
        <tr>
            <th>Budget</th>
            <td class="mono">
                {{ $job->budget_type }}: Rp {{ number_format($job->budget_min, 0, ',', '.') }} - {{ number_format($job->budget_max, 0, ',', '.') }}
            </td>
            <th>Proposal</th>
            <td class="mono">{{ $job->proposals_count }}</td>
        </tr>
        <tr>
            <th>Skill Tags</th>
            <td colspan="3" class="mono">
                @forelse ($job->tags as $tag)
                    <a href="{{ route('jobs.index', ['tag' => $tag->slug]) }}">[{{ $tag->name }}]</a>
                @empty
                    <span class="muted">-</span>
                @endforelse
            </td>
        </tr>
    </table>

    <h2>Deskripsi Pekerjaan</h2>
    <div class="notice">
        {!! $descriptionHtml !!}
    </div>

    @auth
        @if (auth()->user()->role === 'freelancer' && $job->client_id !== auth()->id())
            <h2>Ajukan Proposal</h2>
            @if ($myProposal)
                <div class="notice">
                    Anda sudah mengirim proposal pada <span class="mono">{{ $myProposal->created_at?->format('Y-m-d H:i') }}</span>.
                    Penawaran: <strong class="mono">Rp {{ number_format($myProposal->bid_amount, 0, ',', '.') }}</strong>
                    (<span class="mono">{{ $myProposal->estimated_days }} hari</span>) &mdash;
                    Status: <strong class="mono">[{{ $myProposal->status }}]</strong>
                </div>
            @elseif ($job->status !== 'open')
                <p class="muted">Lowongan ini tidak lagi menerima proposal (<span class="mono">{{ $job->status }}</span>).</p>
            @elseif (! auth()->user()->hasVerifiedEmail())
                <p class="notice notice-warn">Verifikasi email Anda terlebih dahulu untuk mengirim proposal.</p>
            @else
                <div class="notice">
                    Sisa kuota lamaran harian Anda: <strong class="mono">{{ auth()->user()->daily_quota_remaining }} / 5</strong>
                </div>
                <form method="POST" action="{{ route('proposals.store', $job) }}">
                    @csrf
                    <table class="form-table">
                        <tr>
                            <td><label for="bid_amount">Penawaran (Rp)</label></td>
                            <td><input type="number" id="bid_amount" name="bid_amount" value="{{ old('bid_amount', $job->budget_min) }}" min="1000" required></td>
                        </tr>
                        <tr>
                            <td><label for="estimated_days">Estimasi (Hari)</label></td>
                            <td><input type="number" id="estimated_days" name="estimated_days" value="{{ old('estimated_days', 7) }}" min="1" max="365" required></td>
                        </tr>
                        <tr>
                            <td><label for="cover_letter">Cover Letter</label></td>
                            <td><textarea id="cover_letter" name="cover_letter" rows="5" required placeholder="Jelaskan pengalaman relevan dan rencana kerja Anda (min. 20 karakter)...">{{ old('cover_letter') }}</textarea></td>
                        </tr>
                        <tr>
                            <td></td>
                            <td><button type="submit" @disabled(auth()->user()->daily_quota_remaining <= 0)>[Kirim Proposal]</button></td>
                        </tr>
                    </table>
                </form>
            @endif
        @endif
    @else
        <p class="notice">
            <a href="{{ route('login') }}">[Login]</a> atau <a href="{{ route('register') }}">[Daftar]</a> sebagai freelancer untuk melamar lowongan ini.
        </p>
    @endauth

    @if ($isOwner)
        <h2>Perbandingan Proposal ({{ $proposals->count() }})</h2>
        @if ($proposals->isEmpty())
            <p class="muted">Belum ada proposal yang masuk.</p>
        @else
            <table class="retro-table">
                <thead>
                    <tr>
                        <th>Freelancer</th>
                        <th style="width: 130px;">Penawaran (Rp)</th>
                        <th style="width: 85px;">Estimasi</th>
                        <th>Cover Letter</th>
                        <th style="width: 95px;">Status</th>
                        <th style="width: 150px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($proposals as $proposal)
                        <tr>
                            <td>
                                <a href="{{ route('profile.show', $proposal->freelancer->username) }}">u/{{ $proposal->freelancer->username }}</a>
                                <div class="mono muted">karma: {{ $proposal->freelancer->karma_score }}</div>
                            </td>
                            <td class="mono">{{ number_format($proposal->bid_amount, 0, ',', '.') }}</td>
                            <td class="mono">{{ $proposal->estimated_days }} hari</td>
                            <td>{!! nl2br(e($proposal->cover_letter)) !!}</td>
                            <td class="mono">[{{ $proposal->status }}]</td>
                            <td>
                                @if ($proposal->status !== 'accepted')
                                    <form method="POST" action="{{ route('proposals.status', $proposal) }}" class="inline-form">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="status" value="shortlisted">
                                        <button type="submit" class="btn-link">[Shortlist]</button>
                                    </form>
                                    <form method="POST" action="{{ route('proposals.status', $proposal) }}" class="inline-form">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="status" value="rejected">
                                        <button type="submit" class="btn-link">[Tolak]</button>
                                    </form>
                                @else
                                    <span class="mono muted">diterima</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif
@endsection

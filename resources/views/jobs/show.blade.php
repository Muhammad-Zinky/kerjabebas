@extends('layouts.app')

@section('title', $job->title . ' — KerjaBebas')

@section('content')
    <div class="container-narrow">
        <div style="margin-bottom: 16px;">
            <a href="{{ route('jobs.index') }}" class="muted" style="font-size: 13px;">&larr; Kembali ke Job Board</a>
        </div>

        <div class="page-header">
            <div>
                <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 8px;">
                    <span class="status-pill status-{{ $job->status }}">{{ $job->status }}</span>
                    <span class="muted" style="font-size: 13px;">Diposting {{ $job->created_at?->format('d M Y') }}</span>
                </div>
                <h1 class="page-title">{{ $job->title }}</h1>
            </div>

            @if ($isOwner)
                <div style="display: flex; align-items: center; gap: 8px;">
                    <a href="{{ route('jobs.edit', $job) }}" class="btn-outline-pill">Edit Lowongan</a>
                    <form method="POST" action="{{ route('jobs.destroy', $job) }}" class="inline-form" onsubmit="return confirm('Hapus lowongan ini?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn-danger-pill">Hapus</button>
                    </form>
                </div>
            @endif
        </div>

        <div class="surface-card">
            <div class="meta-grid">
                <div class="meta-box">
                    <div class="meta-box-label">Client</div>
                    <div class="meta-box-value">
                        <a href="{{ route('profile.show', $job->client->username) }}">u/{{ $job->client->username }}</a>
                        <span class="mono muted" style="font-size: 12px;">({{ $job->client->karma_score }})</span>
                    </div>
                </div>
                <div class="meta-box">
                    <div class="meta-box-label">Tipe Budget</div>
                    <div class="meta-box-value" style="text-transform: capitalize;">{{ $job->budget_type }}</div>
                </div>
                <div class="meta-box">
                    <div class="meta-box-label">Rentang Budget</div>
                    <div class="meta-box-value">
                        Rp {{ number_format($job->budget_min, 0, ',', '.') }} - {{ number_format($job->budget_max, 0, ',', '.') }}
                    </div>
                </div>
                <div class="meta-box">
                    <div class="meta-box-label">Total Pelamar</div>
                    <div class="meta-box-value">{{ $job->proposals_count }} proposal</div>
                </div>
            </div>

            @if ($job->tags->isNotEmpty())
                <div style="display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 20px;">
                    @foreach ($job->tags as $tag)
                        <a href="{{ route('jobs.index', ['tag' => $tag->slug]) }}" class="skill-pill" style="background-color: var(--bg-page); border-color: var(--border-light);">
                            {{ $tag->name }}
                        </a>
                    @endforeach
                </div>
            @endif

            <h2 class="section-heading">Deskripsi Pekerjaan</h2>
            <div class="prose">
                {!! $descriptionHtml !!}
            </div>
        </div>

        @if ($job->contract && auth()->check() && (auth()->id() === $job->contract->client_id || auth()->id() === $job->contract->freelancer_id || auth()->user()->role === 'admin'))
            <div class="surface-card" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; background-color: #F0FDF4; border-color: #BBF7D0;">
                <div>
                    <strong style="display: block; margin-bottom: 2px;">Kontrak Kerja Aktif Tersedia</strong>
                    <span class="muted" style="font-size: 13px;">Kelola milestone, deliverable, pembayaran P2P, dan invoice di Workspace.</span>
                </div>
                <a href="{{ route('contracts.show', $job->contract) }}" class="btn-black-pill">Buka Contract Workspace &rarr;</a>
            </div>
        @endif

        @auth
            @if (auth()->user()->role === 'freelancer' && $job->client_id !== auth()->id())
                <div class="surface-card">
                    <h2 class="section-heading">Ajukan Proposal</h2>
                    @if ($myProposal)
                        <div class="notice notice-success" style="margin-bottom: 0;">
                            Anda sudah mengirim proposal pada <span class="mono">{{ $myProposal->created_at?->format('Y-m-d H:i') }}</span>.
                            Penawaran: <strong>Rp {{ number_format($myProposal->bid_amount, 0, ',', '.') }}</strong>
                            ({{ $myProposal->estimated_days }} hari) &mdash;
                            Status: <span class="status-pill status-{{ $myProposal->status }}">{{ $myProposal->status }}</span>
                        </div>
                    @elseif ($job->status !== 'open')
                        <p class="muted" style="margin: 0;">Lowongan ini tidak lagi menerima proposal (<span class="mono">{{ $job->status }}</span>).</p>
                    @elseif (! auth()->user()->hasVerifiedEmail())
                        <div class="notice notice-warn" style="margin-bottom: 0;">
                            Verifikasi email Anda terlebih dahulu untuk mengirim proposal.
                        </div>
                    @else
                        <div class="notice" style="background-color: var(--bg-page);">
                            Sisa kuota lamaran harian Anda: <strong class="mono">{{ auth()->user()->daily_quota_remaining }} / 5</strong>
                        </div>
                        <form method="POST" action="{{ route('proposals.store', $job) }}" class="form-stack">
                            @csrf
                            <div class="form-grid-2">
                                <div class="form-field">
                                    <label for="bid_amount" class="form-label">Penawaran (Rp)</label>
                                    <input type="number" id="bid_amount" name="bid_amount" class="form-control" value="{{ old('bid_amount', $job->budget_min) }}" min="1000" required>
                                </div>
                                <div class="form-field">
                                    <label for="estimated_days" class="form-label">Estimasi Pengerjaan (Hari)</label>
                                    <input type="number" id="estimated_days" name="estimated_days" class="form-control" value="{{ old('estimated_days', 7) }}" min="1" max="365" required>
                                </div>
                            </div>
                            <div class="form-field">
                                <label for="cover_letter" class="form-label">Cover Letter</label>
                                <textarea id="cover_letter" name="cover_letter" rows="5" class="form-control" required placeholder="Jelaskan pengalaman relevan dan rencana kerja Anda (min. 20 karakter)...">{{ old('cover_letter') }}</textarea>
                            </div>
                            <div class="form-actions">
                                <button type="submit" class="btn-black-pill" @disabled(auth()->user()->daily_quota_remaining <= 0)>
                                    Kirim Proposal
                                </button>
                            </div>
                        </form>
                    @endif
                </div>
            @endif
        @else
            <div class="surface-card" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                <span>Tertarik mengerjakan proyek ini? Masuk atau daftar sebagai freelancer.</span>
                <div style="display: flex; gap: 8px;">
                    <a href="{{ route('login') }}" class="btn-outline-pill">Login</a>
                    <a href="{{ route('register') }}" class="btn-black-pill">Daftar Gratis</a>
                </div>
            </div>
        @endauth

        @if ($isOwner)
            <div class="surface-card">
                <h2 class="section-heading">Perbandingan Proposal ({{ $proposals->count() }})</h2>
                @if ($proposals->isEmpty())
                    <p class="muted" style="margin: 0;">Belum ada proposal yang masuk.</p>
                @else
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Freelancer</th>
                                    <th>Penawaran</th>
                                    <th>Estimasi</th>
                                    <th>Cover Letter</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($proposals as $proposal)
                                    <tr>
                                        <td>
                                            <a href="{{ route('profile.show', $proposal->freelancer->username) }}" style="font-weight: 600;">
                                                u/{{ $proposal->freelancer->username }}
                                            </a>
                                            <div class="muted mono" style="font-size: 12px;">karma: {{ $proposal->freelancer->karma_score }}</div>
                                        </td>
                                        <td style="font-weight: 600; white-space: nowrap;">
                                            Rp {{ number_format($proposal->bid_amount, 0, ',', '.') }}
                                        </td>
                                        <td style="white-space: nowrap;">{{ $proposal->estimated_days }} hari</td>
                                        <td>{!! nl2br(e($proposal->cover_letter)) !!}</td>
                                        <td>
                                            <span class="status-pill status-{{ $proposal->status }}">{{ $proposal->status }}</span>
                                        </td>
                                        <td>
                                            @if ($proposal->status !== 'accepted')
                                                <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                                    @if ($job->status === 'open')
                                                        <form method="POST" action="{{ route('proposals.accept', $proposal) }}" class="inline-form" onsubmit="return confirm('Terima proposal dari u/{{ $proposal->freelancer->username }} dan buat kontrak?');">
                                                            @csrf
                                                            <button type="submit" class="btn-black-pill btn-sm">Accept Proposal</button>
                                                        </form>
                                                    @endif
                                                    <form method="POST" action="{{ route('proposals.status', $proposal) }}" class="inline-form">
                                                        @csrf
                                                        @method('PATCH')
                                                        <input type="hidden" name="status" value="shortlisted">
                                                        <button type="submit" class="btn-outline-pill btn-sm">Shortlist</button>
                                                    </form>
                                                    <form method="POST" action="{{ route('proposals.status', $proposal) }}" class="inline-form">
                                                        @csrf
                                                        @method('PATCH')
                                                        <input type="hidden" name="status" value="rejected">
                                                        <button type="submit" class="btn-danger-pill btn-sm">Tolak</button>
                                                    </form>
                                                </div>
                                            @elseif ($job->contract)
                                                <a href="{{ route('contracts.show', $job->contract) }}" class="btn-black-pill btn-sm">Workspace</a>
                                            @else
                                                <span class="muted">Diterima</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif
    </div>
@endsection

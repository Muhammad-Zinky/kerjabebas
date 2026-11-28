@extends('layouts.app')

@section('title', 'u/' . $user->username . ' — KerjaBebas')

@section('content')
    <div class="container-narrow">
        <div class="page-header">
            <div>
                <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 6px;">
                    <span class="status-pill">{{ $user->role }}</span>
                    <span class="status-pill {{ $user->hasVerifiedEmail() ? 'status-verified' : '' }}">
                        {{ $user->hasVerifiedEmail() ? 'Terverifikasi' : 'Belum Terverifikasi' }}
                    </span>
                </div>
                <h1 class="page-title">{{ $user->name }}</h1>
                <p class="page-subtitle mono">u/{{ $user->username }}</p>
            </div>

            @auth
                @if (auth()->id() === $user->id)
                    <a href="{{ route('profile.edit') }}" class="btn-black-pill">Edit Profil</a>
                @endif
            @endauth
        </div>

        <div class="surface-card">
            <div class="meta-grid" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
                <div class="meta-box">
                    <div class="meta-box-label">Karma Score</div>
                    <div class="meta-box-value mono">{{ $user->karma_score }}</div>
                </div>
                @if ($user->role === 'freelancer')
                    <div class="meta-box">
                        <div class="meta-box-label">Kuota Lamar Harian</div>
                        <div class="meta-box-value mono">{{ $user->daily_quota_remaining }} / 5</div>
                    </div>
                @endif
                <div class="meta-box">
                    <div class="meta-box-label">Bergabung</div>
                    <div class="meta-box-value mono">{{ $user->created_at?->format('Y-m-d') }}</div>
                </div>
            </div>

            <div style="margin-bottom: 20px;">
                <h2 class="section-heading">Bio</h2>
                @if ($user->bio)
                    <div class="prose">{!! nl2br(e($user->bio)) !!}</div>
                @else
                    <p class="muted" style="margin: 0;">Belum ada bio.</p>
                @endif
            </div>

            <div>
                <h2 class="section-heading">Portfolio Links</h2>
                @php
                    $links = array_filter($user->portfolio_links ?? []);
                @endphp
                @if (count($links) > 0)
                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                        @foreach ($links as $label => $url)
                            <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="btn-outline-pill btn-sm">
                                <span style="text-transform: capitalize;">{{ $label }}</span> &nearr;
                            </a>
                        @endforeach
                    </div>
                @else
                    <p class="muted" style="margin: 0;">Belum ada tautan portfolio.</p>
                @endif
            </div>
        </div>

        <div class="surface-card">
            <h2 class="section-heading">Riwayat Kontrak Selesai</h2>
            @if ($completedContracts->isEmpty())
                <p class="muted" style="margin: 0;">Belum ada kontrak selesai.</p>
            @else
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Pekerjaan</th>
                                <th>Partner</th>
                                <th>Nilai</th>
                                <th>Selesai</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($completedContracts as $contract)
                                @php
                                    $partner = $contract->client_id === $user->id ? $contract->freelancer : $contract->client;
                                @endphp
                                <tr>
                                    <td class="mono muted">#{{ $contract->id }}</td>
                                    <td style="font-weight: 600;">{{ $contract->job->title ?? '-' }}</td>
                                    <td>
                                        @if ($partner)
                                            <a href="{{ route('profile.show', $partner->username) }}">u/{{ $partner->username }}</a>
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td style="font-weight: 600;">Rp {{ number_format($contract->agreed_amount, 0, ',', '.') }}</td>
                                    <td class="mono muted">{{ $contract->completed_at?->format('Y-m-d') ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
@endsection

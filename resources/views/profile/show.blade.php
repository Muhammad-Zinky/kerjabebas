@extends('layouts.app')

@section('title', 'u/' . $user->username . ' — KerjaBebas')

@section('content')
    <h1>
        u/{{ $user->username }}
        <span class="muted mono">[{{ $user->role }}]</span>
        @auth
            @if (auth()->id() === $user->id)
                <a href="{{ route('profile.edit') }}" style="font-size: 13px; font-weight: normal;">[Edit]</a>
            @endif
        @endauth
    </h1>

    <table class="retro-table" style="max-width: 640px;">
        <tr>
            <th style="width: 170px;">Nama</th>
            <td>{{ $user->name }}</td>
        </tr>
        <tr>
            <th>Karma Score</th>
            <td class="mono">{{ $user->karma_score }}</td>
        </tr>
        @if ($user->role === 'freelancer')
            <tr>
                <th>Kuota Lamar Harian</th>
                <td class="mono">{{ $user->daily_quota_remaining }}</td>
            </tr>
        @endif
        <tr>
            <th>Bergabung</th>
            <td class="mono">{{ $user->created_at?->format('Y-m-d') }}</td>
        </tr>
        <tr>
            <th>Status Email</th>
            <td class="mono">{{ $user->hasVerifiedEmail() ? 'terverifikasi' : 'belum terverifikasi' }}</td>
        </tr>
        <tr>
            <th>Bio</th>
            <td>
                @if ($user->bio)
                    {!! nl2br(e($user->bio)) !!}
                @else
                    <span class="muted">-</span>
                @endif
            </td>
        </tr>
        <tr>
            <th>Portfolio Links</th>
            <td>
                @php
                    $links = array_filter($user->portfolio_links ?? []);
                @endphp
                @if (count($links) > 0)
                    <ul style="margin: 0; padding-left: 16px;">
                        @foreach ($links as $label => $url)
                            <li>
                                <span class="mono">{{ $label }}:</span>
                                <a href="{{ $url }}" target="_blank" rel="noopener noreferrer">{{ $url }}</a>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <span class="muted">-</span>
                @endif
            </td>
        </tr>
    </table>

    <h2>Riwayat Kontrak Selesai</h2>
    @if ($completedContracts->isEmpty())
        <p class="muted">Belum ada kontrak selesai.</p>
    @else
        <table class="retro-table">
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
                        <td class="mono">#{{ $contract->id }}</td>
                        <td>{{ $contract->job->title ?? '-' }}</td>
                        <td>
                            @if ($partner)
                                <a href="{{ route('profile.show', $partner->username) }}">u/{{ $partner->username }}</a>
                            @else
                                -
                            @endif
                        </td>
                        <td class="mono">Rp {{ number_format($contract->agreed_amount, 0, ',', '.') }}</td>
                        <td class="mono">{{ $contract->completed_at?->format('Y-m-d') ?? '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection

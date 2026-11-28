@extends('layouts.app')

@section('title', 'Daftar Kontrak — KerjaBebas')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">Contracts</h1>
            <p class="page-subtitle">Daftar kontrak kerja aktif dan selesai Anda.</p>
        </div>
    </div>

    @if ($contracts->isEmpty())
        <div class="surface-card" style="text-align: center; padding: 48px 24px;">
            <p style="font-size: 16px; font-weight: 600; margin: 0 0 8px 0;">Belum ada kontrak</p>
            <p class="muted" style="margin: 0 0 18px 0;">Kontrak akan otomatis dibuat ketika Client menerima proposal di halaman lowongan.</p>
            <a href="{{ route('jobs.index') }}" class="btn-black-pill">Jelajahi Job Board</a>
        </div>
    @else
        <div class="surface-card" style="padding: 0;">
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Proyek</th>
                            <th>Client</th>
                            <th>Freelancer</th>
                            <th>Nilai Kontrak</th>
                            <th>Milestone</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($contracts as $contract)
                            <tr>
                                <td class="mono muted">#{{ $contract->id }}</td>
                                <td style="font-weight: 600;">
                                    <a href="{{ route('contracts.show', $contract) }}">{{ $contract->job->title ?? '-' }}</a>
                                </td>
                                <td>
                                    <a href="{{ route('profile.show', $contract->client->username) }}">u/{{ $contract->client->username }}</a>
                                </td>
                                <td>
                                    <a href="{{ route('profile.show', $contract->freelancer->username) }}">u/{{ $contract->freelancer->username }}</a>
                                </td>
                                <td style="font-weight: 600; white-space: nowrap;">
                                    Rp {{ number_format($contract->agreed_amount, 0, ',', '.') }}
                                </td>
                                <td class="mono">{{ $contract->milestones_count }}</td>
                                <td>
                                    <span class="status-pill status-{{ $contract->status }}">{{ $contract->status }}</span>
                                </td>
                                <td style="white-space: nowrap;">
                                    <a href="{{ route('contracts.show', $contract) }}" class="btn-black-pill btn-sm">Workspace</a>
                                    <a href="{{ route('contracts.invoice', $contract) }}" class="btn-outline-pill btn-sm">Invoice</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if ($contracts->hasPages())
            <div class="pagination-bar">
                <span class="muted">Halaman {{ $contracts->currentPage() }} dari {{ $contracts->lastPage() }}</span>
                <div class="pagination-links">
                    @if ($contracts->previousPageUrl())
                        <a href="{{ $contracts->previousPageUrl() }}" class="btn-outline-pill btn-sm">&larr; Sebelumnya</a>
                    @endif
                    @if ($contracts->nextPageUrl())
                        <a href="{{ $contracts->nextPageUrl() }}" class="btn-black-pill btn-sm">Berikutnya &rarr;</a>
                    @endif
                </div>
            </div>
        @endif
    @endif
@endsection

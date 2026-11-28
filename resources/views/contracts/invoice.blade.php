@extends('layouts.app')

@section('title', 'Invoice Kontrak #' . $contract->id . ' — KerjaBebas')

@section('content')
    <div class="container-narrow">
        <div class="page-header no-print">
            <div>
                <a href="{{ route('contracts.show', $contract) }}" class="muted" style="font-size: 13px;">&larr; Kembali ke Workspace</a>
                <h1 class="page-title" style="margin-top: 6px;">Invoice P2P #KB-{{ str_pad((string) $contract->id, 5, '0', STR_PAD_LEFT) }}</h1>
            </div>
            <button type="button" onclick="window.print()" class="btn-black-pill">Cetak / Simpan PDF</button>
        </div>

        <div class="invoice-sheet">
            <div class="invoice-header">
                <div>
                    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 8px;">
                        <span class="brand-mark" style="background-color: #141414; color: #FFFFFF;">K</span>
                        <span style="font-size: 20px; font-weight: 800; letter-spacing: -0.02em;">KerjaBebas</span>
                    </div>
                    <p class="muted" style="margin: 0; font-size: 13px;">Platform Freelance 0% Komisi &mdash; Pembayaran Langsung P2P</p>
                </div>

                <div style="text-align: right;">
                    <div style="font-size: 22px; font-weight: 800; letter-spacing: -0.02em;">INVOICE</div>
                    <div class="mono" style="font-size: 14px; font-weight: 600;">#KB-{{ str_pad((string) $contract->id, 5, '0', STR_PAD_LEFT) }}</div>
                    <div class="muted" style="font-size: 13px; margin-top: 4px;">Tanggal Cetak: {{ now()->format('d M Y') }}</div>
                </div>
            </div>

            <div class="invoice-parties">
                <div>
                    <div class="meta-box-label">Ditagihkan Kepada (Client)</div>
                    <div style="font-size: 15px; font-weight: 700;">{{ $contract->client->name }}</div>
                    <div class="mono muted" style="font-size: 13px;">u/{{ $contract->client->username }}</div>
                    <div class="muted" style="font-size: 13px;">{{ $contract->client->email }}</div>
                </div>
                <div>
                    <div class="meta-box-label">Penerima Pembayaran (Freelancer)</div>
                    <div style="font-size: 15px; font-weight: 700;">{{ $contract->freelancer->name }}</div>
                    <div class="mono muted" style="font-size: 13px;">u/{{ $contract->freelancer->username }}</div>
                    <div class="muted" style="font-size: 13px;">{{ $contract->freelancer->email }}</div>
                </div>
            </div>

            <div style="margin-bottom: 20px;">
                <div class="meta-box-label">Proyek / Kontrak</div>
                <div style="font-size: 15px; font-weight: 600;">{{ $contract->job->title }}</div>
            </div>

            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Milestone Disetujui</th>
                            <th>Tenggat</th>
                            <th>Status Pembayaran</th>
                            <th style="text-align: right;">Nominal (Rp)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($approvedMilestones as $index => $milestone)
                            <tr>
                                <td class="mono muted">{{ $index + 1 }}</td>
                                <td>
                                    <strong>{{ $milestone->title }}</strong>
                                    @if ($milestone->description)
                                        <div class="muted" style="font-size: 12px;">{{ $milestone->description }}</div>
                                    @endif
                                </td>
                                <td class="mono">{{ $milestone->due_date?->format('Y-m-d') ?? '-' }}</td>
                                <td>
                                    @if ($milestone->payment_proof_path)
                                        <span class="status-pill status-approved">Lunas (P2P)</span>
                                    @else
                                        <span class="status-pill status-pending">Menunggu Transfer</span>
                                    @endif
                                </td>
                                <td class="mono" style="text-align: right; font-weight: 600;">
                                    {{ number_format($milestone->amount, 0, ',', '.') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="muted" style="text-align: center; padding: 24px;">
                                    Belum ada milestone yang disetujui (approved) untuk ditagihkan.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="invoice-summary">
                <div class="invoice-summary-row">
                    <span class="muted">Subtotal Milestone Disetujui</span>
                    <span class="mono">Rp {{ number_format($totalApproved, 0, ',', '.') }}</span>
                </div>
                <div class="invoice-summary-row">
                    <span class="muted">Biaya Platform (0% Komisi)</span>
                    <span class="mono">Rp 0</span>
                </div>
                <div class="invoice-summary-row">
                    <span class="muted">Sudah Dibayar</span>
                    <span class="mono">Rp {{ number_format($totalPaid, 0, ',', '.') }}</span>
                </div>
                <div class="invoice-summary-row invoice-summary-total">
                    <span>Sisa Tagihan</span>
                    <span class="mono">Rp {{ number_format(max(0, $totalApproved - $totalPaid), 0, ',', '.') }}</span>
                </div>
            </div>
        </div>
    </div>
@endsection

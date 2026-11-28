@extends('layouts.app')

@section('title', 'Workspace Kontrak #' . $contract->id . ' — KerjaBebas')

@section('content')
    @php
        $user = auth()->user();
        $isClient = $user->id === $contract->client_id || $user->role === 'admin';
        $isFreelancer = $user->id === $contract->freelancer_id;
        $totalMilestonesAmount = $contract->milestones->sum('amount');
        $approvedAmount = $contract->milestones->where('status', 'approved')->sum('amount');
        $paidAmount = $contract->milestones->filter(fn ($m) => $m->status === 'approved' && ! empty($m->payment_proof_path))->sum('amount');
    @endphp

    <div class="container-narrow">
        <div style="margin-bottom: 16px;">
            <a href="{{ route('contracts.index') }}" class="muted" style="font-size: 13px;">&larr; Kembali ke Daftar Kontrak</a>
        </div>

        <div class="page-header">
            <div>
                <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 8px;">
                    <span class="mono muted" style="font-size: 13px;">KONTRAK #{{ $contract->id }}</span>
                    <span class="status-pill status-{{ $contract->status }}">{{ $contract->status }}</span>
                </div>
                <h1 class="page-title">{{ $contract->job->title }}</h1>
            </div>

            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <a href="{{ route('contracts.invoice', $contract) }}" class="btn-outline-pill">Lihat Invoice</a>
                @if ($isClient && $contract->status === 'active')
                    <form method="POST" action="{{ route('contracts.complete', $contract) }}" class="inline-form" onsubmit="return confirm('Tandai kontrak ini sebagai selesai?');">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="btn-black-pill">Selesaikan Kontrak</button>
                    </form>
                @endif
            </div>
        </div>

        <div class="surface-card">
            <div class="meta-grid">
                <div class="meta-box">
                    <div class="meta-box-label">Client</div>
                    <div class="meta-box-value">
                        <a href="{{ route('profile.show', $contract->client->username) }}">u/{{ $contract->client->username }}</a>
                    </div>
                </div>
                <div class="meta-box">
                    <div class="meta-box-label">Freelancer</div>
                    <div class="meta-box-value">
                        <a href="{{ route('profile.show', $contract->freelancer->username) }}">u/{{ $contract->freelancer->username }}</a>
                    </div>
                </div>
                <div class="meta-box">
                    <div class="meta-box-label">Nilai Disepakati</div>
                    <div class="meta-box-value">Rp {{ number_format($contract->agreed_amount, 0, ',', '.') }}</div>
                </div>
                <div class="meta-box">
                    <div class="meta-box-label">Disetujui / Dibayar</div>
                    <div class="meta-box-value">
                        Rp {{ number_format($approvedAmount, 0, ',', '.') }}
                        <span class="muted" style="font-size: 12px; font-weight: 500;">(Lunas: Rp {{ number_format($paidAmount, 0, ',', '.') }})</span>
                    </div>
                </div>
            </div>
        </div>

        @if ($isClient && $contract->status === 'active')
            <div class="surface-card">
                <h2 class="section-heading">Tambah Milestone Baru</h2>
                <form method="POST" action="{{ route('milestones.store', $contract) }}" class="form-stack">
                    @csrf
                    <div class="form-grid-2">
                        <div class="form-field">
                            <label for="title" class="form-label">Judul Milestone</label>
                            <input type="text" id="title" name="title" class="form-control" value="{{ old('title') }}" required placeholder="Contoh: Desain Wireframe & Mockup">
                        </div>
                        <div class="form-grid-2" style="gap: 12px;">
                            <div class="form-field">
                                <label for="amount" class="form-label">Nominal (Rp)</label>
                                <input type="number" id="amount" name="amount" class="form-control" value="{{ old('amount') }}" min="1000" required placeholder="500000">
                            </div>
                            <div class="form-field">
                                <label for="due_date" class="form-label">Tenggat (Opsional)</label>
                                <input type="date" id="due_date" name="due_date" class="form-control" value="{{ old('due_date') }}">
                            </div>
                        </div>
                    </div>

                    <div class="form-field">
                        <label for="description" class="form-label">Deskripsi Deliverable (Opsional)</label>
                        <textarea id="description" name="description" rows="2" class="form-control" style="min-height: 70px;" placeholder="Rincian hasil kerja yang diharapkan pada tahap ini...">{{ old('description') }}</textarea>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn-black-pill">Tambah Milestone</button>
                        <span class="form-hint">Total milestone saat ini: Rp {{ number_format($totalMilestonesAmount, 0, ',', '.') }}</span>
                    </div>
                </form>
            </div>
        @endif

        <div class="page-header" style="margin-top: 24px; margin-bottom: 14px;">
            <h2 class="section-heading" style="margin: 0;">Daftar Milestone ({{ $contract->milestones->count() }})</h2>
        </div>

        @if ($contract->milestones->isEmpty())
            <div class="surface-card" style="text-align: center; padding: 36px 24px;">
                <p class="muted" style="margin: 0;">Belum ada milestone. Client dapat menambahkan milestone di atas.</p>
            </div>
        @else
            <div class="milestone-list">
                @foreach ($contract->milestones as $index => $milestone)
                    <article class="milestone-item">
                        <div class="milestone-head">
                            <div>
                                <span class="mono muted" style="font-size: 12px;">MILESTONE #{{ $index + 1 }}</span>
                                <h3 class="milestone-title">{{ $milestone->title }}</h3>
                            </div>
                            <span class="status-pill status-{{ $milestone->status }}">{{ str_replace('_', ' ', $milestone->status) }}</span>
                        </div>

                        <div class="milestone-meta">
                            <span>Nominal: <strong style="color: var(--text-primary);">Rp {{ number_format($milestone->amount, 0, ',', '.') }}</strong></span>
                            @if ($milestone->due_date)
                                <span>Tenggat: <strong class="mono" style="color: var(--text-primary);">{{ $milestone->due_date->format('d M Y') }}</strong></span>
                            @endif
                            @if ($milestone->payment_proof_path)
                                <span class="status-pill status-approved">Dibayar (P2P)</span>
                            @endif
                        </div>

                        @if ($milestone->description)
                            <p style="margin: 0 0 12px 0; color: var(--text-secondary);">{{ $milestone->description }}</p>
                        @endif

                        @if ($milestone->deliverable_url)
                            <div class="notice" style="background-color: var(--bg-page); margin-bottom: 10px; padding: 10px 14px;">
                                <strong style="font-size: 13px;">Deliverable Terkirim:</strong>
                                @if (\Illuminate\Support\Str::startsWith($milestone->deliverable_url, ['http://', 'https://']))
                                    <a href="{{ $milestone->deliverable_url }}" target="_blank" rel="noopener noreferrer" style="margin-left: 6px; text-decoration: underline;">
                                        {{ $milestone->deliverable_url }} &nearr;
                                    </a>
                                @else
                                    <a href="{{ route('milestones.deliverable.view', [$contract, $milestone]) }}" target="_blank" class="btn-outline-pill btn-sm" style="margin-left: 8px;">
                                        Unduh / Lihat File Deliverable
                                    </a>
                                @endif
                            </div>
                        @endif

                        @if ($milestone->payment_proof_path)
                            <div class="notice notice-success" style="margin-bottom: 10px; padding: 10px 14px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
                                <span><strong>Bukti Transfer P2P Tersedia</strong> &mdash; Milestone telah ditandai dibayar oleh Client.</span>
                                <a href="{{ route('milestones.payment-proof.view', [$contract, $milestone]) }}" target="_blank" class="btn-outline-pill btn-sm">
                                    Lihat Bukti Transfer
                                </a>
                            </div>
                        @endif

                        {{-- Freelancer Actions --}}
                        @if ($isFreelancer && $contract->status === 'active')
                            @if ($milestone->status === 'pending')
                                <div class="milestone-actions-box">
                                    <form method="POST" action="{{ route('milestones.start', [$contract, $milestone]) }}" class="inline-form">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn-outline-pill btn-sm" style="margin-bottom: 12px;">Mulai Kerjakan (In Progress)</button>
                                    </form>
                                </div>
                            @endif

                            @if (in_array($milestone->status, ['pending', 'in_progress', 'revision'], true))
                                <div class="milestone-actions-box" style="{{ $milestone->status === 'pending' ? 'margin-top: 0; border-top: none; padding-top: 0;' : '' }}">
                                    <form method="POST" action="{{ route('milestones.deliverable', [$contract, $milestone]) }}" enctype="multipart/form-data" class="form-stack" style="gap: 10px;">
                                        @csrf
                                        <strong style="font-size: 13px;">
                                            {{ $milestone->status === 'revision' ? 'Kirim Revisi Hasil Kerja' : 'Kirim Hasil Kerja (Deliverable)' }}
                                        </strong>
                                        <div class="form-grid-2">
                                            <div class="form-field">
                                                <label class="form-label" style="font-size: 12px;">URL Hasil Kerja (GitHub, Figma, Drive, dll)</label>
                                                <input type="url" name="deliverable_url" class="form-control" placeholder="https://...">
                                            </div>
                                            <div class="form-field">
                                                <label class="form-label" style="font-size: 12px;">Atau Unggah File (maks. 10MB)</label>
                                                <input type="file" name="deliverable_file" class="form-control" style="padding: 7px 10px;">
                                            </div>
                                        </div>
                                        <div>
                                            <button type="submit" class="btn-black-pill btn-sm">Kirim untuk Review</button>
                                        </div>
                                    </form>
                                </div>
                            @endif
                        @endif

                        {{-- Client Actions --}}
                        @if ($isClient && $milestone->status === 'in_review')
                            <div class="milestone-actions-box" style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                                <span style="font-size: 13px; font-weight: 600;">Review Deliverable:</span>
                                <form method="POST" action="{{ route('milestones.review', [$contract, $milestone]) }}" class="inline-form">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="decision" value="approve">
                                    <button type="submit" class="btn-black-pill btn-sm">Approve Milestone</button>
                                </form>
                                <form method="POST" action="{{ route('milestones.review', [$contract, $milestone]) }}" class="inline-form">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="decision" value="revision">
                                    <button type="submit" class="btn-danger-pill btn-sm">Request Revision</button>
                                </form>
                            </div>
                        @endif

                        @if ($isClient && $milestone->status === 'approved')
                            <div class="milestone-actions-box">
                                <form method="POST" action="{{ route('milestones.payment-proof', [$contract, $milestone]) }}" enctype="multipart/form-data" style="display: flex; align-items: center; flex-wrap: wrap; gap: 10px;">
                                    @csrf
                                    <label style="font-size: 13px; font-weight: 600;">
                                        {{ $milestone->payment_proof_path ? 'Perbarui Bukti Transfer P2P:' : 'Unggah Bukti Transfer P2P (JPG/PNG/PDF):' }}
                                    </label>
                                    <input type="file" name="payment_proof" required class="form-control" style="width: auto; padding: 6px 10px;">
                                    <button type="submit" class="btn-black-pill btn-sm">Unggah Bukti Bayar</button>
                                </form>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>
        @endif
    </div>
@endsection

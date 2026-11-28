@extends('layouts.app')

@section('title', 'Job Board — KerjaBebas')

@section('subnav')
    <div class="subnav-filter">
        <form method="GET" action="{{ route('jobs.index') }}" class="subnav-filter-inner">
            <div class="filter-segment">
                <svg class="filter-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <circle cx="11" cy="11" r="7"></circle>
                    <path d="M20 20l-3.5-3.5"></path>
                </svg>
                <input type="text" id="q" name="q" value="{{ $filters->search }}" class="filter-input" placeholder="Cari proyek atau kata kunci..." aria-label="Cari proyek">
            </div>

            <div class="filter-segment">
                <svg class="filter-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path>
                    <circle cx="7" cy="7" r="1.5"></circle>
                </svg>
                <select id="tag" name="tag" class="filter-select" aria-label="Skill Tag">
                    <option value="">Semua Skill Tag</option>
                    @foreach ($tags as $tag)
                        <option value="{{ $tag->slug }}" @selected($filters->tag === $tag->slug)>{{ $tag->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="filter-segment">
                <svg class="filter-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <rect x="2" y="7" width="20" height="14" rx="2"></rect>
                    <path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"></path>
                </svg>
                <select id="budget_type" name="budget_type" class="filter-select" aria-label="Tipe Budget">
                    <option value="">Semua Tipe Budget</option>
                    <option value="fixed" @selected($filters->budgetType === 'fixed')>Fixed Price</option>
                    <option value="hourly" @selected($filters->budgetType === 'hourly')>Hourly Rate</option>
                </select>
            </div>

            <div class="filter-segment">
                <svg class="filter-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path>
                </svg>
                <div class="filter-budget-group">
                    <input type="number" id="budget_min" name="budget_min" value="{{ $filters->budgetMin }}" min="0" class="filter-input" placeholder="Min Rp" aria-label="Budget Minimum">
                    <span class="muted">-</span>
                    <input type="number" id="budget_max" name="budget_max" value="{{ $filters->budgetMax }}" min="0" class="filter-input" placeholder="Max Rp" aria-label="Budget Maksimum">
                </div>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn-filter-apply">Cari</button>
                @if ($filters->search !== '' || $filters->tag !== '' || $filters->budgetType !== '' || $filters->budgetMin !== null || $filters->budgetMax !== null)
                    <a href="{{ route('jobs.index') }}" class="btn-filter-reset">Reset</a>
                @endif
            </div>
        </form>
    </div>
@endsection

@section('content')
    <div class="board-layout">
        <aside class="board-sidebar">
            <div class="promo-card">
                @auth
                    @if (auth()->user()->role === 'freelancer')
                        <p class="promo-card-eyebrow">Kuota Harian</p>
                        <h2 class="promo-card-title">Sisa {{ auth()->user()->daily_quota_remaining }} / 5 Lamaran Gratis</h2>
                        <p class="promo-card-desc">KerjaBebas 100% gratis dengan 0% komisi. Tingkatkan karma untuk kuota lebih besar.</p>
                        <a href="{{ route('profile.show', auth()->user()->username) }}" class="btn-blue-pill">Lihat Profil</a>
                    @else
                        <p class="promo-card-eyebrow">KerjaBebas</p>
                        <h2 class="promo-card-title">100% Gratis, 0% Komisi</h2>
                        <p class="promo-card-desc">Pasang lowongan dan temukan talenta terbaik tanpa biaya platform.</p>
                        <a href="{{ route('jobs.create') }}" class="btn-blue-pill">Pasang Lowongan</a>
                    @endif
                @else
                    <p class="promo-card-eyebrow">KerjaBebas</p>
                    <h2 class="promo-card-title">100% Gratis, 0% Komisi</h2>
                    <p class="promo-card-desc">Marketplace freelance bebas potongan. Lamar proyek dengan kuota harian gratis.</p>
                    <a href="{{ route('register') }}" class="btn-blue-pill">Daftar Gratis</a>
                @endauth
            </div>

            <form method="GET" action="{{ route('jobs.index') }}" class="sidebar-filters">
                @if ($filters->search !== '')
                    <input type="hidden" name="q" value="{{ $filters->search }}">
                @endif
                @if ($filters->budgetMin !== null)
                    <input type="hidden" name="budget_min" value="{{ $filters->budgetMin }}">
                @endif
                @if ($filters->budgetMax !== null)
                    <input type="hidden" name="budget_max" value="{{ $filters->budgetMax }}">
                @endif

                <div class="sidebar-filters-header">
                    <h3 class="sidebar-filters-title">Filters</h3>
                    @if ($filters->tag !== '' || $filters->budgetType !== '')
                        <a href="{{ route('jobs.index') }}" class="muted" style="font-size: 12px;">Reset</a>
                    @endif
                </div>

                <div class="filter-group">
                    <span class="filter-group-label">Tipe Budget</span>
                    <div class="checkbox-list">
                        <label class="checkbox-item">
                            <input type="radio" name="budget_type" value="" @checked($filters->budgetType === '') onchange="this.form.submit()">
                            <span>Semua Tipe</span>
                        </label>
                        <label class="checkbox-item">
                            <input type="radio" name="budget_type" value="fixed" @checked($filters->budgetType === 'fixed') onchange="this.form.submit()">
                            <span>Fixed Price</span>
                        </label>
                        <label class="checkbox-item">
                            <input type="radio" name="budget_type" value="hourly" @checked($filters->budgetType === 'hourly') onchange="this.form.submit()">
                            <span>Hourly Rate</span>
                        </label>
                    </div>
                </div>

                @if ($tags->isNotEmpty())
                    <div class="filter-group">
                        <span class="filter-group-label">Skill Tag Populer</span>
                        <div class="checkbox-list">
                            <label class="checkbox-item">
                                <input type="radio" name="tag" value="" @checked($filters->tag === '') onchange="this.form.submit()">
                                <span>Semua Tag</span>
                            </label>
                            @foreach ($tags->take(10) as $tag)
                                <label class="checkbox-item">
                                    <input type="radio" name="tag" value="{{ $tag->slug }}" @checked($filters->tag === $tag->slug) onchange="this.form.submit()">
                                    <span>{{ $tag->name }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif

                <button type="submit" class="btn-black-pill" style="width: 100%;">Terapkan Filter</button>
            </form>
        </aside>

        <section class="board-main">
            <div class="board-header">
                <div class="board-title-wrap">
                    <h1 class="board-title">Available Jobs</h1>
                    <span class="count-pill">{{ $jobs->total() }}</span>
                </div>

                <div class="sort-control">
                    <span>Sort by:</span>
                    <select class="sort-select" aria-label="Urutkan lowongan">
                        <option value="latest" selected>Terbaru</option>
                    </select>
                </div>
            </div>

            @if ($jobs->isEmpty())
                <div class="surface-card" style="text-align: center; padding: 48px 24px;">
                    <p style="font-size: 16px; font-weight: 600; margin: 0 0 8px 0;">Belum ada lowongan yang cocok</p>
                    <p class="muted" style="margin: 0 0 18px 0;">Coba ubah kata kunci pencarian atau reset filter Anda.</p>
                    <a href="{{ route('jobs.index') }}" class="btn-black-pill">Reset Filter</a>
                </div>
            @else
                <div class="jobs-grid">
                    @foreach ($jobs as $job)
                        <article class="job-card">
                            <div class="job-card-top">
                                <div class="job-card-meta-row">
                                    <span class="date-badge">{{ $job->created_at?->format('d M, Y') }}</span>
                                    <span class="type-badge">{{ $job->budget_type }}</span>
                                </div>

                                <div>
                                    <div class="job-card-client">
                                        <a href="{{ route('profile.show', $job->client->username) }}">
                                            u/{{ $job->client->username }}
                                        </a>
                                        <span class="mono muted">({{ $job->client->karma_score }})</span>
                                    </div>
                                    <h2 class="job-card-title">
                                        <a href="{{ route('jobs.show', $job) }}">{{ $job->title }}</a>
                                    </h2>
                                </div>

                                @if ($job->tags->isNotEmpty())
                                    <div class="job-card-tags">
                                        @foreach ($job->tags->take(4) as $tag)
                                            <a href="{{ route('jobs.index', array_merge(request()->query(), ['tag' => $tag->slug])) }}" class="skill-pill">
                                                {{ $tag->name }}
                                            </a>
                                        @endforeach
                                    </div>
                                @endif
                            </div>

                            <div class="job-card-bottom">
                                <div>
                                    <div class="job-card-budget">
                                        Rp {{ number_format($job->budget_min, 0, ',', '.') }}@if ($job->budget_max > $job->budget_min) - {{ number_format($job->budget_max, 0, ',', '.') }}@endif
                                        @if ($job->budget_type === 'hourly')<span class="muted" style="font-weight: 500;">/jam</span>@endif
                                    </div>
                                    <div class="job-card-applicants">{{ $job->proposals_count }} pelamar</div>
                                </div>

                                <a href="{{ route('jobs.show', $job) }}" class="btn-black-pill btn-sm">Details</a>
                            </div>
                        </article>
                    @endforeach
                </div>

                @if ($jobs->hasPages())
                    <div class="pagination-bar">
                        <span class="muted">
                            Halaman <strong style="color: var(--text-primary);">{{ $jobs->currentPage() }}</strong> dari {{ $jobs->lastPage() }}
                        </span>
                        <div class="pagination-links">
                            @if ($jobs->previousPageUrl())
                                <a href="{{ $jobs->previousPageUrl() }}" class="btn-outline-pill btn-sm">&larr; Sebelumnya</a>
                            @endif
                            @if ($jobs->nextPageUrl())
                                <a href="{{ $jobs->nextPageUrl() }}" class="btn-black-pill btn-sm">Berikutnya &rarr;</a>
                            @endif
                        </div>
                    </div>
                @endif
            @endif
        </section>
    </div>
@endsection

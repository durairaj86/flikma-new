@extends('admin.layouts.app')
@section('title', 'Error Log')
@section('content')
    @php
        $status = $filters['status'] ?? null;
        $hasFilters = collect($filters)->filter(fn ($v) => filled($v))->isNotEmpty();
        // stat cards double as filters
        $cards = [
            ['params' => [], 'on' => ! $hasFilters, 'label' => 'To do', 'value' => $stats['active'], 'color' => '#111827'],
            ['params' => ['status' => 'open'], 'on' => $status === 'open', 'label' => 'Open', 'value' => $stats['open'], 'color' => '#dc2626'],
            ['params' => ['status' => 'recurred'], 'on' => $status === 'recurred', 'label' => 'Came back', 'value' => $stats['recurred'], 'color' => '#9333ea'],
            ['params' => ['status' => 'all', 'from' => today()->toDateString()], 'on' => $status === 'all' && ($filters['from'] ?? '') === today()->toDateString(), 'label' => 'Hits today', 'value' => $stats['today'], 'color' => '#0ea5e9'],
            ['params' => ['kind' => 'slow'], 'on' => ! $status && ($filters['kind'] ?? '') === 'slow', 'label' => 'Slow to do', 'value' => $stats['slow'], 'color' => '#b45309'],
            ['params' => ['status' => 'resolved'], 'on' => $status === 'resolved', 'label' => 'Resolved', 'value' => $stats['resolved'], 'color' => '#16a34a'],
            ['params' => ['status' => 'ignored'], 'on' => $status === 'ignored', 'label' => 'Ignored', 'value' => $stats['ignored'], 'color' => '#6b7280'],
        ];
        $statusBadge = ['open' => 'danger', 'in_progress' => 'warning', 'resolved' => 'success', 'ignored' => 'secondary'];
    @endphp

    <div class="mb-4">
        <h1 class="h3 fw-bold text-dark mb-1">Error Log</h1>
        <p class="text-muted mb-0">Server errors and slow pages / queries, one ticket per issue. When the same issue happens again — even after it was resolved — it is added to that ticket's history (count, time, company) instead of a new ticket.</p>
    </div>

    <div class="el-stats mb-4">
        @foreach($cards as $card)
            <a href="{{ route('admin.error-logs.index', $card['params']) }}" class="el-stat {{ $card['on'] ? 'is-on' : '' }}">
                <div class="el-stat-lbl">{{ $card['label'] }}</div>
                <div class="el-stat-num" style="color: {{ $card['color'] }}">{{ number_format($card['value']) }}</div>
            </a>
        @endforeach
    </div>

    <form method="GET" action="{{ route('admin.error-logs.index') }}" class="el-filters mb-4">
        <div class="row g-3 align-items-end">
            <div class="col-lg-2">
                <label class="form-label small fw-semibold text-secondary" for="el-q">Search</label>
                <div class="position-relative">
                    <i class="bi bi-search position-absolute top-50 translate-middle-y text-muted" style="left: 12px;"></i>
                    <input type="text" name="q" id="el-q" value="{{ $filters['q'] ?? '' }}" class="form-control ps-5" placeholder="E-000012, message, class or file…">
                </div>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label small fw-semibold text-secondary" for="el-status">Status</label>
                <select name="status" id="el-status" class="form-select">
                    <option value="">To do (open + in progress)</option>
                    @foreach(['recurred' => 'Came back after resolved'] + \App\Models\Support\ErrorLog::STATUSES + ['all' => 'All'] as $val => $lbl)
                        <option value="{{ $val }}" @selected($status === $val)>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label small fw-semibold text-secondary" for="el-kind">Kind</label>
                <select name="kind" id="el-kind" class="form-select">
                    <option value="">Errors + slow</option>
                    <option value="errors" @selected(($filters['kind'] ?? '') === 'errors')>Errors only</option>
                    <option value="slow" @selected(($filters['kind'] ?? '') === 'slow')>Slow pages / queries</option>
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label small fw-semibold text-secondary" for="el-company">Company</label>
                <select name="company" id="el-company" class="form-select">
                    <option value="">All companies</option>
                    @foreach($companies as $c)
                        <option value="{{ $c->id }}" @selected((string) ($filters['company'] ?? '') === (string) $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label small fw-semibold text-secondary" for="el-from">Last seen from</label>
                <input type="date" name="from" id="el-from" value="{{ $filters['from'] ?? '' }}" class="form-control">
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label small fw-semibold text-secondary" for="el-to">To</label>
                <input type="date" name="to" id="el-to" value="{{ $filters['to'] ?? '' }}" class="form-control">
            </div>
        </div>
        <div class="d-flex justify-content-end gap-2 mt-3 pt-3 border-top">
            <a href="{{ route('admin.error-logs.index') }}" class="btn btn-light border d-inline-flex align-items-center gap-1"><i class="bi bi-arrow-counterclockwise"></i> Reset</a>
            <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-1"><i class="bi bi-funnel"></i> Apply filters</button>
        </div>
    </form>

    <div class="text-muted small mb-2">
        Showing <strong class="text-dark">{{ $logs->count() }}</strong> of {{ number_format($logs->total()) }} issues
        @if($logs->lastPage() > 1) · page {{ $logs->currentPage() }} of {{ $logs->lastPage() }} @endif
    </div>

    <div class="el-list">
        @forelse($logs as $l)
            @php($url = route('admin.error-logs.show', $l->id))
            @php($lc = $lastCompany[$l->id] ?? null)
            <div class="el-row {{ $l->status === 'open' ? 'is-open' : '' }}" onclick="location.href='{{ $url }}'" tabindex="0" onkeydown="if (event.key === 'Enter' && event.target === this) location.href='{{ $url }}'">
                <div class="el-count {{ $l->level === 'slow' ? 'is-slow' : '' }}" title="Happened {{ number_format($l->occurrences) }} {{ \Illuminate\Support\Str::plural('time', $l->occurrences) }}">
                    <div class="el-count-num">{{ $l->occurrences > 9999 ? '9999+' : number_format($l->occurrences) }}</div>
                    <div class="el-count-lbl">{{ \Illuminate\Support\Str::plural('time', $l->occurrences) }}</div>
                </div>
                <div class="el-main">
                    <div class="el-title">
                        <span class="el-no">{{ $l->number }}</span>
                        <span class="el-class">{{ $l->short_class }}</span>
                    </div>
                    <div class="el-msg">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $l->message), 260) }}</div>
                    <div class="el-tags">
                        <span class="badge bg-{{ $statusBadge[$l->status] ?? 'secondary' }}-subtle text-{{ $statusBadge[$l->status] ?? 'secondary' }}-emphasis">{{ \App\Models\Support\ErrorLog::STATUSES[$l->status] ?? $l->status }}</span>
                        @if($l->recurred_count)<span class="badge el-recurred" title="Last came back {{ $l->recurred_at?->format('d-m-Y H:i') }}"><i class="bi bi-arrow-repeat me-1"></i>Came back {{ $l->recurred_count }}×</span>@endif
                        @if($l->file)<span class="badge bg-light text-secondary border text-truncate el-file" title="{{ $l->file }}:{{ $l->line }}"><i class="bi bi-file-code me-1"></i>{{ $l->file }}:{{ $l->line }}</span>@endif
                    </div>
                </div>
                <div class="el-who">
                    @if($lc?->company)
                        <div class="fw-semibold text-dark text-truncate">{{ $lc->company->name }}</div>
                    @else
                        <div class="text-muted">No company</div>
                    @endif
                    <div class="small text-muted">{{ $l->companies_count }} {{ \Illuminate\Support\Str::plural('company', $l->companies_count) }}</div>
                </div>
                <div class="el-when" title="First {{ $l->first_seen_at?->format('d-m-Y H:i') }} · last {{ $l->last_seen_at?->format('d-m-Y H:i') }}">
                    <div>{{ $l->last_seen_at?->diffForHumans(null, true, true) }}</div>
                    <div class="text-muted">{{ $l->last_seen_at?->format('d-m-Y H:i') }}</div>
                </div>
            </div>
        @empty
            <div class="el-empty">
                <i class="bi bi-bug fs-1 d-block mb-2 opacity-50"></i>
                {{ $hasFilters ? 'No errors match these filters.' : 'No server errors to work on.' }}
            </div>
        @endforelse
    </div>

    @if($logs->hasPages())
        <div class="mt-3">{{ $logs->links('pagination::bootstrap-5') }}</div>
    @endif
@endsection

@push('styles')
<style>
    .el-stats { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 12px; }
    @media (max-width: 1199.98px) { .el-stats { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    @media (max-width: 575.98px) { .el-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .el-stat { display: block; background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 16px 18px; text-decoration: none; transition: border-color .15s, box-shadow .15s; }
    .el-stat:hover { border-color: #c7d2fe; box-shadow: 0 4px 14px rgba(79,70,229,.08); }
    .el-stat.is-on { border-color: #4f46e5; box-shadow: 0 0 0 3px rgba(79,70,229,.12); }
    .el-stat-lbl { font-size: .72rem; font-weight: 600; text-transform: uppercase; letter-spacing: .05em; color: #6b7280; }
    .el-stat-num { font-size: 1.6rem; font-weight: 700; margin-top: 4px; font-variant-numeric: tabular-nums; }
    .el-filters { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 18px 20px; }
    .el-list { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; overflow: hidden; }
    .el-row { display: flex; align-items: flex-start; gap: 16px; padding: 14px 18px; border-bottom: 1px solid #f1f3f5; cursor: pointer; transition: background .12s; }
    .el-row:last-child { border-bottom: 0; }
    .el-row:hover, .el-row:focus { background: #f8fafc; outline: none; }
    .el-row.is-open { box-shadow: inset 3px 0 0 #dc2626; }
    .el-count { flex: 0 0 64px; text-align: center; background: #fef2f2; border-radius: 10px; padding: 6px 4px; }
    .el-count.is-slow { background: #fffbeb; }
    .el-count.is-slow .el-count-num, .el-count.is-slow .el-count-lbl { color: #b45309; }
    .el-count-num { font-weight: 700; color: #b91c1c; font-variant-numeric: tabular-nums; line-height: 1.2; }
    .el-count-lbl { font-size: .68rem; color: #9f1239; text-transform: uppercase; letter-spacing: .04em; }
    .el-main { flex: 1 1 auto; min-width: 0; }
    .el-title { display: flex; gap: 8px; align-items: baseline; font-weight: 600; color: #111827; min-width: 0; }
    .el-no { font-family: monospace; font-size: .78rem; color: #6b7280; flex-shrink: 0; }
    .el-class { font-family: monospace; font-size: .85rem; }
    .el-msg { font-size: .85rem; color: #4b5563; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; word-break: break-word; }
    .el-tags { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
    .el-tags .badge { font-weight: 500; }
    .el-recurred { background: #f3e8ff; color: #6b21a8; }
    .el-file { max-width: 360px; }
    .el-who { flex: 0 0 200px; min-width: 0; font-size: .85rem; }
    .el-when { flex: 0 0 110px; text-align: right; font-size: .8rem; color: #374151; white-space: nowrap; }
    .el-empty { text-align: center; color: #6b7280; padding: 48px 16px; }
    @media (max-width: 991.98px) {
        .el-row { flex-wrap: wrap; }
        .el-main { flex: 1 1 calc(100% - 80px); }
        .el-who, .el-when { flex: 1 1 auto; padding-left: 80px; text-align: left; }
    }
</style>
@endpush

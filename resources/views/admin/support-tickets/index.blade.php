@extends('admin.layouts.app')
@section('title', 'Support Tickets')
@section('content')
    @php
        $status = $filters['status'] ?? null;
        $hasFilters = collect($filters)->filter(fn ($v) => filled($v))->isNotEmpty();
        // stat cards double as filters
        $cards = [
            ['params' => [], 'on' => ! $hasFilters, 'label' => 'To do', 'value' => $stats['active'], 'color' => '#111827'],
            ['params' => ['status' => 'open'], 'on' => $status === 'open', 'label' => 'Open', 'value' => $stats['open'], 'color' => '#dc2626'],
            ['params' => ['status' => 'in_progress'], 'on' => $status === 'in_progress', 'label' => 'In progress', 'value' => $stats['in_progress'], 'color' => '#d97706'],
            ['params' => ['type' => 'issue'], 'on' => ! $status && ($filters['type'] ?? '') === 'issue', 'label' => 'Issues to do', 'value' => $stats['issue'], 'color' => '#be123c'],
            ['params' => ['type' => 'suggestion'], 'on' => ! $status && ($filters['type'] ?? '') === 'suggestion', 'label' => 'Suggestions to do', 'value' => $stats['suggestion'], 'color' => '#4f46e5'],
            ['params' => ['status' => 'month'], 'on' => $status === 'month', 'label' => 'This month', 'value' => $stats['month'], 'color' => '#0ea5e9'],
            ['params' => ['status' => 'resolved'], 'on' => $status === 'resolved', 'label' => 'Resolved', 'value' => $stats['resolved'], 'color' => '#16a34a'],
        ];
        $statusBadge = ['open' => 'danger', 'in_progress' => 'warning', 'resolved' => 'success', 'closed' => 'secondary'];
    @endphp

    <div class="mb-4">
        <h1 class="h3 fw-bold text-dark mb-1">Support Tickets</h1>
        <p class="text-muted mb-0">Issues and suggestions raised from the right bar in the app, with the page, errors, screenshot and images.</p>
    </div>

    <div class="st-stats mb-4">
        @foreach($cards as $card)
            <a href="{{ route('admin.support-tickets.index', $card['params']) }}" class="st-stat {{ $card['on'] ? 'is-on' : '' }}">
                <div class="st-stat-lbl">{{ $card['label'] }}</div>
                <div class="st-stat-num" style="color: {{ $card['color'] }}">{{ number_format($card['value']) }}</div>
            </a>
        @endforeach
    </div>

    <form method="GET" action="{{ route('admin.support-tickets.index') }}" class="st-filters mb-4">
        <div class="row g-3 align-items-end">
            <div class="col-lg-4">
                <label class="form-label small fw-semibold text-secondary">Search</label>
                <div class="position-relative">
                    <i class="bi bi-search position-absolute top-50 translate-middle-y text-muted" style="left: 12px;"></i>
                    <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control ps-5" placeholder="T-000012, title, details or page…">
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <label class="form-label small fw-semibold text-secondary">Status</label>
                <select name="status" class="form-select">
                    <option value="">To do (open + in progress)</option>
                    @foreach(['open' => 'Open', 'in_progress' => 'In progress', 'resolved' => 'Resolved / closed', 'month' => 'This month (all)'] as $val => $lbl)
                        <option value="{{ $val }}" @selected($status === $val)>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label small fw-semibold text-secondary">Type</label>
                <select name="type" class="form-select">
                    <option value="">All types</option>
                    @foreach(\App\Models\Support\SupportTicket::TYPES as $val => $lbl)
                        <option value="{{ $val }}" @selected(($filters['type'] ?? '') === $val)>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-lg-3">
                <label class="form-label small fw-semibold text-secondary">Company</label>
                <select name="company" class="form-select">
                    <option value="">All companies</option>
                    @foreach($companies as $c)
                        <option value="{{ $c->id }}" @selected((string) ($filters['company'] ?? '') === (string) $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label small fw-semibold text-secondary">From</label>
                <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control">
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label small fw-semibold text-secondary">To</label>
                <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control">
            </div>
        </div>
        <div class="d-flex justify-content-end gap-2 mt-3 pt-3 border-top">
            <a href="{{ route('admin.support-tickets.index') }}" class="btn btn-light border d-inline-flex align-items-center gap-1"><i class="bi bi-arrow-counterclockwise"></i> Reset</a>
            <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-1"><i class="bi bi-funnel"></i> Apply filters</button>
        </div>
    </form>

    <div class="text-muted small mb-2">
        Showing <strong class="text-dark">{{ $tickets->count() }}</strong> of {{ number_format($tickets->total()) }} tickets
        @if($tickets->lastPage() > 1) · page {{ $tickets->currentPage() }} of {{ $tickets->lastPage() }} @endif
    </div>

    <div class="st-list">
        @forelse($tickets as $t)
            @php($url = route('admin.support-tickets.show', $t->id))
            <div class="st-row {{ $t->status === 'open' ? 'is-open' : '' }}" onclick="location.href='{{ $url }}'" tabindex="0" onkeydown="if (event.key === 'Enter' && event.target === this) location.href='{{ $url }}'">
                <div class="st-type {{ $t->type === 'issue' ? 'is-issue' : 'is-suggestion' }}" title="{{ \App\Models\Support\SupportTicket::TYPES[$t->type] ?? $t->type }}">
                    <i class="bi {{ $t->type === 'issue' ? 'bi-bug' : 'bi-lightbulb' }}"></i>
                </div>
                <div class="st-main">
                    <div class="st-title">
                        <span class="st-no">{{ $t->number }}</span>
                        <span class="text-truncate">{{ $t->title }}</span>
                    </div>
                    <div class="st-preview">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', (string) $t->description), 200) }}</div>
                    <div class="st-tags">
                        <span class="badge bg-{{ $statusBadge[$t->status] ?? 'secondary' }}-subtle text-{{ $statusBadge[$t->status] ?? 'secondary' }}-emphasis">{{ \App\Models\Support\SupportTicket::STATUSES[$t->status] ?? $t->status }}</span>
                        @if($t->screenshot_path)<span class="badge bg-light text-secondary border"><i class="bi bi-image me-1"></i>Screenshot</span>@endif
                        @if(count($t->attachments ?? []))<span class="badge bg-light text-secondary border"><i class="bi bi-images me-1"></i>{{ count($t->attachments) }} {{ \Illuminate\Support\Str::plural('image', count($t->attachments)) }}</span>@endif
                        @if(count($t->error_details ?? []))<span class="badge bg-danger-subtle text-danger-emphasis"><i class="bi bi-exclamation-triangle me-1"></i>{{ count($t->error_details) }} {{ \Illuminate\Support\Str::plural('error', count($t->error_details)) }}</span>@endif
                        @if($t->page_url)<span class="badge bg-light text-secondary border text-truncate st-page" title="{{ $t->page_url }}"><i class="bi bi-link-45deg me-1"></i>{{ parse_url($t->page_url, PHP_URL_PATH) ?: '/' }}</span>@endif
                        @if($t->crisp_status === 'failed')<span class="badge bg-warning-subtle text-warning-emphasis" title="{{ $t->crisp_error }}">Crisp failed</span>@endif
                    </div>
                </div>
                <div class="st-who">
                    <div class="fw-semibold text-dark text-truncate">{{ $t->company?->name ?: '#' . $t->company_id }}</div>
                    <div class="small text-muted text-truncate">{{ $t->user?->name }}</div>
                </div>
                <div class="st-when" title="{{ $t->created_at->format('d-m-Y H:i') }}">
                    <div>{{ $t->created_at->diffForHumans(null, true, true) }}</div>
                    <div class="text-muted">{{ $t->created_at->format('d-m-Y') }}</div>
                </div>
            </div>
        @empty
            <div class="st-empty">
                <i class="bi bi-ticket-perforated fs-1 d-block mb-2 opacity-50"></i>
                {{ $hasFilters ? 'No tickets match these filters.' : 'Nothing to do — tickets raised from the app will appear here.' }}
            </div>
        @endforelse
    </div>

    @if($tickets->hasPages())
        <div class="mt-3">{{ $tickets->links('pagination::bootstrap-5') }}</div>
    @endif
@endsection

@push('styles')
<style>
    .st-stats { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 12px; }
    @media (max-width: 1199.98px) { .st-stats { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
    @media (max-width: 575.98px) { .st-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .st-stat { display: block; background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 16px 18px; text-decoration: none; transition: border-color .15s, box-shadow .15s; }
    .st-stat:hover { border-color: #c7d2fe; box-shadow: 0 4px 14px rgba(79,70,229,.08); }
    .st-stat.is-on { border-color: #4f46e5; box-shadow: 0 0 0 3px rgba(79,70,229,.12); }
    .st-stat-lbl { font-size: .72rem; font-weight: 600; text-transform: uppercase; letter-spacing: .05em; color: #6b7280; }
    .st-stat-num { font-size: 1.6rem; font-weight: 700; margin-top: 4px; font-variant-numeric: tabular-nums; }
    .st-filters { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 18px 20px; }
    .st-list { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; overflow: hidden; }
    .st-row { display: flex; align-items: flex-start; gap: 16px; padding: 14px 18px; border-bottom: 1px solid #f1f3f5; cursor: pointer; transition: background .12s; }
    .st-row:last-child { border-bottom: 0; }
    .st-row:hover, .st-row:focus { background: #f8fafc; outline: none; }
    .st-row.is-open { box-shadow: inset 3px 0 0 #dc2626; }
    .st-type { flex: 0 0 40px; height: 40px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.05rem; }
    .st-type.is-issue { background: #fee2e2; color: #b91c1c; }
    .st-type.is-suggestion { background: #e0e7ff; color: #4338ca; }
    .st-main { flex: 1 1 auto; min-width: 0; }
    .st-title { display: flex; gap: 8px; align-items: baseline; font-weight: 600; color: #111827; min-width: 0; }
    .st-no { font-family: monospace; font-size: .78rem; color: #6b7280; flex-shrink: 0; }
    .st-preview { font-size: .85rem; color: #4b5563; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .st-tags { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
    .st-tags .badge { font-weight: 500; }
    .st-page { max-width: 260px; }
    .st-who { flex: 0 0 200px; min-width: 0; font-size: .85rem; }
    .st-when { flex: 0 0 90px; text-align: right; font-size: .8rem; color: #374151; white-space: nowrap; }
    .st-empty { text-align: center; color: #6b7280; padding: 48px 16px; }
    @media (max-width: 991.98px) {
        .st-row { flex-wrap: wrap; }
        .st-main { flex: 1 1 calc(100% - 56px); }
        .st-who, .st-when { flex: 1 1 auto; padding-left: 56px; text-align: left; }
    }
</style>
@endpush

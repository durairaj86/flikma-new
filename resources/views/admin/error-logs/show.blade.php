@extends('admin.layouts.app')
@section('title', $log->number . ' ' . $log->short_class)
@section('content')
    @php
        $statusBadge = ['open' => 'danger', 'in_progress' => 'warning', 'resolved' => 'success', 'ignored' => 'secondary'];
    @endphp
    <div class="mb-4">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1">
                <li class="breadcrumb-item"><a href="{{ route('admin.error-logs.index') }}" class="text-decoration-none">Error Log</a></li>
                <li class="breadcrumb-item active" aria-current="page">{{ $log->number }}</li>
            </ol>
        </nav>
        <h4 class="fw-bold text-dark mb-1 d-flex align-items-center gap-2 flex-wrap">
            <span class="badge bg-{{ $statusBadge[$log->status] ?? 'secondary' }}-subtle text-{{ $statusBadge[$log->status] ?? 'secondary' }}-emphasis fs-7">{{ \App\Models\Support\ErrorLog::STATUSES[$log->status] ?? $log->status }}</span>
            <span class="font-monospace">{{ $log->short_class }}</span>
            @if($log->recurred_count)<span class="badge fs-7" style="background:#f3e8ff;color:#6b21a8"><i class="bi bi-arrow-repeat me-1"></i>Came back {{ $log->recurred_count }}× after resolved</span>@endif
        </h4>
        <div class="text-muted small">
            {{ $log->number }} · happened <strong class="text-dark">{{ number_format($log->occurrences) }}</strong> {{ \Illuminate\Support\Str::plural('time', $log->occurrences) }}
            in {{ $byCompany->whereNotNull('company_id')->count() }} {{ \Illuminate\Support\Str::plural('company', $byCompany->whereNotNull('company_id')->count()) }}
            · first {{ $log->first_seen_at?->format('d-m-Y H:i') }} · last {{ $log->last_seen_at?->format('d-m-Y H:i') }} ({{ $log->last_seen_at?->diffForHumans() }})
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
                <div class="card-header bg-white border-0 py-3 px-4">@if($log->level === 'slow')<span class="fw-bold" style="color:#b45309"><i class="bi bi-hourglass-split me-1"></i>Slow</span>@else<span class="fw-bold text-danger"><i class="bi bi-exclamation-triangle me-1"></i>Error</span>@endif</div>
                <div class="card-body pt-0">
                    <div class="font-monospace small text-dark mb-2" style="white-space: pre-wrap; word-break: break-word">{{ $log->message }}</div>
                    <table class="table table-borderless table-sm small mb-0">
                        <tr><th class="text-secondary ps-0" style="width: 110px">Class</th><td class="font-monospace" style="word-break: break-all">{{ $log->exception_class ?: 'Log::' . $log->level }}</td></tr>
                        <tr><th class="text-secondary ps-0">Where</th><td class="font-monospace" style="word-break: break-all">{{ $log->file ? $log->file . ':' . $log->line : '-' }}</td></tr>
                    </table>
                    @if($log->trace)
                        <details class="mt-2" @if($log->level === 'slow') open @endif>
                            <summary class="small text-secondary">{{ $log->level === 'slow' ? 'Slowest / repeated queries (latest time)' : 'Stack trace (latest time)' }}</summary>
                            <pre class="el-trace mt-2">{{ $log->trace }}</pre>
                        </details>
                    @endif
                </div>
            </div>

            <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
                <div class="card-header bg-white border-0 py-3 px-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span class="fw-bold text-dark">History <span class="text-muted fw-normal small">({{ number_format($history->total()) }}{{ $companyFilter ? ' for this company' : '' }}{{ !$companyFilter && $history->total() < $log->occurrences ? ' kept of ' . number_format($log->occurrences) : '' }})</span></span>
                    @if($companyFilter)<a href="{{ route('admin.error-logs.show', $log->id) }}" class="btn btn-light border btn-sm">Show all companies</a>@endif
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle small mb-0">
                        <thead class="table-light">
                            <tr><th class="ps-4">Time</th><th>Company</th><th>User</th><th>Page / command</th></tr>
                        </thead>
                        <tbody>
                        @forelse($history as $h)
                            <tr>
                                <td class="ps-4 text-nowrap">{{ $h->occurred_at->format('d-m-Y H:i:s') }}<div class="text-muted">{{ $h->occurred_at->diffForHumans() }}</div></td>
                                <td>
                                    @if($h->company)<a href="{{ route('admin.companies.show', $h->company_id) }}" class="text-decoration-none fw-semibold">{{ $h->company->name }}</a>
                                    @elseif($h->company_id) #{{ $h->company_id }}
                                    @else <span class="text-muted">-</span>@endif
                                </td>
                                <td>{{ $h->user?->name ?? ($h->user_id ? '#' . $h->user_id : '-') }}@if($h->user?->email)<div class="text-muted">{{ $h->user->email }}</div>@endif</td>
                                <td style="word-break: break-all; min-width: 240px; max-width: 420px">
                                    @if($h->method)<span class="badge bg-light text-secondary border me-1">{{ $h->method }}</span>@endif{{ $h->url ?: '-' }}
                                    @if($h->ip)<div class="text-muted">{{ $h->ip }}</div>@endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-4">No history rows.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if($history->hasPages())
                    <div class="px-4 py-3 border-top">{{ $history->links('pagination::bootstrap-5') }}</div>
                @endif
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
                <div class="card-header bg-white border-0 py-3 px-4"><span class="fw-bold text-dark">Status</span></div>
                <div class="card-body pt-0">
                    <form action="{{ route('admin.error-logs.update', $log->id) }}" method="POST">@csrf
                        <div class="btn-group w-100 mb-3 flex-wrap" role="group" aria-label="Status">
                            @foreach(\App\Models\Support\ErrorLog::STATUSES as $val => $lbl)
                                <input type="radio" class="btn-check" name="status" id="es-{{ $val }}" value="{{ $val }}" @checked(old('status', $log->status) === $val)>
                                <label class="btn btn-outline-{{ $statusBadge[$val] }} btn-sm" for="es-{{ $val }}">{{ $lbl }}</label>
                            @endforeach
                        </div>
                        <div class="small text-muted mb-2">Resolved errors reopen by themselves if they happen again. Ignored ones keep counting but stay ignored.</div>
                        <label class="form-label small text-secondary" for="admin_note">Note (internal)</label>
                        <textarea name="admin_note" id="admin_note" rows="4" maxlength="5000" class="form-control @error('admin_note') is-invalid @enderror" placeholder="Cause / fix…">{{ old('admin_note', $log->admin_note) }}</textarea>
                        @error('status')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                        @error('admin_note')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="d-flex align-items-center gap-2 mt-3 flex-wrap">
                            <button type="submit" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1"><i class="bi bi-check2"></i> Save</button>
                            @if($log->resolved_at)
                                <span class="small text-muted">Resolved {{ $log->resolved_at->format('d-m-Y H:i') }}@if($log->resolver) by {{ $log->resolver->name }}@endif</span>
                            @elseif($log->recurred_at)
                                <span class="small" style="color:#6b21a8">Came back {{ $log->recurred_at->format('d-m-Y H:i') }}</span>
                            @endif
                        </div>
                    </form>
                </div>
            </div>

            <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
                <div class="card-header bg-white border-0 py-3 px-4"><span class="fw-bold text-dark">Companies hit</span></div>
                <div class="list-group list-group-flush small">
                    @foreach($byCompany as $c)
                        <a href="{{ route('admin.error-logs.show', [$log->id, 'company' => $c->company_id ?: null]) }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2 {{ $companyFilter && $companyFilter === (int) $c->company_id ? 'active' : '' }}">
                            <span class="text-truncate">
                                <span class="fw-semibold">{{ $c->company?->name ?? ($c->company_id ? '#' . $c->company_id : 'No company (guest / CLI)') }}</span>
                                <span class="d-block text-muted" style="font-size: .75rem">last {{ \Illuminate\Support\Carbon::parse($c->last_at)->format('d-m-Y H:i') }}</span>
                            </span>
                            <span class="badge bg-danger-subtle text-danger-emphasis flex-shrink-0">{{ number_format($c->hits) }}×</span>
                        </a>
                    @endforeach
                </div>
            </div>

            <form action="{{ route('admin.error-logs.destroy', $log->id) }}" method="POST" onsubmit="return confirm('Delete {{ $log->number }} and all its history? This cannot be undone.')">@csrf @method('DELETE')
                <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i> Delete error</button>
            </form>
        </div>
    </div>
@endsection

@push('styles')
<style>
    .el-trace { max-height: 360px; overflow: auto; background: #0f172a; color: #e2e8f0; border-radius: 8px; padding: 12px; font-size: .75rem; white-space: pre-wrap; word-break: break-all; }
</style>
@endpush

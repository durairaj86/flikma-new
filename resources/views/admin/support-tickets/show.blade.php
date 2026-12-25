@extends('admin.layouts.app')
@section('title', $ticket->number . ' ' . $ticket->title)
@section('content')
    @php
        $statusBadge = ['open' => 'danger', 'in_progress' => 'warning', 'resolved' => 'success', 'closed' => 'secondary'];
        $isIssue = $ticket->type === 'issue';
        $crispBadge = ['sent' => 'success', 'failed' => 'danger', 'skipped' => 'secondary'];
    @endphp
    <div class="mb-4">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1">
                <li class="breadcrumb-item"><a href="{{ route('admin.support-tickets.index') }}" class="text-decoration-none">Support Tickets</a></li>
                <li class="breadcrumb-item active" aria-current="page">{{ $ticket->number }}</li>
            </ol>
        </nav>
        <h4 class="fw-bold text-dark mb-1 d-flex align-items-center gap-2 flex-wrap">
            <span class="badge {{ $isIssue ? 'bg-danger-subtle text-danger-emphasis' : 'bg-primary-subtle text-primary-emphasis' }} fs-7">
                <i class="bi {{ $isIssue ? 'bi-bug' : 'bi-lightbulb' }} me-1"></i>{{ \App\Models\Support\SupportTicket::TYPES[$ticket->type] ?? $ticket->type }}
            </span>
            {{ $ticket->title }}
        </h4>
        <div class="text-muted small">{{ $ticket->number }} · raised {{ $ticket->created_at->format('d-m-Y H:i') }} ({{ $ticket->created_at->diffForHumans() }})</div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
                <div class="card-header bg-white border-0 py-3 px-4"><span class="fw-bold text-dark">Details</span></div>
                <div class="card-body pt-0"><p class="mb-0 text-dark" style="white-space: pre-line">{{ $ticket->description }}</p></div>
            </div>

            @if(count($ticket->error_details ?? []))
                <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
                    <div class="card-header bg-white border-0 py-3 px-4"><span class="fw-bold text-danger"><i class="bi bi-exclamation-triangle me-1"></i>Errors the page showed</span></div>
                    <div class="card-body pt-0">
                        <ul class="mb-0 ps-3 font-monospace small" style="word-break: break-word">
                            @foreach($ticket->error_details as $err)
                                <li class="mb-1"><strong>{{ $err['kind'] ?? 'Error' }}:</strong> {{ $err['message'] ?? '' }}
                                    @if(!empty($err['at']))<span class="text-muted">· {{ \Illuminate\Support\Carbon::parse($err['at'])->timezone(config('app.timezone'))->format('H:i:s') }}</span>@endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
                @php($images = $ticket->imagePaths())
                <div class="card-header bg-white border-0 py-3 px-4"><span class="fw-bold text-dark">Screenshot &amp; images</span> <span class="text-muted small">({{ count($images) }})</span></div>
                <div class="card-body pt-0">
                    @forelse($images as $n => $path)
                        @php($isShot = $path === $ticket->screenshot_path)
                        <div class="{{ $loop->last ? '' : 'mb-3' }}">
                            <div class="small text-muted mb-1">{{ $isShot ? 'Screenshot' : 'Image ' . ($n + ($ticket->screenshot_path ? 0 : 1)) }}</div>
                            <a href="{{ route('admin.support-tickets.screenshot', [$ticket->id, $n]) }}" target="_blank" rel="noopener" title="Open full size">
                                <img src="{{ route('admin.support-tickets.screenshot', [$ticket->id, $n]) }}" alt="{{ $isShot ? 'Screenshot' : 'Image' }} of {{ $ticket->number }}" class="img-fluid rounded-3 border" loading="lazy">
                            </a>
                        </div>
                    @empty
                        <div class="text-muted small">No screenshot or images with this ticket.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
                <div class="card-header bg-white border-0 py-3 px-4"><span class="fw-bold text-dark">Status</span></div>
                <div class="card-body pt-0">
                    <form action="{{ route('admin.support-tickets.update', $ticket->id) }}" method="POST">@csrf
                        <div class="btn-group w-100 mb-3 flex-wrap" role="group" aria-label="Status">
                            @foreach(\App\Models\Support\SupportTicket::STATUSES as $val => $lbl)
                                <input type="radio" class="btn-check" name="status" id="st-{{ $val }}" value="{{ $val }}" @checked(old('status', $ticket->status) === $val)>
                                <label class="btn btn-outline-{{ $statusBadge[$val] }} btn-sm" for="st-{{ $val }}">{{ $lbl }}</label>
                            @endforeach
                        </div>
                        <label class="form-label small text-secondary" for="reply">Reply to customer <span class="text-muted">(shown under My tickets in the app)</span></label>
                        <textarea name="reply" id="reply" rows="4" maxlength="5000" class="form-control mb-3 @error('reply') is-invalid @enderror" placeholder="What we found / fixed, or what the customer should do…">{{ old('reply', $ticket->reply) }}</textarea>
                        @error('reply')<div class="invalid-feedback mb-2">{{ $message }}</div>@enderror
                        @if($ticket->replied_at)<div class="small text-muted mt-n2 mb-3">Reply saved {{ $ticket->replied_at->format('d-m-Y H:i') }}</div>@endif
                        <label class="form-label small text-secondary" for="admin_note">Support note (internal, never shown to the customer)</label>
                        <textarea name="admin_note" id="admin_note" rows="4" maxlength="5000" class="form-control @error('admin_note') is-invalid @enderror" placeholder="What was found / done…">{{ old('admin_note', $ticket->admin_note) }}</textarea>
                        @error('status')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                        @error('admin_note')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="d-flex align-items-center gap-2 mt-3">
                            <button type="submit" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1"><i class="bi bi-check2"></i> Save</button>
                            @if($ticket->resolved_at)
                                <span class="small text-muted">{{ \App\Models\Support\SupportTicket::STATUSES[$ticket->status] ?? '' }} {{ $ticket->resolved_at->format('d-m-Y H:i') }}@if($ticket->resolver) by {{ $ticket->resolver->name }}@endif</span>
                            @endif
                        </div>
                    </form>
                </div>
            </div>

            <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
                <div class="card-header bg-white border-0 py-3 px-4"><span class="fw-bold text-dark">Raised by</span></div>
                <div class="card-body px-4 pb-4 pt-0">
                    <table class="table table-borderless align-middle mb-0 small">
                        <tbody>
                        <tr><th class="text-secondary ps-0 w-25">Company</th><td class="pe-0">
                            @if($ticket->company)<a href="{{ route('admin.companies.show', $ticket->company_id) }}" class="fw-semibold text-decoration-none">{{ $ticket->company->name }}</a>@else #{{ $ticket->company_id }} @endif
                            @if($ticket->company?->phone)<div class="text-muted">{{ $ticket->company->phone }}</div>@endif
                        </td></tr>
                        <tr><th class="text-secondary ps-0">User</th><td class="pe-0">{{ $ticket->user?->name ?? '#' . $ticket->user_id }}
                            @if($ticket->user?->email)<div><a href="mailto:{{ $ticket->user->email }}?subject={{ rawurlencode('[' . $ticket->number . '] ' . $ticket->title) }}">{{ $ticket->user->email }}</a></div>@endif
                        </td></tr>
                        <tr><th class="text-secondary ps-0">Page</th><td class="pe-0" style="word-break: break-all">
                            @if($ticket->page_title)<div class="text-dark">{{ $ticket->page_title }}</div>@endif
                            @if($ticket->page_url)<a href="{{ $ticket->page_url }}" target="_blank" rel="noopener noreferrer">{{ $ticket->page_url }}</a>@else - @endif
                        </td></tr>
                        <tr><th class="text-secondary ps-0">Browser</th><td class="pe-0 text-muted">{{ $ticket->user_agent ?: '-' }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
                <div class="card-header bg-white border-0 py-3 px-4"><span class="fw-bold text-dark">Sent to support</span></div>
                <div class="card-body px-4 pb-4 pt-0 small">
                    <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <span><i class="bi bi-envelope me-1"></i>Email</span>
                        @if($email)
                            <a href="{{ route('admin.email-queue.index', ['q' => $ticket->number]) }}" class="badge text-decoration-none bg-{{ ['sent' => 'success', 'failed' => 'danger'][$email->status] ?? 'secondary' }}-subtle text-{{ ['sent' => 'success', 'failed' => 'danger'][$email->status] ?? 'secondary' }}-emphasis">{{ ucfirst($email->status) }} · {{ $email->to }}</a>
                        @else
                            <span class="badge bg-secondary-subtle text-secondary-emphasis">Not queued</span>
                        @endif
                    </div>
                    <div class="d-flex justify-content-between align-items-center py-2">
                        <span><i class="bi bi-chat-dots me-1"></i>Crisp</span>
                        <span class="badge bg-{{ $crispBadge[$ticket->crisp_status] ?? 'secondary' }}-subtle text-{{ $crispBadge[$ticket->crisp_status] ?? 'secondary' }}-emphasis">{{ ucfirst($ticket->crisp_status ?: 'pending') }}</span>
                    </div>
                    @if($ticket->crisp_error)<div class="text-muted mb-2">{{ $ticket->crisp_error }}</div>@endif
                    @if($ticket->crisp_status !== 'sent')
                        <form action="{{ route('admin.support-tickets.crisp', $ticket->id) }}" method="POST">@csrf
                            <button type="submit" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-repeat"></i> Send to Crisp again</button>
                        </form>
                    @endif
                </div>
            </div>

            @if($others->isNotEmpty())
                <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
                    <div class="card-header bg-white border-0 py-3 px-4"><span class="fw-bold text-dark">Other tickets from this company</span></div>
                    <div class="list-group list-group-flush small">
                        @foreach($others as $o)
                            <a href="{{ route('admin.support-tickets.show', $o->id) }}" class="list-group-item list-group-item-action d-flex justify-content-between gap-2">
                                <span class="text-truncate"><span class="font-monospace text-muted">{{ $o->number }}</span> {{ $o->title }}</span>
                                <span class="badge bg-{{ $statusBadge[$o->status] ?? 'secondary' }}-subtle text-{{ $statusBadge[$o->status] ?? 'secondary' }}-emphasis flex-shrink-0">{{ \App\Models\Support\SupportTicket::STATUSES[$o->status] ?? $o->status }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            <form action="{{ route('admin.support-tickets.destroy', $ticket->id) }}" method="POST" onsubmit="return confirm('Delete {{ $ticket->number }} and its images? This cannot be undone.')">@csrf @method('DELETE')
                <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i> Delete ticket</button>
            </form>
        </div>
    </div>
@endsection

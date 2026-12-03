@extends('admin.layouts.app')
@section('title', 'System Check')
@section('content')
    @php
        $badge = [
            'ok' => ['success', 'bi-check-circle-fill', 'OK'],
            'warn' => ['warning', 'bi-exclamation-triangle-fill', 'Warning'],
            'fail' => ['danger', 'bi-x-circle-fill', 'Failed'],
            'info' => ['secondary', 'bi-info-circle-fill', 'Info'],
        ];
        $overall = $counts['fail'] ? 'fail' : ($counts['warn'] ? 'warn' : 'ok');
        $gemini = session('geminiTest');
    @endphp
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
        <div>
            <h4 class="fw-bold text-dark mb-1">System Check</h4>
            <p class="text-muted small mb-0">Scheduler, email queue, queue worker, mail reading, AI, database and server in one place. Checked {{ $ranAt->format('d-m-Y H:i:s') }}.</p>
        </div>
        <div class="d-flex gap-2">
            <form method="POST" action="{{ route('admin.system-check.gemini') }}">@csrf
                <button type="submit" class="btn btn-outline-primary btn-sm"><i class="bi bi-stars me-1"></i>Test Gemini</button>
            </form>
            <a href="{{ route('admin.system-check.index') }}" class="btn btn-primary btn-sm"><i class="bi bi-arrow-repeat me-1"></i>Check again</a>
        </div>
    </div>

    <div class="alert alert-{{ $badge[$overall][0] }} d-flex align-items-center gap-3 rounded-4 border-0 shadow-sm">
        <i class="bi {{ $badge[$overall][1] }} fs-3"></i>
        <div>
            <div class="fw-bold">
                @if($overall === 'ok') Everything is working.
                @elseif($overall === 'warn') Working, with things to look at.
                @else Something needs attention now.
                @endif
            </div>
            <div class="small">{{ $counts['ok'] }} OK &middot; {{ $counts['warn'] }} warning(s) &middot; {{ $counts['fail'] }} failed</div>
        </div>
    </div>

    @if($gemini)
        <div class="alert alert-{{ $gemini['ok'] ? 'success' : 'danger' }} rounded-4 border-0 shadow-sm small">
            <strong>Gemini test:</strong> {{ $gemini['message'] }}
        </div>
    @endif

    <div class="row g-4">
        @foreach($groups as $group)
            @php
                $worst = collect($group['checks'])->pluck('status')->contains('fail') ? 'fail' : (collect($group['checks'])->pluck('status')->contains('warn') ? 'warn' : 'ok');
            @endphp
            <div class="col-xl-6">
                <div class="card border-0 shadow-sm rounded-4 overflow-hidden h-100">
                    <div class="card-header bg-white border-0 py-3 px-4 d-flex align-items-center gap-2">
                        <i class="bi {{ $group['icon'] }} text-primary"></i>
                        <span class="fw-bold text-dark">{{ $group['title'] }}</span>
                        <span class="badge rounded-pill bg-{{ $badge[$worst][0] }}-subtle text-{{ $badge[$worst][0] }}-emphasis ms-auto">{{ $badge[$worst][2] }}</span>
                    </div>
                    <div class="card-body px-4 pt-0 pb-3">
                        @foreach($group['checks'] as $check)
                            @php [$color, $icon] = $badge[$check['status']]; @endphp
                            <div class="d-flex gap-3 py-2 {{ !$loop->last ? 'border-bottom' : '' }}">
                                <i class="bi {{ $icon }} text-{{ $color }} mt-1"></i>
                                <div class="flex-grow-1" style="min-width:0">
                                    <div class="fw-semibold small text-dark">{{ $check['label'] }}</div>
                                    @if($check['detail'])<div class="small text-muted text-break">{{ $check['detail'] }}</div>@endif
                                    @if($check['hint'])<div class="small text-{{ $check['status'] === 'fail' ? 'danger' : 'warning-emphasis' }}"><i class="bi bi-arrow-return-right me-1"></i>{{ $check['hint'] }}</div>@endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endsection

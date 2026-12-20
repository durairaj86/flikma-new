{{-- Tabs of Masters › Transport Directory: each tab is its own page; the current one is taken from the URL. --}}
@php
    $tdTabs = [
        'seaports' => ['bi-geo-alt', __('Seaports')],
        'airports' => ['bi-airplane', __('Airports')],
        'shipping-lines' => ['fas fa-ship', __('Shipping Lines')],
        'airlines' => ['fas fa-plane-departure', __('Airlines')],
    ];
    $tdCurrent = request()->segment(4);
@endphp
<div class="align-items-center flex-shrink-0">
    <div class="gap-4">
        <ul class="nav status-tabs align-items-center border-bottom m-0">
            @foreach($tdTabs as $slug => [$icon, $label])
                <li class="nav-item {{ $loop->last ? '' : 'me-2' }}">
                    <a href="{{ asset('masters/transport/directories/' . $slug) }}"
                       class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn {{ $tdCurrent === $slug ? 'active' : '' }}"
                       @if($tdCurrent === $slug) aria-current="page" @endif
                       data-turbo="false">
                        <span><i class="{{ str_starts_with($icon, 'bi-') ? 'bi ' . $icon : $icon }} me-1"></i> {{ $label }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
</div>

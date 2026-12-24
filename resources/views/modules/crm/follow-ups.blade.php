@section('page-title', __('Follow-ups'))
@section('js','crm_follow_up')
@section('hide-topbar', true)
<x-app-layout>
    <style>
        #listTabs .status-btn.active { background: rgb(13, 110, 253) !important; color: #fff !important; }
        #listTabs .status-btn.active > span:first-child > i { color: #fff !important; }
        #dataTable thead th:first-child { border-top-left-radius: 10px; }
        #dataTable thead th:last-child { border-top-right-radius: 10px; }
        .fu-overdue { color: #b91c1c; font-weight: 600; }
        /* the list keeps its buttons and badges on one line; a narrow screen scrolls sideways instead of breaking words */
        .fu-done-btn, .fu-undo-btn { white-space: nowrap; }
        /* the "Done <date time>" badge may take two lines: soft corners, not a pill, so it stays tidy */
        .fu-badge { display: inline-block; border-radius: 8px !important; line-height: 1.3; max-width: 120px; text-align: center; }
        #dataTable td { overflow-wrap: anywhere; word-break: normal; }
        #dataTable th:first-child, #dataTable td:first-child { min-width: 120px; }
        #dataTable th:nth-child(2), #dataTable td:nth-child(2) { min-width: 170px; }
        #dataTable th:nth-child(4), #dataTable td:nth-child(4) { min-width: 130px; }
        #dataTable th:nth-child(5), #dataTable td:nth-child(5) { min-width: 110px; }
        .fu-card { position: relative; display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; border-radius: 14px; padding: 16px 18px; height: 100%; overflow: hidden; border: 1px solid transparent; }
        .fu-card .fu-ico { width: 46px; height: 46px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 22px; flex: none; background: #fff; }
        .fu-card .fu-body { min-width: 0; flex: 1; }
        .fu-card .fu-lbl { font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; opacity: .85; }
        .fu-card .fu-val { font-size: 30px; font-weight: 700; line-height: 1.1; }
        .fu-card .fu-note { font-size: 12px; opacity: .8; }
        .fu-red { background: #fef2f2; border-color: #fecaca; color: #991b1b; } .fu-red .fu-ico { color: #dc2626; }
        .fu-amber { background: #fffbeb; border-color: #fde68a; color: #92400e; } .fu-amber .fu-ico { color: #d97706; }
        .fu-blue { background: #eff6ff; border-color: #bfdbfe; color: #1e40af; } .fu-blue .fu-ico { color: #2563eb; }
        .fu-green { background: #f0fdf4; border-color: #bbf7d0; color: #166534; } .fu-green .fu-ico { color: #16a34a; }
        .fu-spark { display: flex; align-items: flex-end; justify-content: space-between; gap: 3px; height: 44px; width: 100%; padding-top: 4px; border-top: 1px dashed #bfdbfe; }
        .fu-spark span { display: flex; flex-direction: column; align-items: center; justify-content: flex-end; gap: 2px; font-size: 9px; opacity: .85; }
        .fu-spark i { display: block; width: 14px; border-radius: 3px 3px 0 0; background: #3b82f6; min-height: 3px; }
        .fu-ring { position: absolute; top: 12px; right: 12px; width: 46px; height: 46px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: conic-gradient(#16a34a var(--p, 0%), #dcfce7 0); }
        .fu-ring span { width: 34px; height: 34px; border-radius: 50%; background: #f0fdf4; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 700; }
        #fuSummary > div { min-width: 0; }
        .fu-card { min-width: 0; padding: 10px 12px; gap: 8px 10px; border-radius: 12px; flex-wrap: nowrap; }
        .fu-card .fu-ico { width: 34px; height: 34px; border-radius: 9px; font-size: 17px; }
        .fu-card .fu-lbl { font-size: 10.5px; line-height: 1.2; padding-right: 30px; }
        .fu-card .fu-val { font-size: 22px; }
        .fu-card .fu-val-sm { font-size: 18px; }
        .fu-card .fu-note { font-size: 11px; line-height: 1.2; }
        .fu-card .fu-ring { top: 8px; right: 8px; width: 34px; height: 34px; }
        .fu-card .fu-ring span { width: 25px; height: 25px; font-size: 9px; }
        .fu-card .fu-spark { position: absolute; right: 10px; bottom: 8px; width: auto; height: 30px; border: 0; padding: 0; gap: 3px; }
        .fu-card .fu-spark span { flex: none; font-size: 9px; }
        .fu-card .fu-spark i { width: 8px; }
        #listTabs .status-btn:not(.active) { background: #f1f3f5; color: #495057; }
        #dataTable thead th { background-color: #f8f9fa !important; color: #6c757d; font-weight: 600; text-transform: uppercase; border-bottom: 1px solid #e9ecef; padding: .65rem .5rem; font-size: 12.5px; letter-spacing: .02em; white-space: normal; }
        #dataTable tbody td { padding: .8rem .5rem; vertical-align: top; border-bottom: 1px solid #f1f3f5; white-space: normal; word-break: break-word; }
        #dataTable thead th.fu-hl-h { background: #eef2ff !important; color: #3b4bb8; }
        #dataTable tbody td.fu-hl { background: #fafbff; }
        .fu-sub { font-size: 12px; color: #6c757d; }
        .fu-badge { font-size: 11px; border-radius: 99px; padding: 2px 8px; display: inline-block; }
        .fu-av { width: 28px; height: 28px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-weight: 600; font-size: 11px; background: #e0e7ff; color: #3730a3; flex: none; }
        .fu-table-wrap { overflow-x: auto; }
    </style>
    <main class="gmail-content bg-white px-3">
        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap pt-2 pb-0">
            <h4 class="fw-bold text-dark mb-0">@yield('page-title')</h4>
            <div class="d-flex align-items-center gap-2 ms-auto">
                <a href="/sales/pipeline" class="btn btn-outline-secondary rounded-pill px-3"><i class="bi bi-kanban me-1"></i>{{ __('Pipeline') }}</a>
                <button class="btn btn-primary rounded-pill px-4" id="new">{{ __('Log Activity') }}</button>
            </div>
        </div>
        <div class="row g-3 pt-3" id="fuSummary">
            <div class="col-6 col-xl-3"><div class="fu-card fu-red">
                <div class="fu-ico"><i class="bi bi-exclamation-triangle"></i></div>
                <div class="fu-body"><div class="fu-lbl">{{ __('Overdue') }}</div><div class="fu-val" id="sumOverdue">0</div><div class="fu-note" id="sumOldest">&nbsp;</div></div>
            </div></div>
            <div class="col-6 col-xl-3"><div class="fu-card fu-amber">
                <div class="fu-ico"><i class="bi bi-alarm"></i></div>
                <div class="fu-body"><div class="fu-lbl">{{ __('Due today') }}</div><div class="fu-val" id="sumToday">0</div><div class="fu-note">{{ __('to do before the day ends') }}</div></div>
            </div></div>
            <div class="col-6 col-xl-3"><div class="fu-card fu-blue">
                <div class="fu-ico"><i class="bi bi-calendar-week"></i></div>
                <div class="fu-body"><div class="fu-lbl">{{ __('Next 7 days') }}</div><div class="fu-val" id="sumNext7">0</div><div class="fu-note" id="sumUpcoming">&nbsp;</div></div>
                <div class="fu-spark" id="sumWeek" aria-label="{{ __('Follow-ups per day') }}"></div>
            </div></div>
            <div class="col-6 col-xl-3"><div class="fu-card fu-green">
                <div class="fu-ico"><i class="bi bi-check2-circle"></i></div>
                <div class="fu-body"><div class="fu-lbl">{{ __('Done, last 30 days') }}</div><div class="fu-val" id="sumDone">0</div><div class="fu-note" id="sumOnTime">&nbsp;</div></div>
                <div class="fu-ring" id="sumRing"><span id="sumRingText"></span></div>
            </div></div>
        </div>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 py-3">
            <ul class="nav align-items-center" id="listTabs" role="tablist" aria-label="{{ __('Follow-ups') }}">
                @foreach([
                    'overdue' => ['icon' => 'bi-exclamation-circle text-danger', 'label' => __('Overdue')],
                    'today' => ['icon' => 'bi-alarm text-warning', 'label' => __('Today')],
                    'upcoming' => ['icon' => 'bi-calendar-event text-primary', 'label' => __('Upcoming')],
                    'done' => ['icon' => 'bi-check2-circle text-success', 'label' => __('Done')],
                ] as $key => $tab)
                    <li class="nav-item me-2">
                        <button class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn {{ $key === 'overdue' ? 'active' : '' }}"
                                data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="{{ $key }}">
                            <span><i class="bi {{ $tab['icon'] }} me-1"></i> {{ $tab['label'] }} -</span>
                            <span class="status-count ms-2" id="{{ $key }}Count">0</span>
                        </button>
                    </li>
                @endforeach
            </ul>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <div id="fuFilters" class="d-flex align-items-center gap-2 flex-wrap">
                <div style="width:170px"><select id="fuOwner" class="tom-select" aria-label="{{ __('Whose follow-ups') }}">
                    <option value="mine">{{ __('My follow-ups') }}</option>
                    <option value="all">{{ __('Everyone') }}</option>
                </select></div>
                <div style="width:160px"><select id="fuType" class="tom-select" aria-label="{{ __('With') }}">
                    <option value="">{{ __('All records') }}</option>
                    @foreach(\App\Models\Crm\CrmActivity::SUBJECTS as $type => $model)
                        <option value="{{ $type }}">{{ \App\Models\Crm\CrmActivity::subjectLabel($type) }}</option>
                    @endforeach
                </select></div>
                <div style="width:190px"><select id="fuAction" class="tom-select" aria-label="{{ __('Action') }}">
                    <option value="">{{ __('All actions') }}</option>
                    @foreach(\App\Models\Crm\CrmAction::options()->where('category', \App\Models\Crm\CrmAction::PLANNED) as $a)
                        <option value="{{ $a->id }}">{{ $a->label() }}</option>
                    @endforeach
                </select></div>
                </div>
                <div class="search-box position-relative">
                    <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                    <input type="text" id="customSearch" class="form-control rounded-pill ps-5"
                           placeholder="{{ __('Search notes...') }}" aria-label="{{ __('Search notes...') }}">
                </div>
            </div>
        </div>

        <div class="border bdr-r-10 pb-3 flex-grow-1">
            <div class="fu-table-wrap">
            <table class="table align-middle custom-table mb-0" id="dataTable" data-title="{{ __('Activity') }}" data-model-size="md" data-min-height="min-height:0;">
                <thead>
                <tr>
                    <th class="ps-3 fu-hl-h">{{ __('Due') }}</th>
                    <th>{{ __('With') }}</th>
                    <th>{{ __('Action') }}</th>
                    <th>{{ __('Note') }}</th>
                    <th>{{ __('Assigned to') }}</th>
                    <th class="text-center"></th>
                    <th class="text-center pe-3">{{ __('Actions') }}</th>
                </tr>
                </thead>
                <tbody></tbody>
            </table>
            </div>
        </div>
    </main>
</x-app-layout>

{{--
    Card list of the app-style mobile site, included by each module's list.mobile.blade.php.

    $url     the module's MobileListController route (rows, status chips, optional summary card)
    $kind    'party' (avatar + balance, customers / suppliers) or 'doc' (icon + amount + status, every document)
    $icon    Bootstrap icon of a document row;  $tone  its colour pair (see .fk-tone-* in css/app-mobile-flikma.css)
    $tabs    sibling lists shown as the header tabs: [[url, label, active], ...]
    $add     label of the add button; the button is #new, so the module's own script (public/js/page-all-js) opens its create form
    $open    what a tap does: 'drawer' = the module's overview drawer (window[MODULE].list.openDrawer); a party array
             (drawer id, overview / edit / statement / full-page URL prefixes, see openParty in public/js/app-mobile.js); or a URL prefix
    $search  search placeholder;  $more  optional [url, label, sub] second button in the bottom bar
    $newAttrs  data-* attributes of the desktop list's #new button (e.g. ['data-loader-id' => 'list'])
    $rowTitle / $modalSize  the record name and form size the web's row Edit uses (data-title / data-model-size of the desktop table)
    Each row has the web's ⋮ menu (webDataTable.actions.menuCallBack): the same items, rights and handlers as the desktop list.
--}}
@php($kind = $kind ?? 'doc')
<div class="ff-bills-page fk-mob-list" x-data="fkMobileList(@js(['url' => $url, 'open' => $open ?? 'drawer']))">
    {{-- what the web's Edit (webDataTable.actions.edit) reads from the list table: the record name and the form size --}}
    <div class="d-none" data-list-meta data-title="{{ $rowTitle ?? $title }}" data-model-size="{{ $modalSize ?? 'xl' }}"></div>
    <div class="ff-bills-header">
        <span class="ff-dash-shine" aria-hidden="true"></span>
        <div class="top-row">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <button type="button" class="fk-menu-btn" @click="drawerOpen = true" aria-label="{{ __('Menu') }}"><i class="bi bi-list"></i></button>
                <div class="min-w-0">
                    <div class="shop-name text-truncate">{{ $title }}</div>
                    <div class="fk-mob-company text-truncate">{{ companyName() }}</div>
                </div>
            </div>
            @include('mobile.header-actions')
        </div>

        <template x-if="summary">
            <div class="fk-mob-summary">
                <div class="lbl" x-text="summary.label"></div>
                <div class="amt" :class="summary.class" x-text="summary.amount"></div>
            </div>
        </template>

        @if(!empty($tabs))
            <div class="ff-bills-tabs">
                @foreach($tabs as [$tabUrl, $tabLabel, $tabActive])
                    <a href="{{ url($tabUrl) }}" class="{{ $tabActive ? 'active' : '' }}">{{ $tabLabel }}</a>
                @endforeach
            </div>
        @endif
    </div>

    <div class="ff-bills-toolbar">
        <div class="box">
            <i class="bi bi-search text-muted"></i>
            <input type="search" x-model="q" @input.debounce.400ms="load(true)" placeholder="{{ $search ?? __('Search') }}" aria-label="{{ $search ?? __('Search') }}">
        </div>
        <div class="ff-party-filter">
            <select x-model="status" @change="load(true)" aria-label="{{ __('Status') }}">
                <template x-for="chip in chips" :key="chip.key">
                    <option :value="chip.key" x-text="chip.label + ' (' + chip.count + ')'" :selected="chip.key === status"></option>
                </template>
            </select>
            <i class="bi bi-chevron-down"></i>
        </div>
    </div>

    <div class="ff-bills-list">
        <template x-for="row in rows" :key="row.id">
            @if($kind === 'party')
                <div class="ff-bills-row fk-mob-row" role="button" tabindex="0" :data-id="row.id" :data-name="row.title"
                     @click="$event.target.closest('.fk-row-menu') || open(row)" @keydown.enter="$event.target.closest('.fk-row-menu') || open(row)">
                    <div class="icon-circle fk-avatar" x-text="row.initials"></div>
                    <div class="main">
                        <div class="party" x-text="row.title"></div>
                        <div class="date" x-text="[row.no, row.sub].filter(Boolean).join(' · ')"></div>
                    </div>
                    <div class="amount-col">
                        <div class="amt" :class="row.amount_class" x-text="row.amount"></div>
                        <div class="status" :class="'fk-' + row.status_class" x-text="row.amount_label || row.status"></div>
                    </div>
                    {{-- the web's row menu: same items, same rights (CheckModulePermission marks the ones this user may not use) --}}
                    <div class="dropdown fk-row-menu">
                        <button type="button" class="btn fk-dots" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"
                                aria-label="{{ __('Options') }}" @click="menu($event)"><i class="bi bi-three-dots-vertical"></i></button>
                        <ul class="dropdown-menu dropdown-menu-end"></ul>
                    </div>
                </div>
            @else
                <div class="ff-bills-row fk-mob-row" role="button" tabindex="0" :data-id="row.id" :data-name="row.no"
                     @click="$event.target.closest('.fk-row-menu') || open(row)" @keydown.enter="$event.target.closest('.fk-row-menu') || open(row)">
                    <div class="icon-circle fk-tone-{{ $tone ?? 'blue' }}"><i class="bi {{ $icon ?? 'bi-file-earmark-text' }}"></i></div>
                    <div class="main">
                        <div class="party" x-text="row.no"></div>
                        <div class="fk-mob-title" x-text="row.title"></div>
                        <div class="date" x-show="row.sub || row.meta" x-text="[row.sub, row.meta].filter(Boolean).join(' · ')"></div>
                        <div class="date" x-show="row.date" x-text="row.date"></div>
                    </div>
                    <div class="amount-col">
                        <div class="amt" :class="row.amount_class" x-show="row.amount" x-text="row.amount"></div>
                        <div class="status" :class="'fk-' + row.status_class" x-text="row.status"></div>
                        <div class="bal" :class="'fk-' + row.note_class" x-show="row.note" x-text="row.note"></div>
                    </div>
                    {{-- the web's row menu: same items, same rights (CheckModulePermission marks the ones this user may not use) --}}
                    <div class="dropdown fk-row-menu">
                        <button type="button" class="btn fk-dots" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"
                                aria-label="{{ __('Options') }}" @click="menu($event)"><i class="bi bi-three-dots-vertical"></i></button>
                        <ul class="dropdown-menu dropdown-menu-end"></ul>
                    </div>
                </div>
            @endif
        </template>

        <div class="ff-bills-empty" x-show="!loading && !rows.length" x-cloak>
            <i class="bi bi-inbox display-4 d-block mb-2 opacity-25"></i>
            <p class="text-muted">{{ __('Nothing found.') }}</p>
        </div>
        <div class="text-center py-3" x-show="loading" x-cloak>
            <span class="spinner-border spinner-border-sm text-secondary" role="status"></span>
        </div>
        <div x-ref="more" class="fk-mob-more"></div>
    </div>

    <div style="height: 80px;"></div>

    <div class="ff-bills-bottombar">
        @if(!empty($more))
            <a href="{{ url($more[0]) }}" class="btn-more">{{ $more[1] }}<span class="sub">{{ $more[2] ?? '' }}</span></a>
        @endif
        {{-- the same data-* the desktop list's #new carries (invoices: data-loader-id="list" = not from a job) --}}
        <button type="button" id="new" class="btn-add border-0" @foreach($newAttrs ?? [] as $attr => $value) {{ $attr }}="{{ $value }}" @endforeach><i class="bi bi-plus-lg"></i> {{ $add }}</button>
    </div>
</div>

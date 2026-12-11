{{-- lineAccounts: a document line's account (invoice, note, expense, a description's default): hides what the save refuses
     (cash / bank, receivable, payable, VAT and group accounts; Controller::assertLineAccounts) --}}
@php
    if (!empty($lineAccounts)) {
        $blockedIds = \App\Models\Finance\Account\Account::blockedOnDocumentLines();
        $subAccounts = $subAccounts->reject(fn ($a) => !(int) $a->is_last || in_array((int) $a->id, $blockedIds, true));
    }
@endphp
<select name="{{ $name ?? 'account[]' }}" class="tom-select" data-live-search="true" required
        placeholder="{{ __('Search Account') }}" data-dropdown-width="{{ $dropdownWidth ?? '340' }}" data-dropdown-parent="{{ $dropdownParent ?? '' }}">
    <option value="">{{ __('Select Account') }}</option>

    @foreach($parentAccount as $parent)
        @php
            // Get all sub-accounts belonging to this parent
            $children = $subAccounts->where('parent_id', $parent->id);
        @endphp

        @if($children->count() > 0)
            <optgroup label="{{ $parent->name }} ({{ $parent->code }})">
                @foreach($children as $child)
                    <option value="{{ $child->id }}" data-type="{{ $child->type }}" data-subtext="{{ __('Code') }}: {{ $child->code }}" @selected($child->id == ($value ?? null))>
                        {{ $child->name }}
                    </option>
                @endforeach
            </optgroup>
        @endif
    @endforeach

    {{-- Handle accounts that have no parent (Miscellaneous) --}}
    @php
        $orphans = $subAccounts->whereNull('parent_id');
    @endphp
    @if($orphans->count() > 0)
        <optgroup label="Other">
            @foreach($orphans as $orphan)
                <option value="{{ $orphan->id }}" data-type="{{ $orphan->type }}" data-subtext="{{ __('Code') }}: {{ $orphan->code }}" @selected($orphan->id == ($value ?? null))>
                    {{ $orphan->name }}
                </option>
            @endforeach
        </optgroup>
    @endif
</select>

{{-- The email behind a carrier rate, in the linked sub drawer. Needs: $rate, $head (lines), $body. --}}
<div class="small">
    <div class="mb-3 pb-2 border-bottom">
        @foreach($head as $line)<div class="text-muted text-break">{{ $line }}</div>@endforeach
    </div>
    <div class="text-break" style="white-space:pre-wrap;">{{ $body }}</div>
</div>

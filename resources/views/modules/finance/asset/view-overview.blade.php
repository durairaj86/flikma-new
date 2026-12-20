@extends('includes.print-header')
@section('print-content')

    <div class="quotation-wrapper">

        <!-- Action Buttons -->
        <div class="d-flex justify-content-end align-items-center gap-2 mb-3 no-print">
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="ASSET.printPreview('{{ $asset->id }}')">
                <i class="bi bi-printer me-1"></i> {{ __('Print') }}
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="ASSET.downloadPDF('{{ $asset->id }}')">
                <i class="bi bi-file-earmark-pdf me-1"></i> {{ __('Download PDF') }}
            </button>
        </div>

        @include('modules.finance.asset.asset-details')
    </div>
@endsection

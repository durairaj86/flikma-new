<?php

return [
    // Finance redesign (docs/finance-ledger-design.md): the statutory reports read the finance_ledgers view.
    // Set FINANCE_REPORTS_USE_LEDGER=false in .env to fall back to the previous per-table queries.
    'reports' => [
        'use_ledger' => env('FINANCE_REPORTS_USE_LEDGER', true),
        // Job Balance and Provisional Report: 'ledger' = actual income / cost from the books (VAT excluded), 'documents' = the earlier invoice totals (VAT and drafts included)
        'job_basis' => env('FINANCE_JOB_REPORTS_BASIS', 'ledger'),
    ],
];

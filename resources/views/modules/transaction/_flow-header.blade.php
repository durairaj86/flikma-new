{{-- Form header of an advance / refund: grey as every form, with the bottom border and the Save buttons (#show-buttons, filled
     by startup.js) normal; the bottom border is the colour of which way the money goes: out = warning, in = success. A payment /
     collection against invoices (info) keeps the plain header. Pass $flowTone. --}}
<style>
    .flow-head.flow-warning { --flow: var(--bs-warning); --flow-text: #000; --flow-emphasis: var(--bs-warning-text-emphasis); }
    .flow-head.flow-success { --flow: var(--bs-success); --flow-text: #fff; --flow-emphasis: var(--bs-success-text-emphasis); }
    .flow-head:is(.flow-warning, .flow-success) { border-bottom: 3px solid var(--flow) !important; }
    /* the Save buttons are the app's usual ones (violet main action, quiet outline for the draft); only the bottom border says which way the money goes */
    .flow-head #modalSaveApproveBtn { background: var(--bs-primary); border-color: var(--bs-primary); color: #fff; border-radius: 8px; }
    .flow-head #modalSaveApproveBtn:hover { filter: brightness(.92); }
</style>

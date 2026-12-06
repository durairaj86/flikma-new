/* After login: a window that tells the user about agent rates (read from emails) that wait for confirmation, e.g.
   "You received 3 agent rates for 2 enquiries". The server answers once per login session; users without the Enquiry
   right get a 403, which is ignored. Texts come from the server (translated there). */
(function () {
    if (window.top !== window || !window.jQuery || !window.bootstrap) return;
    const esc = v => $('<div>').text(v == null ? '' : v).html();

    $(function () {
        $.ajax({url: '/sales/enquiry/new-rates', type: 'GET', global: false}).done(function (d) {
            if (!d || !d.count) return;

            const rows = d.lines.map(l => `
                <div class="d-flex align-items-center justify-content-between gap-3 py-2 border-bottom">
                    <div class="min-w-0">
                        <div class="fw-semibold">${esc(l.no)} <span class="text-muted fw-normal">${esc(l.customer || '')}</span></div>
                        <div class="small text-muted">${esc(l.text)} &middot; ${esc(l.lowest)}</div>
                    </div>
                    <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 flex-shrink-0 ar-review" data-id="${esc(l.id)}" data-no="${esc(l.no)}">${esc(d.review)}</button>
                </div>`).join('');

            const $m = $(`
                <div class="modal fade" id="agentRatesModal" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title"><i class="bi bi-envelope-paper text-warning me-2"></i>${esc(d.title)}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <p class="fs-6 mb-1">${esc(d.message)}</p>
                                <p class="small text-muted mb-2">${esc(d.hint)}</p>
                                ${rows}
                            </div>
                            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">${esc(d.later)}</button></div>
                        </div>
                    </div>
                </div>`).appendTo('body');

            $m.on('click', '.ar-review', function () {
                const id = $(this).data('id'), no = String($(this).data('no') || '');
                // already on the enquiry list: open its Carrier rates tab here; else go to the list, which opens it (?open=)
                if (location.pathname.replace(/\/+$/, '') === '/sales/enquiries' && typeof ENQUIRY !== 'undefined' && ENQUIRY.list && ENQUIRY.list.openDrawer) {
                    bootstrap.Modal.getInstance($m[0]).hide();
                    ENQUIRY.list.openDrawer(id, no, 'rates');
                } else {
                    location.href = '/sales/enquiries?open=' + encodeURIComponent(id) + '&tab=rates';
                }
            });
            $m.on('shown.bs.modal', () => $m.find('.ar-review').first().trigger('focus'));
            $m.on('hidden.bs.modal', () => $m.remove());
            bootstrap.Modal.getOrCreateInstance($m[0]).show();
        });
    });
})();

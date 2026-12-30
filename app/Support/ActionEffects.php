<?php

namespace App\Support;

/**
 * What an action really does, said before it is done: the confirm dialogs of status changes, approvals, cancels and deletes show
 * these points (startup.js actionEffects(), changeCustomerStatus(), deleteRecord(), the collection / payment / voucher approvals).
 * Each entry: p = the action's path as a JS regex (no leading slash), m = HTTP method (default POST), title, points (what happens),
 * undo (how to take it back, or that it cannot be), reason (the dialog asks why), tone / button for the dialog.
 * Keep the points to what the code really does; when an action changes, change its points here too.
 */
class ActionEffects
{
    public static function all(): array
    {
        $inactive = fn (string $what) => [
            'title' => __('Make this :what inactive?', ['what' => $what]),
            'points' => [
                __('It is no longer offered in the dropdowns of new documents.'),
                __('Documents that already use it keep it, unchanged.'),
                __('Nothing is deleted.'),
            ],
            'undo' => __('Make it active again at any time from the same menu.'),
            'tone' => 'warning', 'button' => __('Make inactive'),
        ];
        $active = fn (string $what) => [
            'title' => __('Make this :what active?', ['what' => $what]),
            'points' => [__('It is offered again in the dropdowns of new documents.')],
            'tone' => 'success', 'button' => __('Make active'),
        ];

        $list = [
            // ── customers / suppliers ──
            ['p' => 'customers?/\d+/status/4$', 'title' => __('Block this customer?'), 'reason' => true, 'tone' => 'danger', 'button' => __('Block customer'), 'points' => [
                __('No new enquiry, quotation, job or invoice can be made for this customer; draft invoices made before cannot be approved either.'),
                __('The customer is no longer listed in the customer dropdowns.'),
                __('Collections and credit notes still work, so you can receive what they owe.'),
                __('Existing documents, jobs and the statement stay as they are; the customer stays on the aging report.'),
                __('The reason you give is saved with the customer.'),
            ], 'undo' => __('You can unblock the customer at any time from the same menu.')],
            ['p' => 'customers?/\d+/status/3$', 'title' => __('Unblock this customer?'), 'tone' => 'success', 'button' => __('Unblock customer'), 'points' => [
                __('The customer is listed again in the customer dropdowns.'),
                __('New enquiries, quotations, jobs and invoices can be made for them again.'),
                __('The block reason is cleared.'),
            ]],
            ['p' => 'suppliers?/\d+/status/2$', 'title' => __('Block this supplier?'), 'reason' => true, 'tone' => 'danger', 'button' => __('Block supplier'), 'points' => [
                __('No new supplier invoice (bill) can be entered for this supplier; draft bills made before cannot be approved either.'),
                __('The supplier is no longer listed in the supplier dropdowns.'),
                __('Payments and debit notes still work, so you can settle what you owe.'),
                __('Existing bills and the statement stay as they are; the supplier stays on the aging report.'),
                __('The reason you give is saved with the supplier.'),
            ], 'undo' => __('You can unblock the supplier at any time from the same menu.')],
            ['p' => 'suppliers?/\d+/status/1$', 'title' => __('Unblock this supplier?'), 'tone' => 'success', 'button' => __('Unblock supplier'), 'points' => [
                __('The supplier is listed again in the supplier dropdowns.'),
                __('New bills can be entered for them again.'),
                __('The block reason is cleared.'),
            ]],

            // ── customer invoice ──
            ['p' => 'invoice/customer/\d+/status/3$', 'title' => __('Approve this invoice?'), 'tone' => 'primary', 'button' => __('Approve'), 'points' => [
                __('It gets its final invoice number.'),
                __('It is posted to the accounts: the customer owes the total (receivable), income and output VAT are recorded.'),
                __('It shows on the customer statement, the aging and the VAT return.'),
                __('The credit limit is checked first (Settings › Finance).'),
                __('When ZATCA is registered it is sent to ZATCA.'),
                __('After approval it can no longer be edited: correct it with a credit note, or cancel it.'),
            ]],
            ['p' => 'invoice/customer/\d+/status/5$', 'title' => __('Cancel this invoice?'), 'tone' => 'danger', 'button' => __('Cancel invoice'), 'points' => [
                __('Its entries are taken out of the accounts; the customer no longer owes it.'),
                __('It is refused while a collection or credit note settles it: move those back to draft first.'),
                __('The invoice and its number stay, marked Cancelled.'),
            ]],
            ['p' => 'invoice/customer/\d+/status/1$', 'title' => __('Move this invoice back to draft?'), 'tone' => 'warning', 'button' => __('Move to draft'), 'points' => [
                __('Its entries are taken out of the accounts until it is approved again.'),
                __('It can be edited again.'),
                __('It is refused while a collection or credit note settles it.'),
            ]],

            // ── supplier invoice (bill) ──
            ['p' => 'invoice/supplier/\d+/status/3$', 'title' => __('Approve this supplier invoice?'), 'tone' => 'primary', 'button' => __('Approve'), 'points' => [
                __('It is posted to the accounts: you owe the supplier the total (payable), the cost and input VAT are recorded.'),
                __('It shows on the supplier statement, the aging, the job cost and the VAT return.'),
                __('After approval it can no longer be edited: correct it with a debit note, or cancel it.'),
            ]],
            ['p' => 'invoice/supplier/\d+/status/5$', 'title' => __('Cancel this supplier invoice?'), 'tone' => 'danger', 'button' => __('Cancel invoice'), 'points' => [
                __('Its entries are taken out of the accounts; you no longer owe it.'),
                __('It is refused while a payment or debit note settles it, or it is billed on a customer invoice.'),
            ]],
            ['p' => 'invoice/supplier/\d+/status/1$', 'title' => __('Move this supplier invoice back to draft?'), 'tone' => 'warning', 'button' => __('Move to draft'), 'points' => [
                __('Its entries are taken out of the accounts until it is approved again.'),
                __('It can be edited again.'),
            ]],

            // ── proforma ──
            ['p' => 'invoice/proforma/\d+/status/3$', 'title' => __('Approve this proforma invoice?'), 'tone' => 'primary', 'button' => __('Approve'), 'points' => [
                __('A proforma is an offer of the amount: it is not posted to the accounts and the customer does not owe it yet.'),
                __('It can then be turned into a tax invoice.'),
            ]],

            // ── credit / debit notes ──
            ['p' => 'adjustment/credit-note/\d+/status/2$', 'title' => __('Approve this credit note?'), 'tone' => 'primary', 'button' => __('Approve'), 'points' => [
                __('It gets its final number and is posted: income and output VAT go down, the customer owes less.'),
                __('It settles the invoice it is for; anything above what the invoice still owes becomes customer credit, which a later collection can use.'),
                __('When ZATCA is registered it is sent to ZATCA.'),
            ]],
            ['p' => 'adjustment/credit-note/\d+/status/(1|3)$', 'title' => __('Take this credit note back?'), 'tone' => 'warning', 'points' => [
                __('Its entries are taken out of the accounts: the invoice owes that amount again.'),
                __('Refused when its customer credit was already used on a collection: undo that collection first.'),
            ]],
            ['p' => 'adjustment/debit-note/\d+/status/2$', 'title' => __('Approve this debit note?'), 'tone' => 'primary', 'button' => __('Approve'), 'points' => [
                __('It is posted: the cost and input VAT go down, you owe the supplier less.'),
                __('It settles the supplier invoice it is for.'),
            ]],
            ['p' => 'adjustment/debit-note/\d+/status/(1|3)$', 'title' => __('Take this debit note back?'), 'tone' => 'warning', 'points' => [
                __('Its entries are taken out of the accounts: the supplier invoice is owed again by that amount.'),
            ]],
            ['p' => 'adjustment/customer-debit-note/\d+/status/2$', 'title' => __('Approve this debit note?'), 'tone' => 'primary', 'button' => __('Approve'), 'points' => [
                __('It is posted: the customer owes more, income and output VAT go up.'),
                __('It shows on the customer statement and the aging.'),
            ]],
            ['p' => 'adjustment/customer-debit-note/\d+/status/(1|3)$', 'title' => __('Take this debit note back?'), 'tone' => 'warning', 'points' => [
                __('Its entries are taken out of the accounts: the customer no longer owes that amount.'),
            ]],

            // ── expense ──
            ['p' => 'finance/expense/\d+/status/2$', 'title' => __('Approve this expense?'), 'tone' => 'primary', 'button' => __('Approve'), 'points' => [
                __('It is posted: the expense and input VAT are recorded and the money leaves the chosen cash / bank account.'),
                __('It shows on the profit & loss, the bank ledger and the VAT return.'),
            ]],
            ['p' => 'finance/expense/\d+/status/(1|3)$', 'title' => __('Take this expense back?'), 'tone' => 'warning', 'points' => [
                __('Its entries are taken out of the accounts: the expense and the bank movement disappear.'),
            ]],

            // ── collections / payments ──
            ['p' => 'transaction/collections/\d+/status/2$', 'title' => __('Approve this collection?'), 'tone' => 'primary', 'button' => __('Approve'), 'points' => [
                __('It is posted: the money comes into the chosen bank / cash account and the customer owes less.'),
                __('The invoices on it are marked paid by those amounts; customer credit chosen on it is used.'),
                __('Anything received above the invoices is kept as an advance for the customer.'),
            ]],
            ['p' => 'transaction/collections/\d+/status/(1|3)$', 'title' => __('Take this collection back?'), 'tone' => 'warning', 'points' => [
                __('Its entries are taken out of the accounts: the bank receipt disappears and its invoices are open again.'),
                __('Refused when the advance it gave was already used or refunded.'),
            ]],
            ['p' => 'transaction/payments/\d+/status/2$', 'title' => __('Approve this payment?'), 'tone' => 'primary', 'button' => __('Approve'), 'points' => [
                __('It is posted: the money leaves the chosen bank / cash account and you owe the supplier less.'),
                __('The supplier invoices on it are marked paid by those amounts.'),
                __('Anything paid above the invoices is kept as an advance with the supplier.'),
            ]],
            ['p' => 'transaction/payments/\d+/status/(1|3)$', 'title' => __('Take this payment back?'), 'tone' => 'warning', 'points' => [
                __('Its entries are taken out of the accounts: the bank payment disappears and its supplier invoices are open again.'),
                __('Refused when the advance it gave was already used or refunded.'),
            ]],

            // ── vouchers ──
            ['p' => 'finance/(journal|transfer)-vouchers/\d+/status/\d+$', 'title' => __('Change this voucher?'), 'tone' => 'primary', 'points' => [
                __('Approving posts its lines to the accounts exactly as entered; moving it back to draft or cancelling takes them out again.'),
            ]],

            // ── sales ──
            ['p' => 'sales/enquiry/carrier-rate/\d+/reread$', 'title' => __('Read this email again?'), 'tone' => 'primary', 'button' => __('Read again'), 'points' => [
                __('The AI reads the agent\'s email once more (this uses AI tokens).'),
                __('Every offer in it that is not here yet (another airline, routing ...) is added as a new rate waiting for your confirmation.'),
                __('Rates already here keep their prices; a pending one is renamed with its airline when the email has several offers.'),
                __('A pending rate whose per-kg prices were saved without the weight gets the right quantities.'),
                __('A pending rate that added several offers together into one is removed and replaced by one rate per offer.'),
            ], 'undo' => __('Delete any added rate you do not want.')],
            ['p' => 'sales/enquiry/\d+/status/2$', 'title' => __('Confirm this enquiry?'), 'tone' => 'primary', 'button' => __('Confirm'), 'points' => [
                __('It is accepted for pricing and can then be converted to a quotation.'),
            ]],
            ['p' => 'sales/enquiry/\d+/status/4$', 'title' => __('Cancel this enquiry?'), 'tone' => 'danger', 'points' => [
                __('It moves to Cancelled and counts as a lost deal in the CRM reports (you are asked why).'),
            ]],
            ['p' => 'sales/quotation/\d+/status/2$', 'title' => __('Mark this quotation as accepted?'), 'tone' => 'primary', 'points' => [
                __('It counts as won in the CRM and can then be converted to a job.'),
            ]],
            ['p' => 'sales/quotation/\d+/status/3$', 'title' => __('Cancel this quotation?'), 'tone' => 'danger', 'points' => [
                __('It moves to Cancelled and counts as a lost deal in the CRM reports (you are asked why).'),
            ]],
            ['p' => 'sales/quotation/\d+/status/5$', 'title' => __('Convert this quotation to a job?'), 'tone' => 'primary', 'points' => [
                __('A job is created from it with its customer, route and cargo.'),
                __('The quotation is locked as Converted.'),
            ]],

            // ── jobs ──
            ['p' => 'operation/job/\d+/status/2$', 'title' => __('Mark this job as completed?'), 'tone' => 'primary', 'points' => [
                __('The job is closed as done and shown as Completed on the job list and reports.'),
            ]],
            ['p' => 'operation/job/\d+/status/3$', 'title' => __('Cancel this job?'), 'tone' => 'danger', 'points' => [
                __('The job moves to Cancelled and leaves the running jobs.'),
                __('Its invoices and bills are not touched: cancel them separately if needed.'),
            ]],

            // ── accounts ──
            ['p' => 'finance/accounts/\d+/status/(false|0)$', 'title' => __('Make this account inactive?'), 'tone' => 'warning', 'points' => [
                __('It is no longer offered for new entries.'),
                __('Entries already posted to it stay in the reports and balances.'),
            ]],

            // ── deletes ──
            ['p' => '^(customer|customers)/\d+$', 'm' => 'DELETE', 'title' => __('Delete this customer?'), 'points' => [
                __('Only possible while no document (enquiry, quotation, job, invoice, collection ...) uses the customer.'),
                __('Use Block instead to stop new business but keep the history.'),
            ], 'undo' => __('This cannot be undone.')],
            ['p' => '^(supplier|suppliers)/\d+$', 'm' => 'DELETE', 'title' => __('Delete this supplier?'), 'points' => [
                __('Only possible while no document (bill, payment, job cost ...) uses the supplier.'),
                __('Use Block instead to stop new bills but keep the history.'),
            ], 'undo' => __('This cannot be undone.')],
        ];

        // master lists: inactive / active
        foreach ([
            'masters/unit' => __('unit'), 'masters/department' => __('department'), 'masters/lost-reason' => __('lost reason'),
            'masters/description' => __('charge description'), 'masters/hs-tariff' => __('HS code'), 'masters/crm-action' => __('CRM action'),
            'masters/salesperson' => __('salesperson'), 'sales/agent' => __('agent'), 'sales/rate-sheet' => __('rate sheet'),
        ] as $path => $what) {
            $list[] = ['p' => preg_quote($path, '/') . '/\d+/status/(0|false|inactive)$'] + $inactive($what);
            $list[] = ['p' => preg_quote($path, '/') . '/\d+/status/(1|true|active)$'] + $active($what);
        }
        $list[] = ['p' => 'masters/user/\d+/status/terminated$', 'title' => __('Deactivate this user?'), 'tone' => 'danger', 'button' => __('Deactivate'), 'points' => [
            __('The user can no longer sign in.'),
            __('What they entered stays, with their name on it.'),
        ], 'undo' => __('You can activate the user again later.')];
        $list[] = ['p' => 'masters/user/\d+/status/active$', 'title' => __('Activate this user?'), 'tone' => 'success', 'points' => [
            __('The user can sign in again with their rights.'),
        ]];

        return $list;
    }
}

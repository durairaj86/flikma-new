@extends('website.layout')

@section('title', 'Documentation — Guides for Every Flikma Module')
@section('meta_description', 'Flikma documentation: step-by-step guides for CRM, enquiries and quotations, jobs, bookings and bills of lading, invoicing and collections, AI bill and receipt scanning, ZATCA Phase 2 onboarding, payroll and reports.')
@section('meta_keywords', 'Flikma documentation, freight forwarding software help, ZATCA onboarding guide, logistics ERP user guide, AI document scanning guide, freight software tutorial')

@section('content')

    @php
        /* Every guide on this page. Each one is written from the software itself: menu paths are the labels in the app's
           sidebar, and every step is something the screen really does. When a module changes, change its guide here.
           'path' = where to find it in the app, 'video' = a walkthrough in public/videos (file name without .mp4). */
        $groups = [
            'Getting Started' => [
                ['id' => 'overview',   'icon' => 'bi-speedometer2', 'title' => 'System Overview'],
                ['id' => 'workflow',   'icon' => 'bi-diagram-3',    'title' => 'The Freight Workflow'],
                ['id' => 'navigation', 'icon' => 'bi-keyboard',     'title' => 'Dashboard, Menu &amp; Keyboard', 'color' => 'rgba(11,23,54,.07)', 'ink' => 'var(--navy)',
                    'path' => 'Dashboard',
                    'intro' => 'Flikma is built to be used from the keyboard. Every list and form answers the same shortcuts, and the whole interface is available in English and Arabic.',
                    'steps' => [
                        '<strong>Arrange your dashboard</strong> &mdash; add, remove and resize widgets for sales, CRM, invoices, customers, finance, operations (ETA/ETD, ATA/ATD, job status) and HR (payroll, attendance, punching).',
                        '<strong>Find any page</strong> &mdash; type in <em>Search menu</em> at the top of the sidebar, or press <kbd>Alt+G</kbd> (or <kbd>Ctrl+K</kbd>) to jump to any page by name.',
                        '<strong>Work in lists</strong> &mdash; <kbd>Alt+N</kbd> new record, <kbd>Alt+F</kbd> or <kbd>/</kbd> search, <kbd>&uarr;</kbd>/<kbd>&darr;</kbd> move between rows, <kbd>Enter</kbd> opens the row&rsquo;s action menu.',
                        '<strong>Work in forms</strong> &mdash; <kbd>Enter</kbd> moves to the next field, <kbd>Tab</kbd> accepts the highlighted dropdown match, <kbd>Alt+A</kbd> / <kbd>Alt+R</kbd> add or remove a line, <kbd>F3</kbd> / <kbd>Shift+F3</kbd> switch tabs, <kbd>Alt+S</kbd> saves, <kbd>Esc</kbd> closes.',
                        '<strong>See every shortcut</strong> with <kbd>F1</kbd>, <kbd>Ctrl+/</kbd> or <kbd>?</kbd>.',
                        '<strong>Switch language</strong> between English and Arabic from the top bar; the sidebar has its own colour themes.',
                    ],
                ],
            ],
            'Sales &amp; CRM' => [
                ['id' => 'customers', 'icon' => 'bi-people', 'title' => 'Customers, Prospects &amp; Suppliers', 'color' => 'rgba(58,107,255,.09)', 'ink' => 'var(--blue)',
                    'path' => 'Customers &rsaquo; Customer List &nbsp;·&nbsp; Suppliers / Agents &rsaquo; Supplier List',
                    'intro' => 'Every party carries the data that drives the documents made for it: language, currency, credit terms and tax registration.',
                    'steps' => [
                        '<strong>Create the customer</strong> with its English and Arabic name, address and city, contact person, salesman, default port, preferred shipping method and rank.',
                        '<strong>Choose the Business Type</strong> &mdash; <em>Registered</em> makes the VAT number mandatory and the customer receives standard tax invoices (cleared by ZATCA); <em>Unregistered</em> customers receive simplified invoices (reported).',
                        '<strong>Set the credit settings</strong> &mdash; default currency, payment terms, credit limit and credit days. The currency locks once the customer has finance entries, unless <em>Allow other currencies</em> is switched on for that party.',
                        '<strong>Attach documents</strong> such as a trade licence (2 MB per file) on the Documents tab.',
                        '<strong>Import existing parties</strong> from Excel or CSV: upload, match each field to a column of your file, preview every row (new / exists / invalid), then confirm the import.',
                        '<strong>Keep prospects separate</strong> under Customers &rsaquo; Prospect until they buy. A prospect becomes a customer when its first quotation is saved.',
                        '<strong>Open the customer</strong> to see its Activity timeline: follow-ups, enquiries, quotations, jobs, invoices and collections in one list. From the General tab you can invite the customer to the customer portal.',
                    ],
                    'tip' => 'Business Type, not the presence of a VAT number, decides the ZATCA invoice type. Check it before the first invoice: a registered buyer set to Unregistered gets the wrong invoice type.',
                ],
                ['id' => 'crm', 'icon' => 'bi-funnel', 'title' => 'CRM: Pipeline &amp; Follow-ups', 'color' => 'rgba(124,58,237,.09)', 'ink' => 'var(--violet)',
                    'path' => 'Sales &rsaquo; CRM Dashboard / Pipeline / Follow-ups / Customer Tracker',
                    'intro' => 'The CRM is built from your real documents. Nobody moves cards by hand: a prospect, enquiry or quotation sits in the stage its status puts it in.',
                    'steps' => [
                        '<strong>Pipeline</strong> &mdash; open prospects, enquiries, pending quotations, won and lost deals. A salesman sees only his own deals; managers see all salesmen.',
                        '<strong>Log an activity</strong> (call, visit, email and the other CRM Actions) on a prospect, customer, enquiry or quotation, and use <em>Plan the next step</em> to create the follow-up in the same form.',
                        '<strong>Follow-ups</strong> lists what is due. Each user gets one reminder email a day for their open follow-ups.',
                        '<strong>Many activities log themselves</strong>: RFQ received, quote sent or re-quoted, confirmed, job running and done, invoice issued, payment received, and lost or cancelled.',
                        '<strong>Customer Tracker</strong> gives one line per customer and prospect, with a score (touches + RFQs + jobs), suggested rank, last and next action and stale flags. Export it to Excel.',
                        '<strong>CRM Dashboard</strong> summarises activities, RFQs, quotes and confirmations for a date and salesperson, with weekly and monthly trends, and exports in the same layout.',
                        '<strong>Losing a deal asks for a reason</strong> &mdash; cancelling a quotation or enquiry, or marking a prospect lost, requires a Lost Reason.',
                    ],
                    'tip' => 'Ranks, stale days and score points are set in Settings &rsaquo; CRM Settings; the action list and lost reasons are in Masters (CRM Actions, Lost Reasons).',
                ],
                ['id' => 'enquiries', 'icon' => 'bi-envelope-paper', 'title' => 'Enquiries &amp; Carrier Rates', 'color' => 'rgba(58,107,255,.09)', 'ink' => 'var(--blue)',
                    'path' => 'Sales &rsaquo; Enquiries &nbsp;·&nbsp; Sales &rsaquo; Agents',
                    'intro' => 'An enquiry is the customer&rsquo;s request before you price it. Flikma can also create it from the email itself.',
                    'steps' => [
                        '<strong>Log the enquiry</strong> with the customer, mode, route, cargo and the pricing executive handling it.',
                        '<strong>Or let email create it</strong> &mdash; with Auto Mail Detect connected (Settings &rsaquo; Auto Mail Detect), a new enquiry email becomes an enquiry in Pending, marked <em>Auto generated enquiry</em>. Nothing is approved automatically.',
                        '<strong>Ask agents for rates</strong> &mdash; the enquiry&rsquo;s <em>Send Email</em> action lets you pick agents from Sales &rsaquo; Agents (or type any address) and sends one email per agent, with your signature if ticked.',
                        '<strong>Collect the rates</strong> on the enquiry&rsquo;s carrier rates tab. Agent replies that arrive in the connected mailbox are read and added; an unknown sender becomes an agent marked <em>To review</em>.',
                        '<strong>Compare with Best rate</strong> &mdash; confirmed, unexpired rates are scored on price, transit days, agent trust and service ratings, past wins and AI confidence. <em>Use this rate</em> selects it.',
                        '<strong>Make the quotation</strong> from the enquiry, so the customer and route carry across.',
                    ],
                ],
                ['id' => 'quotation', 'icon' => 'bi-file-earmark-text', 'title' => 'Quotations', 'color' => 'rgba(58,107,255,.09)', 'ink' => 'var(--blue)',
                    'path' => 'Sales &rsaquo; Quotations',
                    'intro' => 'A quotation can offer one route or several carrier options side by side, and the customer can accept it online.',
                    'steps' => [
                        '<strong>Fill the route and cargo</strong> &mdash; mode, POL, POD, place of receipt and delivery, final destination, Incoterm, containers and packages.',
                        '<strong>Add carrier options</strong> (Option 1, 2 &hellip;) with carrier, transit time, free time, ETD and routing. Charges belong to all options or to one option.',
                        '<strong>Enter charges</strong> with a basis of fixed, approximate or at actual cost. Only fixed charges of the common part and the primary option count in the total.',
                        '<strong>Load department terms</strong> to fill the term sections from Sales &rsaquo; Quotation Terms, set the validity date, then print or email it.',
                        '<strong>Share the customer link</strong> &mdash; the customer opens the quotation without a login, picks an option and accepts or rejects. Accepting never creates a job on its own.',
                        '<strong>Revise instead of overwriting</strong> &mdash; a revision copies the quotation as <em>-R1</em>, <em>-R2</em>, and the old one is marked Revised.',
                        '<strong>Convert To Job</strong> when the deal is won. With several options, Flikma asks which option the customer confirmed. The job takes the customer, route, carrier, containers and packages.',
                    ],
                    'tip' => 'Pending quotations past their validity date become Expired automatically, and the salesperson gets a follow-up three days before expiry. Choose the print style (table or letter) in Settings &rsaquo; Quotation Settings.',
                ],
                ['id' => 'rates', 'icon' => 'bi-tags', 'title' => 'Rate Sheets', 'color' => 'rgba(0,201,123,.1)', 'ink' => 'var(--emerald-dim)',
                    'path' => 'Sales &rsaquo; Rate Sheets &nbsp;·&nbsp; Sales &rsaquo; Agent Rates',
                    'intro' => 'Your buy and sell rates per lane, so the next quotation starts from a known price.',
                    'steps' => [
                        '<strong>Add a rate</strong> for a mode (sea, air, road), origin, destination and optional carrier.',
                        '<strong>Enter the equipment</strong> (for example 40HC, LCL or general cargo), currency, buy rate, sell rate, minimum charge and transit days.',
                        '<strong>Set the validity</strong> with Valid From and Valid To, and note surcharges, free days or conditions in Remarks.',
                        '<strong>Agent Rates</strong> lists every rate your agents sent against your enquiries, with route, transit, validity and status (not confirmed, confirmed, chosen, expired), so you can search past offers.',
                    ],
                ],
            ],
            'Operations' => [
                ['id' => 'operations', 'icon' => 'bi-globe-americas', 'title' => 'Jobs', 'color' => 'var(--emerald-soft)', 'ink' => 'var(--emerald-dim)', 'video' => 'jobs-module',
                    'path' => 'Operations &rsaquo; Jobs',
                    'intro' => 'The job is the live shipment and the screen your operations team will live in. Its number (JOB-yy-0001) is given automatically.',
                    'steps' => [
                        '<strong>General tab</strong> &mdash; customer, department, salesperson, services, POL, POD, place of receipt and delivery, final destination, transshipment port, Incoterm, carrier, voyage or flight, HBL/HAWB and AWB/MBL numbers, commodity, weight, volume and pieces.',
                        '<strong>Parties</strong> &mdash; shipper and consignee with their addresses, plus pickup and delivery addresses and dates.',
                        '<strong>Schedule</strong> &mdash; ETD and ETA, then ATD and ATA once the cargo actually moves.',
                        '<strong>Customs &amp; Clearance tab</strong> &mdash; customs broker, declaration and Bayan numbers, HS code, inspection and lab tests, SABER date, D.O number and date, duty amounts and clearance status.',
                        '<strong>Containers and Packages tabs</strong> hold the equipment and cargo lines; <strong>Documents</strong> holds the attachments.',
                        '<strong>Open the job drawer</strong> to see invoiced, collected, outstanding and profit, every linked document, and the timeline from enquiry to collection.',
                    ],
                    'tip' => 'Choose how the job list looks (Rows, Tracker or Compact) from the list itself. Every document made for a job shows up in its drawer, so you never have to search seven lists.',
                ],
                ['id' => 'shipment-docs', 'icon' => 'bi-journal-arrow-up', 'title' => 'Bookings, Arrival Notices &amp; Delivery Orders', 'color' => 'rgba(6,182,212,.12)', 'ink' => '#0891b2', 'video' => 'arrival-notice-module',
                    'path' => 'Operations &rsaquo; Shipment documents',
                    'intro' => 'The shipment documents are made from the job: choosing the job fills the parties, route and cargo.',
                    'steps' => [
                        '<strong>Booking</strong> &mdash; carrier booking number, vessel or flight, POL and POD, ETD and ETA, cargo and document cut-offs, container type, weight and volume. Status moves from pending to confirmed to shipped (or cancelled). Bookings whose cut-off falls in the next 7 days are flagged.',
                        '<strong>Arrival Notice</strong> &mdash; to the customer before the vessel arrives: shipper, consignee and notify party, vessel and route, container numbers, free days, line detention and the empty return depot. Print it as a notice or a notification.',
                        '<strong>Delivery Order</strong> &mdash; pickup location, delivery address, transporter, vehicle, driver and planned delivery. Fill in the proof of delivery (received by, notes) when the cargo is delivered.',
                    ],
                ],
                ['id' => 'tracking', 'icon' => 'bi-geo-alt', 'title' => 'Tracking, Customs &amp; Demurrage', 'color' => 'rgba(0,201,123,.1)', 'ink' => 'var(--emerald-dim)',
                    'path' => 'Operations &rsaquo; Shipment Tracking / Customs Clearance / Demurrage',
                    'intro' => 'Three views on the live jobs, each writing back to the job so every screen shows the same date.',
                    'steps' => [
                        '<strong>Shipment Tracking</strong> &mdash; a milestone line per job. Sea: booking confirmed, documents received, cargo received, loaded, departed, arrived, customs cleared, D/O released, delivered. Air and road have their own steps.',
                        '<strong>Move it on in one click</strong> &mdash; mark the next step done today, or skip a step the job does not need. Dates for documents received, ATD, ATA and D/O go back to the job.',
                        '<strong>Share the tracking link</strong> with the customer: a public page with this one shipment and no money on it.',
                        '<strong>Customs Clearance</strong> lists the clearance of every job so the clearance team can update status, documents and duty in one place. Marking a job cleared without a date stamps today.',
                        '<strong>Demurrage</strong> shows how long each container has been out. Enter discharge, gate out and empty return dates, free days (empty means 7) and the return depot to see days used and days left.',
                    ],
                ],
                ['id' => 'bl', 'icon' => 'bi-file-earmark-check', 'title' => 'Bills of Lading', 'color' => 'rgba(11,23,54,.07)', 'ink' => 'var(--navy)',
                    'path' => 'Bill of Lading &rsaquo; Master B/L / Airway Bill / Seaway Bill / Waybill',
                    'intro' => 'Carrier documents are linked to the job and printed from their own list.',
                    'steps' => [
                        '<strong>Choose the document</strong> &mdash; Airway Bill for air, Seaway Bill for sea, Waybill for road.',
                        '<strong>Link the job and customer</strong>, then fill the shipment details: shipment and service type, quantity, weight, dimensions, payment method (prepaid, collect or third party) and special instructions.',
                        '<strong>Add the transport details</strong> &mdash; flight number and airports for an airway bill, vessel, voyage and ports for a seaway bill.',
                        '<strong>Print</strong> from the row&rsquo;s action menu.',
                        '<strong>Group house bills under a Master B/L</strong> &mdash; enter the master B/L or AWB number, carrier, vessel or flight, ETD/ETA and freight terms, then tick the house bills that travel under it. A house bill already under another master is not listed.',
                    ],
                ],
                ['id' => 'fleet', 'icon' => 'bi-truck', 'title' => 'Fleet', 'color' => 'rgba(234,88,12,.1)', 'ink' => '#ea580c',
                    'path' => 'Fleet &rsaquo; Trips / Vehicles / Drivers',
                    'intro' => 'For companies that run their own trucks.',
                    'steps' => [
                        '<strong>Register vehicles and drivers</strong> once.',
                        '<strong>Plan a trip</strong> &mdash; date, vehicle, driver, from and to, distance, linked to a job or delivery order.',
                        '<strong>Record the money</strong> &mdash; freight charged, fuel, driver allowance and other costs.',
                        '<strong>Start and complete it</strong>; the real start and completion times are stamped as the status changes.',
                    ],
                ],
                ['id' => 'documents', 'icon' => 'bi-folder2-open', 'title' => 'Document Center', 'color' => 'rgba(79,70,229,.09)', 'ink' => 'var(--indigo)',
                    'path' => 'Documents',
                    'intro' => 'One place for every document attached anywhere in the system, with expiry tracking.',
                    'steps' => [
                        '<strong>Upload a document</strong> &mdash; PDF, image, Word or Excel, up to 20 MB.',
                        '<strong>Say what it belongs to</strong> &mdash; a job, customer, supplier, booking, arrival notice, delivery order, master B/L, seaway or airway bill, driver or vehicle &mdash; and pick the record.',
                        '<strong>Set an expiry date</strong> for licences and certificates, or leave it empty if it never expires.',
                    ],
                ],
            ],
            'Finance' => [
                ['id' => 'proforma', 'icon' => 'bi-receipt-cutoff', 'title' => 'Proforma Invoice', 'color' => 'rgba(58,107,255,.09)', 'ink' => 'var(--blue)', 'video' => 'proforma-invoice-module',
                    'path' => 'Invoices &rsaquo; Proforma Invoice',
                    'intro' => 'The bill you send against a job before the final invoice exists. It is not a ZATCA document; the customer invoice made from it is.',
                    'steps' => [
                        '<strong>Create it from a job</strong> so the customer and charges carry across.',
                        '<strong>Review, print and send</strong> it from the row&rsquo;s action menu (Print, Send Email), and move it to Approved or Cancelled.',
                        '<strong>Convert To Invoice</strong> when the work is done &mdash; it creates a draft customer invoice with the proforma&rsquo;s lines. Check that invoice and approve it to post it. A proforma can be converted only once.',
                        '<strong>See the result</strong> in the <a href="#provisional-report" style="color:var(--emerald-dim);font-weight:600;">Provisional Report</a>, where proforma totals are the job&rsquo;s Provisional Sales.',
                    ],
                ],
                ['id' => 'finance', 'icon' => 'bi-receipt', 'title' => 'Customer &amp; Supplier Invoices', 'color' => 'rgba(58,107,255,.09)', 'ink' => 'var(--blue)', 'video' => 'customer-invoice-module',
                    'path' => 'Invoices &rsaquo; Customer Invoice / Cost Sheet / Credit Note / Debit Note / Supplier Invoice / Provisional Cost',
                    'intro' => 'Every invoice and note posts to the same ledger when it is approved. Drafts can be edited; approved documents are corrected with notes.',
                    'steps' => [
                        '<strong>Customer invoice</strong> &mdash; made for a job with its charges, VAT and currency. Approving it sends it to ZATCA from the start date set at registration: cleared for registered customers, reported for unregistered ones.',
                        '<strong>Cost sheet (optional)</strong> &mdash; when switched on in Settings &rsaquo; Finance Settings, every job has a cost sheet with the expected sale and cost per charge, and the customer invoice is created from it. Tick <em>Bill</em> on the lines to invoice. The sheet locks once invoiced and opens again if the invoice is deleted, cancelled or fully credited.',
                        '<strong>General invoice</strong> &mdash; users with the General invoices right can invoice a customer without a job.',
                        '<strong>Credit note</strong> &mdash; reduces an approved customer invoice and is submitted to ZATCA. <strong>Debit notes</strong> exist for both customers and suppliers.',
                        '<strong>Supplier invoice</strong> &mdash; what the carrier or agent bills you. Use <em>Scan Bill</em> to fill it from the PDF or photo (see AI Document Scanning).',
                        '<strong>Provisional cost</strong> &mdash; the expected supplier cost of a job before the supplier&rsquo;s invoice arrives. It is replaced when that invoice is approved, so the cost is never counted twice.',
                        '<strong>Approve in bulk</strong> &mdash; on the Draft/Pending tab of these lists, tick several documents and approve them together.',
                    ],
                    'tip' => 'If Credit limit check is set to Warn or Block (Settings &rsaquo; Finance Settings), approving a customer invoice checks the outstanding balance plus the invoice against the credit limit, and overdue invoices past the credit days. Ask for a higher limit under Finances &rsaquo; Credit Approval.',
                ],
                ['id' => 'collections', 'icon' => 'bi-cash-coin', 'title' => 'Collections &amp; Payments', 'color' => 'rgba(124,58,237,.1)', 'ink' => 'var(--violet)', 'video' => 'collection-module',
                    'path' => 'Transactions &rsaquo; Collections / Payments / Transactions Overview',
                    'intro' => 'A collection (money in from a customer) or a payment (money out to a supplier) settles one or many invoices.',
                    'steps' => [
                        '<strong>Choose the party and the bank or cash account</strong>, and enter the total received or paid.',
                        '<strong>Tick the invoices</strong> it settles. Lower an invoice&rsquo;s amount for a partial settlement; it can never be more than what is still outstanding.',
                        '<strong>Settle the opening balance</strong> too &mdash; the party&rsquo;s opening balance shows as its own row.',
                        '<strong>Excess becomes an advance</strong>: more money than the ticked invoices is kept as the party&rsquo;s advance and used on a later document. Return it with a refund (CRF / PRF numbers).',
                        '<strong>Send statements</strong> from the customer or supplier statement: email it with a PDF and/or Excel attached, and open Record Collection or History from there.',
                    ],
                    'tip' => 'Payment reminders (Settings &rsaquo; Finance Settings) email customers with approved, unpaid invoices on the days before and after the due date that you choose.',
                ],
                ['id' => 'accounting', 'icon' => 'bi-journal-bookmark', 'title' => 'Expenses, Vouchers &amp; Accounting', 'color' => 'rgba(11,23,54,.07)', 'ink' => 'var(--navy)', 'video' => 'journal-voucher-module',
                    'path' => 'Finances &rsaquo; Expenses / Journal Voucher / Transfer Voucher / Assets / Bank Reconciliation / Chart of Accounts',
                    'intro' => 'The accounting screens behind the operational documents.',
                    'steps' => [
                        '<strong>Expenses</strong> &mdash; spending paid straight from cash or bank. <em>Scan Receipt</em> fills it from a photo (see AI Expense Capture).',
                        '<strong>Journal Voucher</strong> for adjustments, and <strong>Transfer Voucher</strong> to move money between cash and bank accounts, with an optional charge line.',
                        '<strong>Assets</strong> &mdash; register a fixed asset, then <em>Run Depreciation</em> posts one voucher per month at month end (catching up missed months). Dispose of an asset to post the gain or loss.',
                        '<strong>Bank Reconciliation</strong> &mdash; choose the account, statement date and closing balance, import the statement (CSV / Excel) or tick the entries on it, add bank charges that are missing, and finish when the difference is 0.00.',
                        '<strong>Chart of Accounts</strong> &mdash; add accounts or import your existing chart from a file.',
                        '<strong>Opening balances</strong> (Masters &rsaquo; Opening Balance) can be imported from your old trial balance; the Closing Balance column is what is carried over.',
                        '<strong>Period Closing</strong> (Masters &rsaquo; Period Closing) locks posted months. It can close automatically, for example keeping two months open, by month or by quarter.',
                    ],
                ],
                ['id' => 'reports', 'icon' => 'bi-graph-up-arrow', 'title' => 'Reports &amp; VAT', 'color' => 'rgba(6,182,212,.09)', 'ink' => 'var(--cyan)',
                    'path' => 'Reports',
                    'intro' => 'One searchable page holds every report, grouped. You only see the reports your department has rights to.',
                    'steps' => [
                        '<strong>Job reports</strong> &mdash; Job Report, Job Balance, Job Income and the <a href="#provisional-report" style="color:var(--emerald-dim);font-weight:600;">Provisional Report</a>.',
                        '<strong>Sales &amp; shipments</strong> &mdash; Sales Report, Shipment Volume (jobs, containers and TEU) and Sales by Salesperson.',
                        '<strong>CRM &amp; pipeline</strong> &mdash; Sales Funnel, Win / Loss Analysis, Pipeline Value, Activity Summary and Salesperson Performance.',
                        '<strong>Customers &amp; suppliers</strong> &mdash; statements, balance summaries, customer activity, and aging per party or for all parties.',
                        '<strong>Financial statements and ledgers</strong> &mdash; Trial Balance, Balance Sheet, Profit &amp; Loss, Customer Ledger and Supplier Ledger.',
                        '<strong>VAT</strong> &mdash; Tax Summary (your VAT return), Input Tax and Output Tax.',
                        '<strong>Sales &amp; commission</strong> &mdash; Sales Commission, Customer Wise Sales, Invoice Wise Sales and Description Wise Report; plus Job Overview and Waybill Report under Operations.',
                        '<strong>Print, PDF or Excel</strong> from the buttons on each report.',
                    ],
                ],
            ],
            'AI &amp; Automation' => [
                ['id' => 'ai', 'icon' => 'bi-stars', 'title' => 'AI Document Scanning', 'color' => 'rgba(79,70,229,.09)', 'ink' => 'var(--indigo)', 'video' => 'supplier-invoice-module',
                    'path' => 'Invoices &rsaquo; Supplier Invoice &rsaquo; New &rsaquo; Scan Bill',
                    'intro' => 'Scan first, review second, save third. The scan only fills the form; nothing is approved for you.',
                    'steps' => [
                        '<strong>Open a new supplier invoice</strong> and click <strong>Scan Bill</strong>.',
                        '<strong>Choose the file</strong> &mdash; PDF, JPG, PNG or WEBP, up to 10 MB.',
                        '<strong>Let Flikma read it.</strong> It reads the supplier and its VAT number, invoice number and date, due date, currency, every line (description, quantity, unit, price, VAT rate) and the totals.',
                        '<strong>Check the matches</strong> &mdash; the supplier is matched by VAT number first, then by name. A supplier that is not in your list yet can be added in one click, and so can a missing description.',
                        '<strong>Read the Check rows</strong>: they warn when the file is not an invoice, when your own company was read as the supplier, when the lines do not add up to the subtotal, or when the date is missing.',
                        '<strong>Review and save.</strong> The scanned file is attached to the invoice.',
                    ],
                    'tip' => 'Auto Mail Detect can also turn invoice emails into draft supplier invoices with their attachments. Like a scan, they stay in draft until someone approves them.',
                ],
                ['id' => 'expenses', 'icon' => 'bi-wallet2', 'title' => 'AI Expense Capture', 'color' => 'rgba(239,68,68,.09)', 'ink' => 'var(--red)', 'video' => 'expense-module',
                    'path' => 'Finances &rsaquo; Expenses &rsaquo; New &rsaquo; Scan Receipt',
                    'intro' => 'For the small spending that never justifies a purchase order: fuel, couriers, port charges and receipts.',
                    'steps' => [
                        '<strong>Click Scan Receipt</strong> and choose the photo or PDF (up to 10 MB).',
                        '<strong>Flikma reads the vendor</strong>, reference, date, lines, VAT and currency, and matches the vendor against your suppliers. A new vendor can be added from the scan.',
                        '<strong>Check the account</strong> suggested for each line. If no account matches, choose it yourself.',
                        '<strong>Review and save.</strong> The VAT is kept separate, so it lands in your input tax.',
                    ],
                ],
                ['id' => 'mail', 'icon' => 'bi-inbox', 'title' => 'Auto Mail Detect &amp; Email', 'color' => 'rgba(6,182,212,.12)', 'ink' => '#0891b2',
                    'path' => 'Settings &rsaquo; Auto Mail Detect &nbsp;·&nbsp; Settings &rsaquo; Email Sending',
                    'intro' => 'Connect a mailbox so emails become records, and send your own emails from your company address.',
                    'steps' => [
                        '<strong>Connect a mailbox</strong> &mdash; Outlook / Microsoft 365, Gmail, Zoho Mail or any IMAP mailbox. You can add more than one.',
                        '<strong>Choose what is read</strong> &mdash; new enquiry emails become Pending enquiries, invoice emails become draft supplier invoices, and agent replies become carrier rates. Each email is handled only once.',
                        '<strong>Send through your own server</strong> &mdash; under Email Sending enter your SMTP details and choose which emails use it: quotations, rate requests to agents, statements, payment reminders and other emails. Send yourself a test first.',
                        '<strong>Add your signature</strong> once in the Send Email drawer, and tick it when you send.',
                    ],
                ],
            ],
            'Compliance &amp; HR' => [
                ['id' => 'zatca', 'icon' => 'bi-shield-check', 'title' => 'ZATCA Phase 2 Onboarding', 'color' => 'var(--emerald)', 'ink' => 'var(--ink)',
                    'path' => 'Settings &rsaquo; Zatca Integration',
                    'intro' => 'Registration runs in five steps on one screen. Fill in your company details first: the VAT number (TRN) and CR number come from Manage Business.',
                    'steps' => [
                        '<strong>Info &amp; Environment</strong> &mdash; check the organisation details, enter the solution name and a unique device serial number, and choose the ZATCA Invoice Send Start Date. From that date every approved invoice is sent to ZATCA; it cannot be changed after registration.',
                        '<strong>Enter the portal OTP</strong> &mdash; the 6-digit code from Device Management in the ZATCA Fatoora Portal &mdash; and click <em>Generate Certificate &amp; Onboard</em>.',
                        '<strong>CSR &amp; Keys</strong> &mdash; Flikma generates the private key and the certificate signing request.',
                        '<strong>Compliance CSID</strong> &mdash; requested from ZATCA with your OTP.',
                        '<strong>Compliance Checks</strong> &mdash; Flikma signs and submits the sample documents ZATCA requires (standard and simplified invoice, credit note and debit note).',
                        '<strong>Production CSID</strong> &mdash; issued and saved; the screen then shows <em>Device Onboarded Successfully</em>.',
                    ],
                    'tip' => 'Standard invoices (registered buyers) must be cleared by ZATCA before you share them; simplified invoices are reported within 24 hours and carry the Phase 2 QR code. Issued invoices cannot be edited or deleted &mdash; correct them with a credit note.',
                    'links' => true,
                ],
                ['id' => 'payroll', 'icon' => 'bi-people-fill', 'title' => 'Payroll &amp; Attendance', 'color' => 'rgba(124,58,237,.09)', 'ink' => 'var(--violet)', 'video' => 'payroll-module',
                    'path' => 'Payroll &rsaquo; Dashboard / Attendance / Punch Log / Payroll Runs / Loans / End of Service',
                    'intro' => 'Payroll runs inside the same books, so salaries, GOSI and loans post to the ledger in the same period.',
                    'steps' => [
                        '<strong>Set up employees</strong> in Masters &rsaquo; Employees &mdash; the Employment &amp; Payroll tab holds machine ID, shift, bank, IBAN and GOSI number. A login is optional.',
                        '<strong>Define shifts and salary structures</strong> (basic, housing, transport and other allowances); structures may not overlap.',
                        '<strong>Collect attendance</strong> from punch devices (ZKTeco push, JSON hook or vendor API), from an Excel punch import, or entered by hand on the attendance calendar.',
                        '<strong>Give loans</strong> with the account they are paid from; recoveries are deducted from payroll automatically.',
                        '<strong>Run payroll</strong> for the month: absences, overtime, loan recovery and GOSI are calculated. Recalculate while it is a draft, then pay one employee or the selected employees and print the salary slips.',
                        '<strong>End of Service</strong> &mdash; the monthly run keeps the end-of-service provision up to date under the Saudi Labour Law, and a settlement is paid when an employee leaves.',
                    ],
                    'tip' => 'GOSI is switched on in Settings &rsaquo; Finance Settings with the employee and employer shares; it applies to employees with a GOSI number, on basic + housing capped at 45,000.',
                ],
            ],
            'Administration' => [
                ['id' => 'settings', 'icon' => 'bi-gear', 'title' => 'Settings', 'color' => 'rgba(11,23,54,.07)', 'ink' => 'var(--navy)',
                    'path' => 'Settings',
                    'intro' => 'Company-wide choices. Only the Super User can open the Settings menu; everyone can change their own Account page.',
                    'steps' => [
                        '<strong>Manage Business</strong> &mdash; English and Arabic name, logo, address, time zone, VAT registration, VAT and CR numbers (locked once saved), signature and invoice terms.',
                        '<strong>Invoice Settings</strong> &mdash; invoice design and colour, which party and logistics details and table columns print, and a live preview.',
                        '<strong>Finance Settings</strong> &mdash; credit limit check (off, warn, block), statement email attachment, payment reminders, cost sheet, GOSI and the end-of-service wage.',
                        '<strong>Quotation Settings</strong> and <strong>CRM Settings</strong> &mdash; quotation print style; CRM ranks, stale days and scores.',
                        '<strong>Email Sending</strong>, <strong>Auto Mail Detect</strong> and <strong>Zatca Integration</strong> are described in their own guides above.',
                    ],
                ],
                ['id' => 'masters', 'icon' => 'bi-database', 'title' => 'Masters &amp; User Rights', 'color' => 'rgba(0,201,123,.1)', 'ink' => 'var(--emerald-dim)',
                    'path' => 'Masters',
                    'intro' => 'The lists every form picks from, and who may do what.',
                    'steps' => [
                        '<strong>Logistics lists</strong> &mdash; airlines, airports, seaports, shipping lines, container types, package codes, units, Incoterms, HS tariff, logistic departments and the transport directory.',
                        '<strong>Finance lists</strong> &mdash; banks, currencies and charge descriptions.',
                        '<strong>Sales lists</strong> &mdash; salesperson, CRM actions and lost reasons.',
                        '<strong>Department &amp; Rights</strong> &mdash; give each department view, create, edit, delete, confirm and approve rights per module. For one person, use Employees &rsaquo; User Rights to set their rights by hand.',
                        '<strong>Super User only</strong> &mdash; Employees, Department &amp; Rights, Period Closing and Opening Balance.',
                    ],
                ],
                ['id' => 'portal', 'icon' => 'bi-person-badge', 'title' => 'Customer Portal', 'color' => 'rgba(58,107,255,.09)', 'ink' => 'var(--blue)',
                    'path' => 'Customers &rsaquo; Customer List &rsaquo; customer &rsaquo; General &rsaquo; Portal access',
                    'intro' => 'Your customers can follow their own business with you without calling.',
                    'steps' => [
                        '<strong>Invite the customer</strong> from Portal access; they receive a link to set their password (valid for 72 hours).',
                        '<strong>They sign in</strong> and see their shipments, quotations, invoices (with print) and statement, in English or Arabic.',
                        '<strong>They only ever see their own records</strong>; one login works for every company they deal with on Flikma.',
                    ],
                ],
                ['id' => 'billing', 'icon' => 'bi-credit-card', 'title' => 'Billing &amp; AI Usage', 'color' => 'rgba(234,88,12,.1)', 'ink' => '#ea580c',
                    'path' => 'Billing &rsaquo; Billing &amp; Subscription / AI Usage',
                    'intro' => 'Your Flikma plan and how much of the AI allowance you have used.',
                    'steps' => [
                        '<strong>Billing &amp; Subscription</strong> &mdash; your current plan (monthly or annual), its status and your payment history.',
                        '<strong>AI Usage</strong> &mdash; your token limit, tokens used and remaining, and a log of what was asked and when. When the limit is reached, the AI features stop until more tokens are added.',
                    ],
                ],
            ],
        ];

        $guideCount = collect($groups)->flatten(1)->count();
    @endphp

    <style>
        .doc-sidebar { position: sticky; top: 86px; max-height: calc(100vh - 110px); overflow-y: auto; border: 1.5px solid var(--line); border-radius: 16px; background: #fff; padding: 1.25rem; }
        .doc-sidebar::-webkit-scrollbar { width: 4px; }
        .doc-sidebar::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 50px; }
        .sidebar-group-label { font-size: .62rem; font-weight: 700; letter-spacing: 1.3px; text-transform: uppercase; color: var(--ink-ghost); margin: 1.1rem 0 .5rem; }
        .sidebar-group-label:first-of-type { margin-top: .25rem; }
        .sidebar-link { display: flex; align-items: center; gap: .6rem; font-size: .85rem; font-weight: 500; color: var(--ink-muted); padding: .5rem .7rem; border-left: 2px solid transparent; border-radius: 0 8px 8px 0; transition: all .18s; }
        .sidebar-link:hover { background: var(--surface); color: var(--ink); }
        .sidebar-link.active { background: rgba(0, 201, 123, .07); border-left-color: var(--emerald); color: var(--emerald-dim); font-weight: 600; }
        .sidebar-link i { font-size: .95rem; width: 1.1rem; text-align: center; flex-shrink: 0; }
        .doc-search { position: relative; margin-bottom: .5rem; }
        .doc-search input { width: 100%; background: var(--surface); border: 1.5px solid transparent; border-radius: 10px; padding: .6rem .75rem .6rem 2.1rem; font-size: .85rem; }
        .doc-search input:focus { outline: none; border-color: var(--emerald); background: #fff; box-shadow: 0 0 0 4px var(--emerald-glow); }
        .doc-search i { position: absolute; left: .75rem; top: 50%; transform: translateY(-50%); color: var(--ink-ghost); font-size: .9rem; pointer-events: none; }
        .doc-card { border: 1.5px solid var(--line); border-radius: 16px; background: #fff; padding: 1.5rem; height: 100%; transition: all .25s; }
        .doc-card:hover { transform: translateY(-3px); box-shadow: 0 16px 40px rgba(10, 15, 30, .07); }
        .doc-tip { background: rgba(0, 201, 123, .07); border-left: 3px solid var(--emerald); border-radius: 0 10px 10px 0; padding: .85rem 1rem; font-size: .85rem; color: var(--ink-muted); line-height: 1.65; }
        .doc-tip strong { color: var(--ink); }
        .doc-path { display: inline-flex; align-items: center; gap: .4rem; font-size: .76rem; font-weight: 600; color: var(--ink-muted); background: var(--surface); border-radius: 8px; padding: .3rem .65rem; margin-bottom: .9rem; }
        .doc-path i { color: var(--emerald-dim); }
        .step-list { counter-reset: ds; list-style: none; padding: 0; margin: 0; }
        .step-list li { counter-increment: ds; display: flex; gap: .85rem; align-items: flex-start; margin-bottom: .8rem; font-size: .88rem; color: var(--ink-muted); line-height: 1.65; }
        .step-list li::before { content: counter(ds); flex-shrink: 0; width: 22px; height: 22px; border-radius: 50%; background: var(--emerald-soft); color: var(--emerald-dim); font-size: .7rem; font-weight: 800; display: flex; align-items: center; justify-content: center; margin-top: 1px; }
        .step-list strong { color: var(--ink); font-weight: 600; }
        .step-list kbd, .doc-tip kbd { font-size: .72rem; background: var(--surface); color: var(--ink); border: 1px solid var(--line); border-radius: 5px; padding: .05rem .35rem; box-shadow: none; }
    </style>

    <!-- ════════════════ HERO ════════════════ -->
    <header class="page-hero">
        <div class="container">
            <div class="row align-items-center g-4">
                <div class="col-lg-8">
                    <div class="hero-pill mb-3"><i class="bi bi-journal-text"></i> Documentation</div>
                    <h1 class="mb-3">Everything you need to run Flikma</h1>
                    <p class="mb-0" style="max-width:600px;">
                        Guides for every module, written for the people who actually use them &mdash; the
                        sales team, the operations coordinator, the documentation clerk and the finance manager.
                    </p>
                </div>
                <div class="col-lg-4">
                    <div class="row g-3">
                        <div class="col-6"><div class="stat-chip"><div class="chip-value" style="color:var(--emerald-dim);">{{ $guideCount }}</div><div class="chip-label">Guides</div></div></div>
                        <div class="col-6"><div class="stat-chip"><div class="chip-value" style="color:var(--blue);">AR/EN</div><div class="chip-label">Bilingual</div></div></div>
                    </div>
                    <a href="{{ url('/contact') }}" class="btn-hero-primary w-100 mt-3 justify-content-center">Still stuck? Ask us <i class="bi bi-arrow-right"></i></a>
                </div>
            </div>
        </div>
    </header>

    <section class="fk-section">
        <div class="container">
            <div class="row g-4">

                <!-- ══════ SIDEBAR ══════ -->
                <div class="col-lg-3">
                    <div class="doc-sidebar" data-spy-nav>
                        <div class="doc-search">
                            <i class="bi bi-search"></i>
                            <input type="search" id="docFilter" placeholder="Filter guides..." aria-label="Filter documentation">
                        </div>

                        @foreach ($groups as $group => $items)
                            <div class="sidebar-group-label doc-item">{!! $group !!}</div>
                            @foreach ($items as $item)
                                <a href="#{{ $item['id'] }}" class="sidebar-link doc-item">
                                    <i class="bi {{ $item['icon'] }}"></i>
                                    <span>{!! $item['title'] !!}</span>
                                </a>
                            @endforeach
                        @endforeach
                    </div>
                </div>

                <!-- ══════ CONTENT ══════ -->
                <div class="col-lg-9">

                    {{-- START HERE --}}
                    <section id="overview" class="mb-5">
                        <div class="rounded-4 p-4 p-md-5 reveal" style="background:var(--ink-panel);">
                            <div class="row g-4 align-items-center">
                                <div class="col-lg-8">
                                    <div class="section-label mb-3" style="color:var(--emerald);">Start Here</div>
                                    <h2 class="mb-3" style="color:#fff;font-size:1.6rem;font-weight:800;">One object runs this system</h2>
                                    <p class="mb-0" style="color:rgba(255,255,255,.6);line-height:1.75;">
                                        A <strong style="color:#fff;">job</strong> is a shipment. It is usually created from a
                                        won quotation and it holds the route, the carrier and voyage, the containers and
                                        packages, the parties, the customs clearance and the attachments. Every booking,
                                        delivery order, invoice, cost and collection made for it is linked back to it.
                                    </p>
                                    <p class="mb-0 mt-3" style="color:rgba(255,255,255,.6);line-height:1.75;">
                                        Open a job and its drawer shows what was invoiced, collected and still outstanding,
                                        its profit, and every document behind those numbers. If you ever wonder where
                                        something belongs, the answer is almost always the job.
                                    </p>
                                </div>
                                <div class="col-lg-4">
                                    <div class="d-flex flex-column gap-2">
                                        @foreach (['Enquiry arrives', 'You quote it', 'Convert &rarr; job', 'Book, clear &amp; deliver', 'Invoice &rarr; ZATCA', 'Collect &amp; close'] as $i => $stage)
                                            <div class="d-flex align-items-center gap-2 p-2 rounded-3" style="background:rgba(255,255,255,.05);font-size:.82rem;color:rgba(255,255,255,.75);"><span class="mode-chip" style="background:var(--emerald);color:var(--ink);font-size:.62rem;">{{ $i + 1 }}</span> {!! $stage !!}</div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>

                    {{-- WORKFLOW --}}
                    <section id="workflow" class="mb-5">
                        <h2 class="mb-2" style="font-size:1.5rem;font-weight:800;">The Freight Workflow</h2>
                        <p class="mb-4" style="color:var(--ink-muted);line-height:1.75;">
                            The six stages of a shipment in Flikma, and what happens at each one.
                        </p>
                        @php
                            $stages = [
                                ['Enquiry', 'var(--emerald-soft)', 'var(--emerald-dim)', 'Log what the customer asked for &mdash; or let a connected mailbox create the enquiry from the email. Ask your agents for rates and compare them.'],
                                ['Quotation', 'rgba(58,107,255,.1)', 'var(--blue)', 'Price one route or several carrier options, set the validity and send it. The customer can accept online; a revision keeps the old version.'],
                                ['Job', 'rgba(6,182,212,.12)', '#0891b2', 'Convert To Job copies the customer, route, carrier, containers and packages. Add the parties, schedule and customs details.'],
                                ['Documents', 'rgba(11,23,54,.08)', 'var(--navy)', 'Booking, arrival notice, delivery order and the airway bill, seaway bill or waybill, each filled from the job. Track milestones and share a tracking link.'],
                                ['Invoice', 'rgba(0,201,123,.1)', 'var(--emerald-dim)', 'A proforma first if needed, then the customer invoice. Registered customers get a standard invoice cleared by ZATCA; unregistered customers a simplified one.'],
                                ['Collection', 'rgba(124,58,237,.1)', 'var(--violet)', 'Record receipts against one or many invoices, watch the aging, and see the job&rsquo;s profit once supplier invoices are in.'],
                            ];
                        @endphp
                        <div class="row g-3">
                            @foreach ($stages as $i => [$name, $bg, $ink, $text])
                                <div class="col-md-6 col-lg-4 reveal">
                                    <div class="doc-card">
                                        <div class="mode-chip mb-3" style="background:{{ $bg }};color:{{ $ink }};font-size:.63rem;">STAGE {{ $i + 1 }}</div>
                                        <h5 class="feat-title mb-2" style="font-size:1rem;">{{ $name }}</h5>
                                        <p class="small mb-0" style="color:var(--ink-muted);line-height:1.7;">{!! $text !!}</p>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </section>

                    @foreach ($groups as $group => $items)
                        @foreach ($items as $s)
                            @continue(empty($s['steps']))
                            @if ($loop->first) <hr style="border-color:var(--line);"> @endif

                            <section id="{{ $s['id'] }}" class="mb-5 pt-2">
                                <div class="d-flex align-items-center gap-3 mb-3">
                                    <div class="feat-icon-box" style="background:{{ $s['color'] }};color:{{ $s['ink'] }};"><i class="bi {{ $s['icon'] }}"></i></div>
                                    <div>
                                        <h2 class="mb-0" style="font-size:1.4rem;font-weight:800;">{!! $s['title'] !!}</h2>
                                        <div style="font-size:.78rem;color:var(--ink-ghost);">{!! $group !!}</div>
                                    </div>
                                </div>
                                @if (!empty($s['path']))
                                    <div class="doc-path"><i class="bi bi-signpost-split"></i> <span>{!! $s['path'] !!}</span></div>
                                @endif
                                <p class="mb-3" style="color:var(--ink-muted);line-height:1.75;">{!! $s['intro'] !!}</p>

                                @if (!empty($s['video']))
                                    <div class="rounded-4 overflow-hidden mb-4" style="background:#0a0f1e;border:1.5px solid var(--line);">
                                        <video class="w-100 d-block" controls preload="none" poster="{{ asset('videos/' . $s['video'] . '-poster.png') }}" aria-label="{{ strip_tags(html_entity_decode($s['title'])) }} video walkthrough">
                                            <source src="{{ asset('videos/' . $s['video'] . '.mp4') }}" type="video/mp4">
                                            Your browser cannot play this video.
                                        </video>
                                    </div>
                                @endif

                                <ol class="step-list mb-3">
                                    @foreach ($s['steps'] as $step)
                                        <li><span>{!! $step !!}</span></li>
                                    @endforeach
                                </ol>

                                @if (!empty($s['tip']))
                                    <div class="doc-tip"><strong>Tip:</strong> {!! $s['tip'] !!}</div>
                                @endif

                                @if (!empty($s['links']))
                                    <div class="d-flex flex-wrap gap-3 mt-3">
                                        <a href="https://zatca.gov.sa" target="_blank" rel="noopener" class="btn-ghost-light">
                                            Official ZATCA portal <i class="bi bi-box-arrow-up-right"></i>
                                        </a>
                                        <a href="{{ url('/services') }}" class="btn-ghost-light">
                                            Get help with onboarding <i class="bi bi-arrow-right"></i>
                                        </a>
                                    </div>
                                @endif

                                @if ($s['id'] === 'reports')
                                    {{-- PROVISIONAL REPORT --}}
                                    <div id="provisional-report" class="mt-4 pt-3" style="border-top:1.5px solid var(--line);">
                                        <h3 class="mb-1" style="font-size:1.15rem;font-weight:800;">How the Provisional Report works</h3>
                                        <div class="mb-3" style="font-size:.78rem;color:var(--ink-ghost);">Reports &rsaquo; Job Reports &rsaquo; Provisional Report</div>
                                        <p class="mb-3" style="color:var(--ink-muted);line-height:1.75;">
                                            You quote a customer, you estimate the costs, and then the real invoices arrive. The Provisional
                                            Report puts the plan next to the result for every job, so you can see whether the job earned what
                                            you expected.
                                        </p>

                                        <div class="rounded-4 overflow-hidden mb-4" style="background:#0a0f1e;border:1.5px solid var(--line);">
                                            <video class="w-100 d-block" controls preload="none" poster="{{ asset('videos/provisional-report-module-poster.png') }}" aria-label="Provisional Report video walkthrough">
                                                <source src="{{ asset('videos/provisional-report-module.mp4') }}" type="video/mp4">
                                                Your browser cannot play this video.
                                            </video>
                                        </div>

                                        <h4 class="mb-2" style="font-size:.98rem;font-weight:700;">Where the four figures come from</h4>
                                        <ol class="step-list mb-3">
                                            <li><span><strong>Provisional Sales</strong> &mdash; your <a href="#proforma" style="color:var(--emerald-dim);font-weight:600;">proforma invoices</a> for the job.</span></li>
                                            <li><span><strong>Provisional Cost</strong> &mdash; the cost still expected: provisional costs waiting for their supplier invoice, otherwise the expected cost from the job&rsquo;s cost sheet or quotation, plus any expenses booked to the job.</span></li>
                                            <li><span><strong>Actual Sales</strong> &mdash; customer invoices, less any credit notes.</span></li>
                                            <li><span><strong>Actual Cost</strong> &mdash; supplier invoices (and debit notes).</span></li>
                                        </ol>
                                        <p class="mb-3" style="color:var(--ink-muted);line-height:1.75;">
                                            Everything is tied to the job number and shown in your company currency, so a document in another
                                            currency never distorts the totals. The actual figures are read from the posted books with VAT
                                            excluded, because VAT is neither income nor cost. A provisional cost stays an estimate until the
                                            supplier invoice arrives, so a job&rsquo;s cost is never counted twice.
                                        </p>

                                        <h4 class="mb-2" style="font-size:.98rem;font-weight:700;">The calculation</h4>
                                        <ol class="step-list mb-3">
                                            <li><span><strong>Sales</strong> is the actual sales if there are any, otherwise the provisional sales.</span></li>
                                            <li><span><strong>Cost</strong> is the actual cost if there is any, otherwise the provisional cost. A job that is still open therefore shows its expected profit, and updates as real invoices post.</span></li>
                                            <li><span><strong>Profit / Loss</strong> is sales minus cost.</span></li>
                                            <li><span><strong>Margin</strong> is profit divided by sales, times 100. The badge is green at 20% or more, yellow from 10% to 20%, grey above 0% up to 10%, and red at 0% or below.</span></li>
                                            <li><span><strong>Cost vs Budget</strong> compares actual cost with your provisional cost. A red bar with &#9650; means the job is over its estimate; green with &#9660; means it is under.</span></li>
                                        </ol>
                                        <div class="doc-tip mb-3">
                                            <strong>Example:</strong> a job quoted at 10,000 with an estimated cost of 7,000. The supplier then bills 7,800.
                                            Profit is 10,000 &minus; 7,800 = 2,200, the margin is 22.0%, and cost shows &#9650; 11.4% over the estimate.
                                        </div>

                                        <h4 class="mb-2" style="font-size:.98rem;font-weight:700;">Using the page</h4>
                                        <ol class="step-list mb-3">
                                            <li><span><strong>View By</strong> &mdash; <em>Job Based</em> shows one row per job; <em>Department Based</em> groups jobs by the department chosen on the job (FCL Import, Air Export, and so on).</span></li>
                                            <li><span><strong>Filters</strong> &mdash; from and to date (default: 1 January to today, matched on the job&rsquo;s posting date), shipment mode, type, and a job number search. Press <em>Generate</em> to refresh and the circular arrow to reset.</span></li>
                                            <li><span><strong>Summary cards</strong> total everything you filtered: provisional and actual cost and sales, profit or loss, and margin.</span></li>
                                            <li><span><strong>Job details</strong> &mdash; open a job&rsquo;s arrow to list every proforma, invoice, credit note, expense and supplier invoice behind its numbers.</span></li>
                                            <li><span><strong>Print or export</strong> to PDF or Excel. The Excel file follows the current view and date range.</span></li>
                                        </ol>
                                        <div class="doc-tip">
                                            <strong>Tip:</strong> look at negative margins and red cost bars first. If actual columns are empty, the job is still running on estimates.
                                        </div>
                                    </div>
                                @endif
                            </section>
                        @endforeach
                    @endforeach

                    <hr style="border-color:var(--line);">

                    <!-- Quick reference grid -->
                    <section class="pt-2">
                        <h2 class="mb-4" style="font-size:1.4rem;font-weight:800;">Quick reference</h2>
                        @php
                            $quick = [
                                ['bi-shield-check', 'var(--emerald-dim)', 'ZATCA registration', 'Settings &rarr; Zatca Integration'],
                                ['bi-stars', 'var(--indigo)', 'Bill scanning', 'Invoices &rarr; Supplier Invoice &rarr; Scan Bill'],
                                ['bi-wallet2', 'var(--red)', 'Receipt scanning', 'Finances &rarr; Expenses &rarr; Scan Receipt'],
                                ['bi-file-earmark-text', 'var(--blue)', 'Quotations', 'Sales &rarr; Quotations'],
                                ['bi-file-earmark-check', 'var(--navy)', 'Bills of lading', 'Bill of Lading &rarr; Airway / Seaway Bill / Waybill'],
                                ['bi-people-fill', 'var(--violet)', 'Payroll', 'Payroll &rarr; Payroll Runs'],
                                ['bi-graph-up-arrow', 'var(--cyan)', 'Every report', 'Reports'],
                                ['bi-inbox', '#0891b2', 'Read a mailbox', 'Settings &rarr; Auto Mail Detect'],
                                ['bi-keyboard', 'var(--navy)', 'All shortcuts', 'Press F1 anywhere in the app'],
                            ];
                        @endphp
                        <div class="row g-3">
                            @foreach ($quick as [$icon, $color, $title, $path])
                                <div class="col-md-4 reveal">
                                    <div class="doc-card">
                                        <i class="bi {{ $icon }}" style="font-size:1.4rem;color:{{ $color }};"></i>
                                        <h6 class="feat-title mt-2 mb-1" style="font-size:.95rem;">{{ $title }}</h6>
                                        <p class="mb-0 small" style="color:var(--ink-muted);line-height:1.6;">{!! $path !!}</p>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </section>
                </div>
            </div>
        </div>
    </section>

    <!-- ════════════════ CTA ════════════════ -->
    <section class="pb-5">
        <div class="container">
            <div class="cta-banner p-4 p-md-5 text-center reveal">
                <h2 class="mb-3">Cannot find what you need?</h2>
                <p class="mb-4" style="font-size:1.02rem;">
                    Documentation only goes so far. Our team will walk your specific process with you &mdash;
                    on-site or remotely.
                </p>
                <div class="d-flex flex-wrap gap-3 justify-content-center">
                    <a href="{{ url('/contact') }}" class="btn-hero-primary">Contact Support <i class="bi bi-arrow-right"></i></a>
                    <a href="{{ url('/services') }}" class="btn-outline-light-fk">View Services</a>
                </div>
            </div>
        </div>
    </section>

@endsection

@section('extra_scripts')
    <script>
        /* Live-filter the documentation sidebar. */
        (function () {
            var input = document.getElementById('docFilter');
            if (!input) return;
            input.addEventListener('input', function () {
                var q = input.value.toLowerCase().trim();
                document.querySelectorAll('.doc-item').forEach(function (el) {
                    el.style.display = (!q || el.textContent.toLowerCase().indexOf(q) !== -1) ? '' : 'none';
                });
                // Hide a group heading when every link underneath it is filtered out.
                document.querySelectorAll('.sidebar-group-label').forEach(function (head) {
                    if (!q) { head.style.display = ''; return; }
                    var sib = head.nextElementSibling, any = false;
                    while (sib && !sib.classList.contains('sidebar-group-label')) {
                        if (sib.classList.contains('doc-item') && sib.style.display !== 'none') any = true;
                        sib = sib.nextElementSibling;
                    }
                    head.style.display = any ? '' : 'none';
                });
            });
        })();
    </script>
@endsection

<?php

/*
 * "Own records only" (rights screen › Own only): which records of a table are "mine" for a user whose rights row for 'module' has Own only ticked.
 * One place for the whole app, read by App\Support\OwnRecords (App\Scopes\OwnRecordsScope for the models, OwnRecords::restrict() for direct queries).
 *   users        columns holding a user id (created by, handled by ...)
 *   salespersons columns holding a sales_persons id; mine when that salesperson's linked login (sales_persons.user_id) is the user
 *   parent       [table, foreign key]: a record is also mine when its parent record is (a salesperson's enquiry shows its quotation and job)
 */
return [
    'enquiries' => ['module' => 'sales.enquiries', 'users' => ['user_id', 'handled_by'], 'salespersons' => ['salesperson_id']],
    'quotations' => ['module' => 'sales.quotations', 'users' => ['user_id', 'prepared_by'], 'salespersons' => ['salesperson_id'], 'parent' => ['enquiries', 'enquiry_id']],
    'jobs' => ['module' => 'operations.jobs', 'users' => ['user_id', 'prepared_by'], 'salespersons' => ['salesperson_id'], 'parent' => ['quotations', 'quotation_id']],
    // the same customers / suppliers rule also limits their statements, aging and balance reports (they read these tables)
    'customers' => ['module' => 'customers.list', 'users' => ['user_id'], 'salespersons' => ['salesperson_id']],
    'suppliers' => ['module' => 'suppliers.list', 'users' => ['user_id'], 'salespersons' => ['salesperson_id']],
];

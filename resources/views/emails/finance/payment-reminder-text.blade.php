Dear {{ $customer }},

This is a friendly reminder about the following invoice(s). If you have already paid, please ignore this email.

@foreach($lines as $l)
{{ $l['no'] }} - due {{ $l['due'] }} ({{ $l['overdue_days'] ? 'overdue by ' . $l['overdue_days'] . ' day(s)' : 'due in ' . $l['due_in_days'] . ' day(s)' }}) - balance {{ $l['balance'] }}
@endforeach

Thank you,
{{ $company }}

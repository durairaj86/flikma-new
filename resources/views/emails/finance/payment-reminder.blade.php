<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Payment reminder</title></head>
<body style="margin:0;padding:0;background:#f3f5f9;font-family:Arial,'Helvetica Neue',Helvetica,sans-serif;color:#1f2937;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f3f5f9;padding:28px 12px;">
    <tr><td align="center">
        <table role="presentation" width="600" cellspacing="0" cellpadding="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 2px 10px rgba(16,24,40,.08);">
            <tr><td style="background:#0f766e;padding:20px 28px;"><span style="font-size:22px;font-weight:700;color:#ffffff;">{{ $company }}</span></td></tr>
            <tr><td style="padding:24px 28px 8px;font-size:15px;line-height:1.6;color:#374151;">
                Dear {{ $customer }},<br>
                this is a friendly reminder about the following invoice(s). If you have already paid, please ignore this email.
            </td></tr>
            <tr><td style="padding:0 28px;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="font-size:14px;border-collapse:collapse;">
                    <tr style="color:#6b7280;font-size:12px;text-transform:uppercase;">
                        <td style="padding:8px 0;border-bottom:2px solid #e5e7eb;">Invoice</td>
                        <td style="padding:8px 0;border-bottom:2px solid #e5e7eb;">Due date</td>
                        <td style="padding:8px 0;border-bottom:2px solid #e5e7eb;text-align:right;">Balance</td>
                    </tr>
                    @foreach($lines as $l)
                        <tr>
                            <td style="padding:10px 0;border-bottom:1px solid #e5e7eb;font-weight:700;">{{ $l['no'] }}</td>
                            <td style="padding:10px 0;border-bottom:1px solid #e5e7eb;color:{{ $l['overdue_days'] ? '#b91c1c' : '#374151' }};">
                                {{ $l['due'] }}<br>
                                <span style="font-size:12px;">{{ $l['overdue_days'] ? 'overdue by ' . $l['overdue_days'] . ' day(s)' : 'due in ' . $l['due_in_days'] . ' day(s)' }}</span>
                            </td>
                            <td style="padding:10px 0;border-bottom:1px solid #e5e7eb;text-align:right;font-weight:700;">{{ $l['balance'] }}</td>
                        </tr>
                    @endforeach
                </table>
            </td></tr>
            <tr><td style="padding:20px 28px 28px;font-size:14px;line-height:1.6;color:#374151;">Thank you,<br>{{ $company }}</td></tr>
            <tr><td style="background:#f9fafb;border-top:1px solid #e5e7eb;padding:14px 28px;font-size:12px;color:#9ca3af;">Sent with Flikma &middot; &copy; {{ date('Y') }}</td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>

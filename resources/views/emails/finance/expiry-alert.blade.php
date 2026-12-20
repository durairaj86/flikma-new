<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Expiring soon</title></head>
<body style="margin:0;padding:0;background:#f3f5f9;font-family:Arial,'Helvetica Neue',Helvetica,sans-serif;color:#1f2937;">
<!-- {{ $marker }} -->
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f3f5f9;padding:28px 12px;">
    <tr><td align="center">
        <table role="presentation" width="600" cellspacing="0" cellpadding="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 2px 10px rgba(16,24,40,.08);">
            <tr><td style="background:#0f766e;padding:20px 28px;"><span style="font-size:22px;font-weight:700;color:#ffffff;">Flikma</span></td></tr>
            <tr><td style="padding:24px 28px 8px;font-size:15px;line-height:1.6;color:#374151;">
                These documents and papers of <strong>{{ $company }}</strong> are about to expire:
            </td></tr>
            <tr><td style="padding:0 28px;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="font-size:14px;border-collapse:collapse;">
                    @foreach($items as $i)
                        <tr>
                            <td style="padding:10px 0;border-bottom:1px solid #e5e7eb;vertical-align:top;">
                                <div style="font-weight:700;">{{ $i['name'] }}</div>
                                <div style="color:#6b7280;font-size:12px;">{{ $i['what'] }}</div>
                            </td>
                            <td style="padding:10px 0;border-bottom:1px solid #e5e7eb;text-align:right;vertical-align:top;color:{{ $i['days'] <= 7 ? '#b91c1c' : '#374151' }};font-weight:700;">
                                {{ \Carbon\Carbon::parse($i['date'])->format('d-m-Y') }}<br><span style="font-size:12px;font-weight:400;">{{ $i['when'] }}</span>
                            </td>
                        </tr>
                    @endforeach
                </table>
            </td></tr>
            <tr><td style="padding:22px 28px 28px;"><a href="{{ url('/operation/documents') }}" style="display:inline-block;background:#0f766e;color:#ffffff;text-decoration:none;padding:10px 20px;border-radius:8px;font-weight:700;">Open Documents</a></td></tr>
            <tr><td style="background:#f9fafb;border-top:1px solid #e5e7eb;padding:14px 28px;font-size:12px;color:#9ca3af;">Sent with Flikma &middot; &copy; {{ date('Y') }}</td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
</head>
<body style="font-family: Arial, sans-serif; color: #0b1736; line-height: 1.6;">

    <h2 style="color: {{ ($ticket['type'] ?? '') === 'Issue' ? '#dc3545' : '#0d6efd' }};">
        {{ $ticket['type'] ?? '' }} {{ $ticket['number'] ?? '' }}: {{ $ticket['title'] ?? '' }}
    </h2>

    <table cellpadding="6" cellspacing="0">
        <tr>
            <td><strong>Company:</strong></td>
            <td>{{ $ticket['company'] ?? '' }} (#{{ $ticket['company_id'] ?? '' }})</td>
        </tr>
        <tr>
            <td><strong>Raised by:</strong></td>
            <td>{{ $ticket['user'] ?? '' }}@if($ticket['email'] ?? null) &lt;{{ $ticket['email'] }}&gt;@endif</td>
        </tr>
        <tr>
            <td><strong>Page:</strong></td>
            <td><a href="{{ $ticket['page_url'] ?? '' }}">{{ $ticket['page_title'] ?: ($ticket['page_url'] ?? '') }}</a></td>
        </tr>
        <tr>
            <td><strong>Raised:</strong></td>
            <td>{{ $ticket['raised_at'] ?? '' }}</td>
        </tr>
    </table>

    <p><strong>Details:</strong></p>
    <p style="background:#f4f8ff; padding:14px 18px; border-radius:8px; white-space:pre-wrap;">{{ $ticket['description'] ?? '' }}</p>

    @if(!empty($ticket['errors']))
        <p><strong>Errors on the page:</strong></p>
        <ul style="background:#fff4f4; padding:12px 30px; border-radius:8px; font-family:monospace; font-size:13px;">
            @foreach($ticket['errors'] as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    @if(!empty($ticket['image_urls']))
        <p><strong>Attached ({{ count($ticket['image_urls']) }}):</strong>
            @foreach($ticket['image_urls'] as $label => $url)
                <a href="{{ $url }}">{{ $label }}</a>@if(!$loop->last) · @endif
            @endforeach
        </p>
    @endif

    <p style="color:#8a93a6; font-size:12px; margin-top:24px;">
        Raised from the Flikma right bar. Browser: {{ $ticket['user_agent'] ?? '' }}
    </p>

</body>
</html>

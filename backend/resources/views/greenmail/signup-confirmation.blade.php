{{-- A sign-up form's confirmation email. It speaks for the customer's list, not for NAI TALK: no NAI TALK branding. --}}
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $listTitle }}</title>
</head>
<body style="margin:0;padding:0;background:#f3f5f7;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0f172a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f5f7;padding:24px 12px;">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border-radius:16px;">
<tr><td style="padding:32px 32px 8px;">
<p style="margin:0 0 4px;font-size:13px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#64748b;">{{ $listTitle }}</p>
<h1 style="margin:0 0 16px;font-size:22px;line-height:1.3;">Please confirm your subscription</h1>
<p style="margin:0 0 24px;font-size:15px;line-height:1.6;">Someone (hopefully you) asked to get emails from <strong>{{ $listTitle }}</strong> at this address. Click the button to confirm.</p>
<table role="presentation" cellpadding="0" cellspacing="0"><tr><td style="border-radius:10px;background:#15803d;">
<a href="{{ $confirmUrl }}" target="_blank" rel="noopener" style="display:inline-block;padding:13px 22px;font-size:15px;font-weight:700;color:#ffffff;text-decoration:none;">Yes, subscribe me</a>
</td></tr></table>
<p style="margin:24px 0 0;font-size:13px;line-height:1.6;color:#64748b;">If you didn't ask for this, ignore this email and you won't hear from us. The link works for 7 days.</p>
</td></tr>
<tr><td style="padding:24px 32px 28px;">
<p style="margin:0;font-size:12px;line-height:1.6;color:#94a3b8;">Questions? Reply to this email to reach {{ $owner }}.</p>
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>

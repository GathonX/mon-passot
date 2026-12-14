@php
    $label = 'padding:8px 12px 8px 0;font:600 14px Arial,sans-serif;color:#1f5e4a;white-space:nowrap;vertical-align:top;';
    $value = 'padding:8px 0;font:14px Arial,sans-serif;color:#0d1f1a;';
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Nouveau message de contact</title>
</head>
<body style="margin:0;padding:0;background:#e8efeb;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#e8efeb;padding:24px 12px;"><tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:14px;overflow:hidden;">
    <tr><td style="background:#0d1f1a;padding:30px 28px;text-align:center;border-bottom:4px solid #d9a441;">
        <div style="font:700 12px Arial,sans-serif;letter-spacing:3px;color:#4ade80;text-transform:uppercase;">Mont Passot · Nosy Be</div>
        <h1 style="margin:10px 0 0;font:700 22px Arial,sans-serif;color:#ffffff;">Nouveau message de contact</h1>
    </td></tr>
    <tr><td style="padding:28px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
            <tr><td style="{{ $label }}">Nom :</td><td style="{{ $value }}">{{ $contactMessage->name }}</td></tr>
            <tr><td style="{{ $label }}">E-mail :</td><td style="{{ $value }}"><a href="mailto:{{ $contactMessage->email }}" style="color:#1f5e4a;">{{ $contactMessage->email }}</a></td></tr>
            <tr><td style="{{ $label }}">Sujet :</td><td style="{{ $value }}">{{ $contactMessage->subject }}</td></tr>
            @if ($languageName)
                <tr><td style="{{ $label }}">Langue :</td><td style="{{ $value }}">{{ $languageName }}</td></tr>
            @endif
            <tr><td style="{{ $label }}">Reçu le :</td><td style="{{ $value }}">{{ $receivedAt->format('d/m/Y à H:i') }}</td></tr>
            <tr><td colspan="2" style="padding:18px 0 6px;font:600 12px Arial,sans-serif;color:#1f5e4a;text-transform:uppercase;letter-spacing:1px;">Message</td></tr>
            <tr><td colspan="2" style="padding:16px 18px;background:#f0f7f3;border-left:4px solid #4ade80;border-radius:6px;font:15px/1.7 Arial,sans-serif;color:#0d1f1a;">{!! nl2br(e($contactMessage->message)) !!}</td></tr>
        </table>
        <p style="text-align:center;margin:28px 0 0;">
            <a href="mailto:{{ $contactMessage->email }}?subject={{ rawurlencode('Re: '.$contactMessage->subject) }}" style="display:inline-block;background:#4ade80;color:#0d1f1a;padding:13px 30px;border-radius:8px;font:700 14px Arial,sans-serif;text-decoration:none;">Répondre à {{ $contactMessage->name }}</a>
        </p>
    </td></tr>
    <tr><td style="background:#f0f7f3;padding:18px 28px;text-align:center;font:12px/1.6 Arial,sans-serif;color:#6b8d7d;">
        Message envoyé depuis le formulaire du site Mont Passot<br>Mont Passot — Nosy Be, Madagascar · +261 32 03 316 56
    </td></tr>
</table>
</td></tr></table>
</body>
</html>

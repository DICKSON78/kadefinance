<!DOCTYPE html>
<html lang="en">
<head><meta name="color-scheme" content="only light"><meta charset="UTF-8"></head>
<body style="margin:0;padding:0;background:#f4f4f5;font-family:Arial,Helvetica,sans-serif;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f5;padding:24px 0;">
        <tr><td align="center">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:8px;overflow:hidden;">
                <tr><td style="background:#2F5D5B;padding:20px 28px;color:#ffffff;font-size:20px;font-weight:bold;">{{ $institution }}</td></tr>
                <tr><td style="padding:28px;line-height:1.6;color:#27272a;font-size:15px;">
                    <p style="margin:0 0 16px;font-weight:bold;">{{ $heading }}</p>
                    <div>{!! nl2br(e($text)) !!}</div>
                </td></tr>
            </table>
        </td></tr>
    </table>
</body>
</html>

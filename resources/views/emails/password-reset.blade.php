<!DOCTYPE html>
<html lang="en">
<head><meta name="color-scheme" content="only light">
    <meta charset="UTF-8">
</head>
<body style="margin:0;padding:0;background:#f4f4f5;font-family:Arial,Helvetica,sans-serif;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f5;padding:24px 0;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:8px;overflow:hidden;">
                    <tr>
                        <td style="background:#2F5D5B;padding:20px 28px;color:#ffffff;">
                            <span style="font-size:20px;font-weight:bold;">FedhaDesk</span>
                            <span style="float:right;font-size:12px;opacity:.85;">Password Reset</span>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;line-height:1.6;color:#27272a;">
                            <p>Hello <strong>{{ $name }}</strong>,</p>
                            <p>We received a request to reset the password for your FedhaDesk account.
                               Click the button below within the next <strong>60 minutes</strong> to choose a new password.</p>

                            <p style="text-align:center;margin:28px 0;">
                                <a href="{{ $resetUrl }}" style="display:inline-block;background:#2F5D5B;color:#ffffff;text-decoration:none;padding:13px 34px;border-radius:6px;font-weight:bold;">Reset Password</a>
                            </p>

                            <p style="font-size:13px;">If the button does not work, copy and paste this link into your browser:</p>
                            <p style="font-size:12px;color:#71717a;word-break:break-all;">{{ $resetUrl }}</p>

                            <p style="font-size:13px;color:#71717a;margin-top:28px;">
                                If you did not request a password reset, no further action is needed — you can safely ignore this email.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
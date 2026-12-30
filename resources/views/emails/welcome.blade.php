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
                        <td style="background:#800020;padding:20px 28px;color:#ffffff;">
                            <span style="font-size:20px;font-weight:bold;">FedhaDesk</span>
                            <span style="float:right;font-size:12px;opacity:.85;">Welcome</span>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;line-height:1.6;color:#27272a;">
                            <p>Dear <strong>{{ $name }}</strong>,</p>
                            <p>Welcome to <strong>FedhaDesk</strong>! Your institution
                               <strong>{{ $institutionName }}</strong> is now live and your
                               <strong>5-day free trial</strong> has started.</p>

                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:20px 0;background:#fafafa;border:1px solid #e4e4e7;border-radius:6px;">
                                <tr>
                                    <td style="padding:12px 16px;font-size:13px;color:#71717a;width:50%;">Trial access until</td>
                                    <td style="padding:12px 16px;font-size:15px;font-weight:bold;color:#800020;">{{ optional($trialEndsAt)->format('d M Y') ?: '—' }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:12px 16px;font-size:13px;color:#71717a;width:50%;">Included</td>
                                    <td style="padding:12px 16px;font-size:15px;font-weight:bold;color:#18181b;">Members, Loans &amp; Savings</td>
                                </tr>
                            </table>

                            <p>Please verify your email address so we can keep your account secure:</p>

                            <p style="text-align:center;margin:28px 0;">
                                <a href="{{ $verifyUrl }}" style="display:inline-block;background:#800020;color:#ffffff;text-decoration:none;padding:13px 34px;border-radius:6px;font-weight:bold;">Verify Email Address</a>
                            </p>

                            <p style="font-size:13px;color:#71717a;">
                                Start adding members, disbursing loans and collecting savings right away.
                                When your trial ends, simply choose a plan from the Billing page to continue without interruption.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
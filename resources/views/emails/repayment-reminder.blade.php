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
                            <span style="float:right;font-size:12px;opacity:.85;">Repayment Reminder</span>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;line-height:1.6;color:#27272a;">
                            <p>Dear <strong>{{ $clientName }}</strong>,</p>
                            <p>This is a friendly reminder that an installment for your loan
                               <strong>{{ $loanNo }}</strong> is now due.</p>

                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:20px 0;background:#fafafa;border:1px solid #e4e4e7;border-radius:6px;">
                                <tr>
                                    <td style="padding:12px 16px;font-size:13px;color:#71717a;width:50%;">Installment Amount</td>
                                    <td style="padding:12px 16px;font-size:15px;font-weight:bold;color:#2F5D5B;">TZS {{ number_format($installmentAmount, 0) }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:12px 16px;font-size:13px;color:#71717a;width:50%;">Due Date</td>
                                    <td style="padding:12px 16px;font-size:15px;font-weight:bold;color:#18181b;">{{ $dueDate }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:12px 16px;font-size:13px;color:#71717a;width:50%;">Outstanding Balance</td>
                                    <td style="padding:12px 16px;font-size:15px;font-weight:bold;color:#18181b;">TZS {{ number_format($outstandingBalance, 0) }}</td>
                                </tr>
                            </table>

                            <p style="font-size:14px;">Please ensure payment is made before the due date to avoid
                               interest penalties and to keep your credit record clean.</p>

                            <p style="font-size:13px;color:#71717a;margin-top:28px;">
                                This is an automated message, please do not reply to this email.
                                For assistance contact your loan officer or your nearest branch.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
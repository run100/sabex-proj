<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Confirm your Steal a Brainrot email alerts</title>
</head>
<body style="margin:0;padding:0;background:#0f172a;color:#e2e8f0;font-family:Lato, Helvetica, Arial, sans-serif;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#0f172a;">
    <tr>
      <td align="center" style="padding:32px 16px;">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:540px;background:#020617;border:1px solid #1e293b;border-radius:12px;overflow:hidden;">
          <tr>
            <td style="padding:20px 24px;border-bottom:1px solid #1e293b;">
              <table role="presentation" cellspacing="0" cellpadding="0">
                <tr>
                  <td style="vertical-align:middle;padding-right:12px;">
                    <img src="https://sabexistcount.com/uploads/images/sab/favicon-512.png" width="40" height="40" alt="SABExistCount" style="display:block;border:0;width:40px;height:40px;border-radius:8px;">
                  </td>
                  <td style="vertical-align:middle;">
                    <p style="margin:0;font-size:16px;font-weight:700;line-height:1.2;color:#f8fafc;">SABExistCount</p>
                    <p style="margin:4px 0 0;font-size:12px;letter-spacing:0.12em;text-transform:uppercase;color:#67e8f9;">Email Alerts</p>
                  </td>
                </tr>
              </table>
            </td>
          </tr>
          <tr>
            <td style="padding:28px 24px 12px;">
              <p style="margin:0 0 8px;font-size:12px;letter-spacing:0.08em;text-transform:uppercase;color:#67e8f9;">Confirm Subscription</p>
              <h1 style="margin:0 0 14px;font-size:22px;line-height:1.3;font-weight:700;color:#f8fafc;">Confirm your Steal a Brainrot alerts</h1>
              <p style="margin:0 0 18px;font-size:15px;line-height:1.6;color:#cbd5e1;">
                Click below to activate alerts for <strong style="color:#f8fafc;">{{ $email }}</strong>. This confirmation link expires in 24 hours.
              </p>
              @if(!empty($topicLabels))
              <div style="margin:0 0 22px;padding:14px 16px;background:#0f172a;border:1px solid #1e293b;border-radius:8px;">
                <p style="margin:0 0 8px;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.06em;color:#94a3b8;">Selected Topics</p>
                <ul style="margin:0;padding-left:18px;color:#e2e8f0;font-size:14px;line-height:1.6;">
                  @foreach($topicLabels as $label)
                  <li style="margin-bottom:4px;">{{ $label }}</li>
                  @endforeach
                </ul>
              </div>
              @endif
            </td>
          </tr>
          <tr>
            <td style="padding:0 24px 24px;" align="left">
              <a href="{{ $confirmUrl }}" style="display:inline-block;background:#0891b2;color:#ecfeff;font-size:15px;font-weight:700;text-decoration:none;padding:12px 22px;border-radius:8px;">Confirm Email Alerts</a>
            </td>
          </tr>
          <tr>
            <td style="padding:0 24px 24px;">
              <p style="margin:0 0 8px;font-size:13px;line-height:1.6;color:#94a3b8;">If the button does not open, paste this link into your browser:</p>
              <p style="margin:0;font-size:12px;line-height:1.6;word-break:break-all;color:#67e8f9;">{{ $confirmUrl }}</p>
            </td>
          </tr>
          <tr>
            <td style="padding:0 24px 24px;">
              <p style="margin:0;font-size:13px;line-height:1.6;color:#94a3b8;">If you did not request this subscription, simply ignore this email — your address will not be added.</p>
            </td>
          </tr>
          <tr>
            <td style="padding:16px 24px;border-top:1px solid #1e293b;">
              <p style="margin:0;font-size:12px;line-height:1.5;color:#64748b;">SABExistCount · sabexistcount.com</p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>

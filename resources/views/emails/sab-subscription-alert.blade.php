<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ $headline }}</title>
</head>
<body style="margin:0;padding:0;background:#0f172a;color:#e2e8f0;font-family:Lato, Helvetica, Arial, sans-serif;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#0f172a;">
    <tr>
      <td align="center" style="padding:32px 16px;">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#020617;border:1px solid #1e293b;border-radius:12px;overflow:hidden;">
          <tr>
            <td style="padding:20px 24px;border-bottom:1px solid #1e293b;">
              <table role="presentation" cellspacing="0" cellpadding="0">
                <tr>
                  <td style="vertical-align:middle;padding-right:12px;">
                    <img src="https://sabexistcount.com/uploads/images/sab/favicon-512.png" width="40" height="40" alt="SABExistCount" style="display:block;border:0;width:40px;height:40px;border-radius:8px;">
                  </td>
                  <td style="vertical-align:middle;">
                    <p style="margin:0;font-size:16px;font-weight:700;line-height:1.2;color:#f8fafc;">SABExistCount</p>
                    <p style="margin:4px 0 0;font-size:12px;letter-spacing:0.12em;text-transform:uppercase;color:#67e8f9;">{{ $eyebrow }}</p>
                  </td>
                </tr>
              </table>
            </td>
          </tr>
          <tr>
            <td style="padding:28px 24px 14px;">
              <h1 style="margin:0 0 14px;font-size:22px;line-height:1.35;font-weight:700;color:#f8fafc;">{{ $headline }}</h1>
              <p style="margin:0 0 18px;font-size:15px;line-height:1.65;color:#cbd5e1;">{{ $intro }}</p>
              @if(!empty($bullets))
              <div style="margin:0 0 22px;padding:14px 16px;background:#0f172a;border:1px solid #1e293b;border-radius:8px;">
                <ul style="margin:0;padding-left:18px;color:#e2e8f0;font-size:14px;line-height:1.65;">
                  @foreach($bullets as $bullet)
                  <li style="margin-bottom:6px;">{{ $bullet }}</li>
                  @endforeach
                </ul>
              </div>
              @endif
            </td>
          </tr>
          <tr>
            <td style="padding:0 24px 28px;" align="left">
              <a href="{{ $ctaUrl }}" style="display:inline-block;background:#0891b2;color:#ecfeff;font-size:15px;font-weight:700;text-decoration:none;padding:12px 22px;border-radius:8px;">{{ $ctaLabel }}</a>
            </td>
          </tr>
          <tr>
            <td style="padding:16px 24px;border-top:1px solid #1e293b;">
              <p style="margin:0 0 6px;font-size:12px;line-height:1.5;color:#64748b;">
                You received this email because you confirmed <strong style="color:#94a3b8;">{{ $topicLabel }}</strong> on SABExistCount.
              </p>
              <p style="margin:0;font-size:12px;line-height:1.5;color:#64748b;">
                <a href="{{ $unsubscribeTopicUrl }}" style="color:#67e8f9;text-decoration:underline;">Unsubscribe from {{ $topicLabel }}</a>
                &nbsp;·&nbsp;
                <a href="{{ $unsubscribeAllUrl }}" style="color:#94a3b8;text-decoration:underline;">Unsubscribe from all emails</a>
              </p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>

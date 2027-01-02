<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>{{ $heading }} — SABExistCount</title>
  <style>
    body { margin:0; background:#020617; color:#e2e8f0; font-family:system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif; }
    .sab-sub-shell { max-width:580px; margin:3.5rem auto; padding:0 1rem; }
    .sab-sub-box { background:#0f172a; border:1px solid rgba(148,163,184,0.2); border-radius:16px; padding:1.75rem; box-shadow:0 20px 50px rgba(2,6,23,0.6); }
    .sab-sub-brand { display:inline-flex; align-items:center; gap:0.6rem; color:#f8fafc; text-decoration:none; font-weight:800; font-size:0.95rem; margin-bottom:1.25rem; }
    .sab-sub-badge { display:inline-block; padding:0.2rem 0.65rem; border-radius:9999px; font-size:0.72rem; font-weight:800; letter-spacing:0.06em; text-transform:uppercase; margin-bottom:0.75rem; }
    .sab-sub-badge.is-ok { background:rgba(16,185,129,0.16); color:#6ee7b7; border:1px solid rgba(16,185,129,0.35); }
    .sab-sub-badge.is-warn { background:rgba(245,158,11,0.16); color:#fcd34d; border:1px solid rgba(245,158,11,0.35); }
    .sab-sub-badge.is-err { background:rgba(239,68,68,0.16); color:#fca5a5; border:1px solid rgba(239,68,68,0.35); }
    h1 { margin:0 0 0.65rem; font-size:1.45rem; line-height:1.3; color:#f8fafc; }
    p.lead { margin:0 0 1.25rem; font-size:0.95rem; line-height:1.6; color:#cbd5e1; }
    .sab-sub-list { margin:0 0 1.35rem; padding:0.85rem 1rem; background:rgba(2,6,23,0.65); border:1px solid rgba(148,163,184,0.15); border-radius:10px; }
    .sab-sub-list h2 { margin:0 0 0.5rem; font-size:0.75rem; text-transform:uppercase; letter-spacing:0.06em; color:#94a3b8; }
    .sab-sub-list ul { margin:0; padding-left:1.2rem; font-size:0.9rem; line-height:1.6; color:#e2e8f0; }
    .sab-sub-actions { display:flex; flex-wrap:wrap; gap:0.6rem; margin-top:1.25rem; }
    .sab-sub-btn { display:inline-flex; align-items:center; justify-content:center; padding:0.6rem 1.05rem; border-radius:10px; font-size:0.875rem; font-weight:700; text-decoration:none; cursor:pointer; border:1px solid transparent; }
    .sab-sub-btn.is-primary { background:#0891b2; color:#ecfeff; }
    .sab-sub-btn.is-danger { background:#dc2626; color:#fef2f2; }
    .sab-sub-btn.is-ghost { background:rgba(15,23,42,0.9); color:#cbd5e1; border-color:rgba(148,163,184,0.28); }
  </style>
</head>
<body>
  <main class="sab-sub-shell">
    <div class="sab-sub-box">
      <a href="/" class="sab-sub-brand">SABExistCount</a>
      <div>
        @if($state === 'confirmed')
          <span class="sab-sub-badge is-ok">Active</span>
        @elseif($state === 'unsubscribe_prompt')
          <span class="sab-sub-badge is-warn">Confirm Action</span>
        @elseif($state === 'unsubscribed')
          <span class="sab-sub-badge is-ok">Updated</span>
        @else
          <span class="sab-sub-badge is-err">Invalid Link</span>
        @endif
      </div>

      <h1>{{ $heading }}</h1>
      <p class="lead">{{ $lead }}</p>

      @if(!empty($topics))
      <div class="sab-sub-list">
        <h2>Active Alert Topics</h2>
        <ul>
          @foreach($topics as $tKey)
          <li><strong>{{ $topicMeta[$tKey]['label'] ?? $tKey }}</strong> — {{ $topicMeta[$tKey]['desc'] ?? '' }}</li>
          @endforeach
        </ul>
      </div>
      @endif

      @if($state === 'unsubscribe_prompt')
      <div class="sab-sub-actions">
        <form method="POST" action="/email-subscriptions/unsubscribe?token={{ urlencode($token) }}">
          <input type="hidden" name="topic" value="{{ $targetTopic }}">
          <button type="submit" class="sab-sub-btn is-danger">Unsubscribe from {{ $targetLabel }}</button>
        </form>
        @if($targetTopic !== 'all')
        <form method="POST" action="/email-subscriptions/unsubscribe?token={{ urlencode($token) }}">
          <input type="hidden" name="topic" value="all">
          <button type="submit" class="sab-sub-btn is-ghost">Unsubscribe from all SAB emails</button>
        </form>
        @endif
      </div>
      @elseif($state === 'unsubscribed' && !empty($topics) && !empty($token))
      <div class="sab-sub-actions">
        <form method="POST" action="/email-subscriptions/unsubscribe?token={{ urlencode($token) }}">
          <input type="hidden" name="topic" value="all">
          <button type="submit" class="sab-sub-btn is-ghost">Also unsubscribe from remaining topics</button>
        </form>
      </div>
      @endif

      <nav class="sab-sub-actions" aria-label="Return to SAB tools">
        <a href="/wiki/admin-abuse" class="sab-sub-btn is-primary">Admin Abuse Timer</a>
        <a href="/sab-value-list" class="sab-sub-btn is-ghost">SAB Values</a>
        <a href="/steal-a-brainrot-codes" class="sab-sub-btn is-ghost">SAB Codes</a>
      </nav>
    </div>
  </main>
</body>
</html>

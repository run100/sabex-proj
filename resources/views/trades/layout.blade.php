<!DOCTYPE html>
<html lang="{{ \App\Services\Seo\SabRenderService::localeHreflang($locale ?? 'en') }}" class="dark">
<head>
@include('seo.sab.partials._head')
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="preload" href="/static/fonts/lato/lato-latin-400.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/static/fonts/lato/lato-latin-700.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/static/css/sab-trades.css?v={{ filemtime(public_path('static/css/sab-trades.css')) }}">
</head>
<body class="trades-app">
@include('seo.sab.partials._header')
@include('trades.partials.header-extras')
@include('seo.sab.partials._wiki-drawer')
<main class="max-w-7xl mx-auto px-3 pt-4 pb-8 sm:px-4">
  @if(session('trade_status'))
    <p class="mb-4 rounded border px-4 py-3 text-sm" style="border-color:#0e7490;background:rgba(14,116,144,.16);color:#67e8f9">{{ session('trade_status') }}</p>
  @endif
  @if(session('trade_error'))
    <p class="mb-4 rounded border border-rose-800/50 bg-slate-900 px-4 py-3 text-sm text-rose-100">{{ session('trade_error') }}</p>
  @endif
  @yield('content')
</main>
@include('seo.sab.partials._bottom-nav')
@include('seo.sab.partials._footer')
<div id="trades-ui"></div>
<button class="sab-back-to-top" type="button" aria-label="Back to top" data-sab-back-to-top>
  <svg aria-hidden="true" viewBox="0 0 24 24" focusable="false">
    <path d="M12 5.5 5.5 12l1.4 1.4 4.1-4.1V19h2V9.3l4.1 4.1 1.4-1.4L12 5.5Z" />
  </svg>
</button>
<svg hidden aria-hidden="true" style="position:absolute;width:0;height:0;overflow:hidden">
  <symbol id="trades-icon-offer" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
    <path stroke-linecap="round" stroke-linejoin="round" d="M7 8h11l-3-3M17 16H6l3 3"/>
  </symbol>
  <symbol id="trades-icon-want" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
    <path stroke-linecap="round" stroke-linejoin="round" d="M12 20s-7-4.4-7-10a4.2 4.2 0 0 1 7-3 4.2 4.2 0 0 1 7 3c0 5.6-7 10-7 10Z"/>
  </symbol>
  <symbol id="trades-icon-value" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
    <path stroke-linecap="round" stroke-linejoin="round" d="M20 12H4M7 8 4 12l3 4M17 8l3 4-3 4"/>
  </symbol>
  <symbol id="trades-icon-demand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
    <path stroke-linecap="round" stroke-linejoin="round" d="M4 17 10 11l4 4 6-8"/><path stroke-linecap="round" d="M14 7h6v6"/>
  </symbol>
  <symbol id="trades-icon-status-pending" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l2.5 1.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
  </symbol>
  <symbol id="trades-icon-status-completed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
    <circle cx="12" cy="12" r="9"/><path stroke-linecap="round" stroke-linejoin="round" d="m8 12.5 2.5 2.5L16 9"/>
  </symbol>
  <symbol id="trades-icon-status-danger" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
    <circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M15 9 9 15M9 9l6 6"/>
  </symbol>
</svg>
<script src="/static/js/trades-ui.js?v={{ filemtime(public_path('static/js/trades-ui.js')) }}" defer></script>
@yield('scripts')
<script src="/static/js/sab-nav-auth.js?v={{ filemtime(public_path('static/js/sab-nav-auth.js')) }}" defer></script>
<script src="/static/js/trades-card.js?v={{ filemtime(public_path('static/js/trades-card.js')) }}" defer></script>
<script src="/static/js/trades-toast.js?v={{ filemtime(public_path('static/js/trades-toast.js')) }}" defer></script>
<script>
  (function () {
    var button = document.querySelector('[data-sab-back-to-top]');
    if (!button) return;

    var ticking = false;
    var threshold = 360;

    function updateVisibility() {
      button.classList.toggle('is-visible', window.scrollY > threshold);
      ticking = false;
    }

    function requestVisibilityUpdate() {
      if (ticking) return;
      ticking = true;
      window.requestAnimationFrame(updateVisibility);
    }

    button.addEventListener('click', function () {
      window.scrollTo({ top: 0, behavior: 'smooth' });
    });

    updateVisibility();
    window.addEventListener('scroll', requestVisibilityUpdate, { passive: true });
  })();
</script>
</body>
</html>

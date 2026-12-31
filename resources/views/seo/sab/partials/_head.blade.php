<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<link rel="dns-prefetch" href="https://www.googletagmanager.com" />
<link rel="dns-prefetch" href="https://www.clarity.ms" />
<link rel="preconnect" href="https://pagead2.googlesyndication.com" crossorigin />
<link rel="dns-prefetch" href="https://pagead2.googlesyndication.com" />

<title>{{ $seoTitle }}</title>
<meta name="description" content="{{ $seoDescription }}" />
@php $keywords = $seoKeywords ?? ($t['meta_keywords'] ?? ''); @endphp
@if($keywords !== '')
<meta name="keywords" content="{{ $keywords }}" />
@endif
<meta name="robots" content="{{ $robots ?? 'index,follow,max-image-preview:large' }}" />
<meta name="theme-color" content="#020617" />
<link rel="canonical" href="{{ $canonical }}" />
@foreach($hreflangLinks as $lang => $href)
<link rel="alternate" hreflang="{{ $lang }}" href="{{ $href }}" />
@endforeach
<link rel="icon" href="/uploads/images/sab/favicon.ico" sizes="any" />
<link rel="icon" type="image/png" href="/uploads/images/sab/favicon-512.png" sizes="512x512" />
<link rel="apple-touch-icon" href="/uploads/images/sab/apple-touch-icon.png" />

<meta property="og:type" content="{{ $ogType ?? 'website' }}" />
<meta property="og:locale" content="{{ \App\Services\Seo\SabRenderService::ogLocaleCode($locale ?? 'en') }}" />
@if(!empty($articlePublishedTime))
<meta property="article:published_time" content="{{ $articlePublishedTime }}" />
@endif
@if(!empty($articleModifiedTime))
<meta property="article:modified_time" content="{{ $articleModifiedTime }}" />
@endif
<meta property="og:title" content="{{ $seoTitle }}" />
<meta property="og:description" content="{{ $seoDescription }}" />
<meta property="og:url" content="{{ $canonical }}" />
<meta property="og:site_name" content="SAB Exist Count" />
<meta property="og:image" content="{{ $ogImage ?? 'https://sabexistcount.com/static/img/og-image.png' }}" />
<meta property="og:image:secure_url" content="{{ $ogImage ?? 'https://sabexistcount.com/static/img/og-image.png' }}" />
<meta property="og:image:width" content="1200" />
<meta property="og:image:height" content="630" />
<meta property="og:image:alt" content="{{ $ogImageAlt ?? 'SAB Exist Count tracker showing known Steal a Brainrot counts and rarity signals.' }}" />

<meta name="twitter:card" content="summary_large_image" />
<meta name="twitter:title" content="{{ $seoTitle }}" />
<meta name="twitter:description" content="{{ $seoDescription }}" />
<meta name="twitter:image" content="{{ $ogImage ?? 'https://sabexistcount.com/static/img/twitter-image.png' }}" />
<meta name="twitter:image:alt" content="{{ $ogImageAlt ?? 'SAB Exist Count tracker showing known Steal a Brainrot counts and rarity signals.' }}" />

<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
  gtag('config', 'G-XL8FPK8RZK');
  (function(){
    function loadGtag(){
      if (window.__sabGtagLoaded) return;
      window.__sabGtagLoaded = true;
      var s = document.createElement('script');
      s.async = true;
      s.src = 'https://www.googletagmanager.com/gtag/js?id=G-XL8FPK8RZK';
      document.head.appendChild(s);
    }
    function scheduleGtag(){
      if ('requestIdleCallback' in window) {
        window.requestIdleCallback(loadGtag, { timeout: 1500 });
      } else {
        window.setTimeout(loadGtag, 1200);
      }
    }
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', scheduleGtag, { once: true });
    } else {
      scheduleGtag();
    }
  })();
</script>

{{-- Microsoft Clarity --}}
<script type="text/javascript">
    (function () {
        function loadClarity() {
            if (window.__sabClarityLoaded) return;
            window.__sabClarityLoaded = true;
            var c = window;
            var l = document;
            var a = 'clarity';
            var r = 'script';
            var i = 'wopc01npsc';
            c[a] = c[a] || function () { (c[a].q = c[a].q || []).push(arguments); };
            var t = l.createElement(r);
            t.async = 1;
            t.src = 'https://www.clarity.ms/tag/' + i;
            var y = l.getElementsByTagName(r)[0];
            y.parentNode.insertBefore(t, y);
        }

        function scheduleClarity() {
            if ('requestIdleCallback' in window) {
                window.requestIdleCallback(loadClarity, { timeout: 3000 });
            } else {
                window.setTimeout(loadClarity, 2000);
            }
        }

        if (document.readyState === 'complete') {
            scheduleClarity();
        } else {
            window.addEventListener('load', scheduleClarity, { once: true });
        }
    })();
</script>

<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-4457622474147266"
        crossorigin="anonymous"></script>

@php
  static $sabTokensInlineCss = null;
  if ($sabTokensInlineCss === null) {
    $tokensPath = public_path('static/css/sab-tokens.css');
    $sabTokensInlineCss = is_file($tokensPath) ? trim((string) file_get_contents($tokensPath)) : '';
  }
@endphp
@if($sabTokensInlineCss !== '')
<style>{!! $sabTokensInlineCss !!}</style>
@endif
@php
  $mainCssHref = $cssHref ?? \App\Services\Seo\SabRenderService::CSS_HREF_LARAVEL;
  $mainCssPath = public_path(ltrim($mainCssHref, '/'));
  $mainCssVer = is_file($mainCssPath) ? '?v='.filemtime($mainCssPath) : '';
@endphp
<link rel="stylesheet" href="{{ $mainCssHref }}{{ $mainCssVer }}" />
<link rel="stylesheet" href="/static/css/sab-chrome.css?v={{ filemtime(public_path('static/css/sab-chrome.css')) }}" />

{!! $websiteJsonLd ?? '' !!}
@isset($jsonLd)
{!! $jsonLd !!}
@endisset
@stack('head')

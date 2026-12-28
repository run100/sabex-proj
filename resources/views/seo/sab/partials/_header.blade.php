@php
  $urlPrefix = $urlPrefix ?? '';
  $sabHomeHref = $urlPrefix === '' ? '/' : $urlPrefix;
  $wwwOrigin = rtrim(\App\Support\SabHost::origin('www'), '/');
  $onWwwHost = request()->getHost() === \App\Support\SabHost::host('www');
  $tradeBase = $onWwwHost ? '' : $wwwOrigin;
  $loginHref = \App\Support\TradePresenter::wwwUrl('/auth/roblox');
  $englishPrefix = $productUrlPrefix
    ?? (str_starts_with((string) ($urlPrefix ?? ''), '/seo/sab/preview') ? '/seo/sab/preview' : '');
  $wikiBasePrefix = rtrim((string) $englishPrefix, '/');
  $navNewsHref = $wikiBasePrefix.'/news';
  $tradingPath = '/'.trim(request()->path(), '/');
  $tradingNavActive = $tradingPath === \App\Support\TradePaths::marketplace()
    || str_starts_with($tradingPath, \App\Support\TradePaths::marketplace().'/');
  $valuesHref = rtrim((string) $urlPrefix, '/').'/'.\App\Services\Seo\SabRenderService::PAGE_VALUE_LIST;
  $calcHref = rtrim((string) $urlPrefix, '/').'/'.\App\Services\Seo\SabRenderService::PAGE_TRADING_CALCULATOR;
  $guidesHref = $wikiBasePrefix.'/'.\App\Services\Seo\SabRenderService::PAGE_WIKI;
  $adminAbusePath = '/'.\App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_ADMIN_ABUSE;
  $adminAbuseHref = $wikiBasePrefix.$adminAbusePath;
  $valueChangesHref = $wikiBasePrefix.'/'.\App\Services\Seo\SabRenderService::PAGE_VALUE_CHANGES;
  $navCodesHref = rtrim((string) $urlPrefix, '/').'/'.\App\Services\Seo\SabRenderService::PAGE_CODES;
  $existCountListHref = rtrim((string) $urlPrefix, '/').'/'.\App\Services\Seo\SabRenderService::PAGE_EXIST_COUNTS_LIST;
  $createTradeHref = $tradeBase.\App\Support\TradePaths::create();
  $viewTradesHref = $tradeBase.\App\Support\TradePaths::marketplace();
  $viewOffersHref = $tradeBase.\App\Support\TradePaths::pending();
  $valuesActive = str_contains($tradingPath, \App\Services\Seo\SabRenderService::PAGE_VALUE_LIST);
  $calcActive = str_contains($tradingPath, \App\Services\Seo\SabRenderService::PAGE_TRADING_CALCULATOR);
  $adminAbuseActive = ($wikiPageSlug ?? '') === \App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_ADMIN_ABUSE
    || preg_match('#^(?:/seo/sab/preview)?/wiki/admin-abuse(?:\.html)?(?:/|$)#', $tradingPath) === 1;
  $guidesActive = (
    $tradingPath === '/wiki'
    || str_starts_with($tradingPath, '/wiki/')
    || $tradingPath === '/seo/sab/preview/wiki'
    || str_starts_with($tradingPath, '/seo/sab/preview/wiki/')
  ) && ! $adminAbuseActive;
  $newsActive = str_contains($tradingPath, '/news');
  $codesActive = str_contains($tradingPath, \App\Services\Seo\SabRenderService::PAGE_CODES);
  $valueChangesActive = str_contains($tradingPath, \App\Services\Seo\SabRenderService::PAGE_VALUE_CHANGES);
  $existCountListActive = str_contains($tradingPath, \App\Services\Seo\SabRenderService::PAGE_EXIST_COUNTS_LIST);
  $wikiDropdownActive = $guidesActive || $codesActive || $newsActive || $valueChangesActive;
  $wikiPageSlugValue = (string) ($wikiPageSlug ?? '');
  $wikiExactPathActive = static function (string $slug) use ($tradingPath, $wikiPageSlugValue): bool {
    if ($wikiPageSlugValue !== '' && $wikiPageSlugValue === $slug) {
      return true;
    }
    $escaped = preg_quote(ltrim($slug, '/'), '#');

    return preg_match('#^(?:/seo/sab/preview)?/'.$escaped.'(?:\.html)?$#', $tradingPath) === 1;
  };
  $wikiNavItems = [
    ['href' => $guidesHref, 'label' => 'Wiki Hub', 'active' => $wikiExactPathActive(\App\Services\Seo\SabRenderService::PAGE_WIKI)],
    ['href' => $wikiBasePrefix.'/'.\App\Services\Seo\SabWikiPageDefinitions::PAGE_ALL_BRAINROTS, 'label' => 'All Brainrots', 'active' => $wikiExactPathActive(\App\Services\Seo\SabWikiPageDefinitions::PAGE_ALL_BRAINROTS)],
    ['href' => $wikiBasePrefix.'/'.\App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_REBIRTHS, 'label' => 'Rebirth List', 'active' => $wikiExactPathActive(\App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_REBIRTHS)],
    ['href' => $wikiBasePrefix.'/'.\App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_MUTATIONS, 'label' => 'Mutations', 'active' => $wikiExactPathActive(\App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_MUTATIONS)],
    ['href' => $wikiBasePrefix.'/'.\App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_TRAITS, 'label' => 'Traits', 'active' => $wikiExactPathActive(\App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_TRAITS)],
    ['href' => $wikiBasePrefix.'/'.\App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_LUCKY_BLOCKS, 'label' => 'Lucky Blocks', 'active' => $wikiExactPathActive(\App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_LUCKY_BLOCKS)],
    ['href' => $wikiBasePrefix.'/'.\App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_FUSIONS, 'label' => 'Fusions', 'active' => $wikiExactPathActive(\App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_FUSIONS)],
    ['href' => $wikiBasePrefix.'/'.\App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_RITUALS, 'label' => 'Rituals', 'active' => $wikiExactPathActive(\App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_RITUALS)],
  ];
  $headerLogo = !empty($calculatorOnly) && !empty($brand['logo_html'])
    ? $brand['logo_html']
    : 'SAB<span class="sab-brand-accent">ExistCount</span>.com';
  $isSabChristmas = \App\Support\SabSeasonalTheme::isChristmas(request());
@endphp
@if($isSabChristmas)
<div class="sab-xmas-snow" aria-hidden="true" data-sab-christmas-snow></div>
@endif
<header class="sab-site-header{{ $isSabChristmas ? ' sab-site-header--xmas' : '' }}" data-sab-site-header>
  @if($isSabChristmas)
  <div class="sab-xmas-decor" aria-hidden="true" data-sab-christmas-decor>
    <div class="sab-xmas-decor__glow"></div>
    <div class="sab-xmas-decor__frost"></div>
    <div class="sab-xmas-decor__lights"></div>
    <img src="/static/img/christmas-bough.svg" alt="" width="154" height="36" decoding="async" fetchpriority="low" draggable="false" class="sab-xmas-decor__bough sab-xmas-decor__bough--left" />
    <img src="/static/img/christmas-bough.svg" alt="" width="198" height="47" decoding="async" fetchpriority="low" draggable="false" class="sab-xmas-decor__bough sab-xmas-decor__bough--right" />
  </div>
  @endif
  <div class="sab-site-header__bar max-w-7xl mx-auto px-4">
    <div class="sab-site-header__brand">
      <button type="button" class="sab-wiki-drawer-trigger" data-wiki-drawer-open aria-expanded="false" aria-controls="sab-wiki-drawer" aria-label="Open menu">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
          <path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16"/>
        </svg>
      </button>
      <a href="{{ $sabHomeHref }}" class="sab-site-header__logo{{ $isSabChristmas ? ' sab-site-header__logo--xmas' : '' }}">
        @if($isSabChristmas)
        <span class="sab-logo-xmas" aria-hidden="true">
          <svg class="sab-logo-xmas__hat" viewBox="0 0 36 28" focusable="false">
            <path d="M5 19 C7 9, 16 3, 27 5 C24 8, 22 12, 22 17 Z" fill="#e11d48"/>
            <path d="M15 4.3 C20 3.7, 24 4.2, 27 5 C24 8, 22 12, 22 17 L18 17.5 C18 12, 16.8 7.5, 15 4.3 Z" fill="#be123c"/>
            <path d="M3 19.2 C8 16.8, 16 16.6, 23.5 18.2 C24.8 18.5, 25 21.4, 23.2 21.8 C16.2 20.5, 8.5 20.8, 3.6 22.4 C1.8 22.8, 1.4 19.9, 3 19.2 Z" fill="#f8fafc"/>
            <circle cx="28.5" cy="6.2" r="3.2" fill="#f8fafc"/>
          </svg>
          <svg class="sab-logo-xmas__sparkles" viewBox="0 0 180 34" focusable="false">
            <path d="M43 4.8 C47 3.5, 53 3.6, 57 5.2 C54.5 6.3, 52 5.4, 49.5 6.4 C47 5.3, 45 6.3, 43 4.8 Z" fill="#f8fafc" opacity=".9"/>
            <path d="M108 5.2 C112 4, 117 4.1, 120 5.5 C117.8 6.4, 115.4 5.6, 113.5 6.5 C111.3 5.6, 109.6 6.3, 108 5.2 Z" fill="#e0f2fe" opacity=".85"/>
            <path d="M84 1.5 L84.9 3.9 L87.3 4.8 L84.9 5.7 L84 8.1 L83.1 5.7 L80.7 4.8 L83.1 3.9 Z" fill="#fef08a"/>
            <path d="M154 24.5 L154.7 26.3 L156.5 27 L154.7 27.7 L154 29.5 L153.3 27.7 L151.5 27 L153.3 26.3 Z" fill="#bae6fd" opacity=".85"/>
          </svg>
        </span>
        @endif
        {!! $headerLogo !!}
      </a>
    </div>
    <nav class="sab-main-nav sab-main-nav--compact" aria-label="Compact navigation">
      <a href="{{ $valuesHref }}" class="sab-main-nav__link{{ $valuesActive ? ' is-active' : '' }}">Values</a>
      <a href="{{ $viewTradesHref }}" class="sab-main-nav__link{{ $tradingNavActive ? ' is-active' : '' }}">Trades</a>
      <a href="{{ $calcHref }}" class="sab-main-nav__link{{ $calcActive ? ' is-active' : '' }}">Calculator</a>
      @if(empty($calculatorOnly))
      <a href="{{ $adminAbuseHref }}" class="sab-main-nav__link sab-main-nav__link--badge{{ $adminAbuseActive ? ' is-active' : '' }}"><span class="sab-nav-dot" aria-hidden="true"></span>Admin Abuse</a>
      @endif
      <a href="{{ $guidesHref }}" class="sab-main-nav__link{{ $guidesActive ? ' is-active' : '' }}">Wiki</a>
    </nav>
    <nav class="sab-main-nav sab-main-nav--desktop" aria-label="Primary">
      <details class="sab-trading-nav{{ $tradingNavActive ? ' is-active' : '' }}" data-sab-trading-nav>
        <summary class="sab-main-nav__link sab-trading-nav__trigger">
          <svg class="sab-trading-nav__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path d="M7 8h11l-3-3M17 16H6l3 3"/>
          </svg>
          Trade Ads
          <span class="sab-nav-badge sab-nav-badge--count sab-trading-nav__count" data-trades-nav-count hidden></span>
          <svg class="sab-trading-nav__chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path d="m6 9 6 6 6-6"/>
          </svg>
        </summary>
        <div class="sab-trading-nav__menu">
          <p class="sab-trading-nav__label">TRADE ADS</p>
          <a href="{{ $createTradeHref }}" class="sab-trading-nav__item sab-trading-nav__item--primary">
            <svg class="sab-trading-nav__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            Create Trade Ad
          </a>
          <a href="{{ $viewTradesHref }}" class="sab-trading-nav__item sab-trading-nav__item--primary">
            <svg class="sab-trading-nav__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M8 6h13M8 12h13M8 18h13M3.5 6h.01M3.5 12h.01M3.5 18h.01"/></svg>
            View Trade Ads
          </a>
          <a href="{{ $viewOffersHref }}" class="sab-trading-nav__item">
            <svg class="sab-trading-nav__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M7 8h11l-3-3M17 16H6l3 3"/></svg>
            View Offers
          </a>
        </div>
      </details>
      <a href="{{ $calcHref }}" class="sab-main-nav__link sab-main-nav__link--badge{{ $calcActive ? ' is-active' : '' }}">
        {{ $t['nav_calculator'] ?? 'Calculator' }}
        <span class="sab-nav-badge sab-nav-badge--hot">HOT</span>
      </a>
      <a href="{{ $valuesHref }}" class="sab-main-nav__link sab-main-nav__link--badge{{ $valuesActive ? ' is-active' : '' }}">
        {{ $t['nav_value_list'] ?? 'SAB Values' }}
        <span aria-hidden="true">🔥</span>
      </a>
      @if(empty($calculatorOnly))
      <a href="{{ $adminAbuseHref }}" class="sab-main-nav__link sab-main-nav__link--badge{{ $adminAbuseActive ? ' is-active' : '' }}">
        <span class="sab-nav-dot" aria-hidden="true"></span>
        Admin Abuse
      </a>
      @endif
      <a href="{{ $existCountListHref }}" class="sab-main-nav__link{{ $existCountListActive ? ' is-active' : '' }}">Exist Count</a>
      <details class="sab-trading-nav sab-wiki-nav{{ $wikiDropdownActive ? ' is-active' : '' }}" data-sab-wiki-nav>
        <summary class="sab-main-nav__link sab-trading-nav__trigger">
          Wiki
          <svg class="sab-trading-nav__chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path d="m6 9 6 6 6-6"/>
          </svg>
        </summary>
        <div class="sab-trading-nav__menu sab-wiki-nav__menu">
          <p class="sab-trading-nav__label">WIKI</p>
          <div class="sab-wiki-nav__grid">
            @foreach($wikiNavItems as $wikiNavItem)
            <a href="{{ $wikiNavItem['href'] }}" class="sab-trading-nav__item{{ $wikiNavItem['active'] ? ' is-active' : '' }}">{{ $wikiNavItem['label'] }}</a>
            @endforeach
          </div>
          <div class="sab-wiki-nav__divider" aria-hidden="true"></div>
          <p class="sab-trading-nav__label">MORE</p>
          <div class="sab-wiki-nav__grid">
            <a href="{{ $navCodesHref }}" class="sab-trading-nav__item{{ $codesActive ? ' is-active' : '' }}">{{ $t['nav_codes'] ?? 'Codes' }}</a>
            <a href="{{ $valueChangesHref }}" class="sab-trading-nav__item{{ $valueChangesActive ? ' is-active' : '' }}">Value Changes</a>
            <a href="{{ $navNewsHref }}" class="sab-trading-nav__item{{ $newsActive ? ' is-active' : '' }}">{{ $t['nav_news'] ?? 'News' }}</a>
          </div>
        </div>
      </details>
    </nav>
    <div class="sab-header-end">
      <div class="sab-nav-auth" data-nav-auth data-login-href="{{ $loginHref }}">
        <span class="sab-nav-auth__loading" data-nav-auth-loading aria-busy="true" aria-label="Loading account">
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-dasharray="42" stroke-dashoffset="16"/>
          </svg>
        </span>
      </div>
      @if(!empty($languageLinks ?? []))
      @php
        $activeLanguage = collect($languageLinks)->firstWhere('active', true);
      @endphp
      <label class="sab-language-switch sab-language-switch--mobile" aria-label="{{ $t['language_label'] ?? 'Language' }}">
        <span class="sab-language-current">{{ $activeLanguage['label'] ?? ($t['language_current'] ?? 'EN') }}</span>
        <select data-sab-language-switch>
          @foreach($languageLinks as $languageLink)
          <option value="{{ $languageLink['href'] }}" @selected($languageLink['active'])>{{ $languageLink['label'] }}</option>
          @endforeach
        </select>
      </label>
      <label class="sab-language-switch sab-language-switch--desktop" aria-label="{{ $t['language_label'] ?? 'Language' }}">
        <span class="sab-language-globe" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <circle cx="12" cy="12" r="10"/>
            <path d="M2 12h20"/>
            <path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>
          </svg>
        </span>
        <span class="sab-language-current">{{ $activeLanguage['label'] ?? ($t['language_current'] ?? 'EN') }}</span>
        <select data-sab-language-switch>
          @foreach($languageLinks as $languageLink)
          <option value="{{ $languageLink['href'] }}" @selected($languageLink['active'])>{{ $languageLink['label'] }}</option>
          @endforeach
        </select>
      </label>
      @endif
    </div>
  </div>
  <nav class="sab-mobile-quick-nav max-w-7xl mx-auto px-3" aria-label="Quick navigation">
    <a href="{{ $calcHref }}" class="sab-mobile-quick-nav__link{{ $calcActive ? ' is-active' : '' }}" @if($calcActive) aria-current="page" @endif>{{ $t['nav_calculator'] ?? 'Calculator' }}</a>
    <a href="{{ $valuesHref }}" class="sab-mobile-quick-nav__link{{ $valuesActive ? ' is-active' : '' }}" @if($valuesActive) aria-current="page" @endif>{{ $t['nav_value_list'] ?? 'Values' }}</a>
    @if(empty($calculatorOnly))
    <a href="{{ $adminAbuseHref }}" class="sab-mobile-quick-nav__link sab-mobile-quick-nav__link--badge{{ $adminAbuseActive ? ' is-active' : '' }}" @if($adminAbuseActive) aria-current="page" @endif><span class="sab-nav-dot" aria-hidden="true"></span>Admin Abuse</a>
    @endif
    <a href="{{ $viewTradesHref }}" class="sab-mobile-quick-nav__link sab-mobile-quick-nav__link--badge{{ $tradingNavActive ? ' is-active' : '' }}" @if($tradingNavActive) aria-current="page" @endif>Trades<span class="sab-nav-badge sab-nav-badge--count sab-mobile-quick-nav__count" data-trades-nav-count hidden></span></a>
  </nav>
</header>
@include('trades.partials.roblox-auth-modal')
@once
<script>
  document.addEventListener('change', function (event) {
    var target = event.target;
    if (!target || !target.matches('[data-sab-language-switch]')) return;
    if (target.value) window.location.href = target.value;
  });
  document.addEventListener('click', function (event) {
    document.querySelectorAll('[data-sab-trading-nav][open], [data-sab-wiki-nav][open], [data-sab-account-nav][open]').forEach(function (nav) {
      if (!nav.contains(event.target)) nav.removeAttribute('open');
    });
  });
  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape') return;
    document.querySelectorAll('[data-sab-trading-nav][open], [data-sab-wiki-nav][open], [data-sab-account-nav][open]').forEach(function (nav) {
      nav.removeAttribute('open');
    });
  });
  (function () {
    var header = document.querySelector('.sab-site-header--xmas');
    if (!header) return;
    var ticking = false;
    function syncXmasCompact() {
      header.classList.toggle('is-xmas-compact', window.scrollY > 120);
      ticking = false;
    }
    syncXmasCompact();
    window.addEventListener('scroll', function () {
      if (ticking) return;
      ticking = true;
      window.requestAnimationFrame(syncXmasCompact);
    }, { passive: true });
  })();
</script>
@endonce

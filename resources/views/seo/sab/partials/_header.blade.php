@php
  $urlPrefix = $urlPrefix ?? '';
  $sabHomeHref = $urlPrefix === '' ? '/' : $urlPrefix;
  $wwwOrigin = rtrim(\App\Support\SabHost::origin('www'), '/');
  $onWwwHost = request()->getHost() === \App\Support\SabHost::host('www');
  $tradeBase = $onWwwHost ? '' : $wwwOrigin;
  $loginHref = \App\Support\TradePresenter::wwwUrl('/auth/roblox');
  $englishPrefix = $productUrlPrefix
    ?? (str_starts_with((string) ($urlPrefix ?? ''), '/seo/sab/preview') ? '/seo/sab/preview' : '');
  $navNewsHref = rtrim($englishPrefix, '/') . (
    str_starts_with((string) ($englishPrefix ?? ''), '/seo/sab/preview')
      ? '/news'
      : '/news/'
  );
  $tradingPath = '/'.trim(request()->path(), '/');
  $tradingNavActive = $tradingPath === \App\Support\TradePaths::marketplace()
    || str_starts_with($tradingPath, \App\Support\TradePaths::marketplace().'/');
  $valuesHref = rtrim((string) $englishPrefix, '/').'/'.\App\Services\Seo\SabRenderService::PAGE_VALUE_LIST;
  $calcHref = rtrim((string) $urlPrefix, '/').'/'.\App\Services\Seo\SabRenderService::PAGE_TRADING_CALCULATOR;
  $guidesHref = rtrim((string) ($englishPrefix !== '' ? $englishPrefix : $urlPrefix), '/').'/'.\App\Services\Seo\SabRenderService::PAGE_WIKI;
  $navCodesHref = rtrim((string) $urlPrefix, '/').'/'.\App\Services\Seo\SabRenderService::PAGE_CODES;
  $existCountListHref = rtrim((string) $urlPrefix, '/').'/'.\App\Services\Seo\SabRenderService::PAGE_EXIST_COUNTS_LIST;
  $createTradeHref = $tradeBase.\App\Support\TradePaths::create();
  $viewTradesHref = $tradeBase.\App\Support\TradePaths::marketplace();
  $viewOffersHref = $tradeBase.\App\Support\TradePaths::pending();
  $valuesActive = str_contains($tradingPath, \App\Services\Seo\SabRenderService::PAGE_VALUE_LIST);
  $calcActive = str_contains($tradingPath, \App\Services\Seo\SabRenderService::PAGE_TRADING_CALCULATOR);
  $guidesActive = $tradingPath === '/wiki' || str_starts_with($tradingPath, '/wiki/');
  $newsActive = str_contains($tradingPath, '/news');
  $codesActive = str_contains($tradingPath, \App\Services\Seo\SabRenderService::PAGE_CODES);
  $existCountListActive = str_contains($tradingPath, \App\Services\Seo\SabRenderService::PAGE_EXIST_COUNTS_LIST);
  $headerLogo = !empty($calculatorOnly) && !empty($brand['logo_html'])
    ? $brand['logo_html']
    : 'SAB<span class="sab-brand-accent">ExistCount</span>.com';
@endphp
<header class="sab-site-header">
  <div class="sab-site-header__bar max-w-7xl mx-auto px-4">
    <div class="sab-site-header__brand">
      <button type="button" class="sab-wiki-drawer-trigger" data-wiki-drawer-open aria-expanded="false" aria-controls="sab-wiki-drawer" aria-label="Open menu">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
          <path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16"/>
        </svg>
      </button>
      <a href="{{ $sabHomeHref }}" class="sab-site-header__logo">{!! $headerLogo !!}</a>
    </div>
    <nav class="sab-main-nav sab-main-nav--compact" aria-label="Primary">
      <a href="{{ $valuesHref }}" class="sab-main-nav__link{{ $valuesActive ? ' is-active' : '' }}">Values</a>
      <a href="{{ $tradeBase }}{{ \App\Support\TradePaths::marketplace() }}" class="sab-main-nav__link{{ $tradingNavActive ? ' is-active' : '' }}">Trades</a>
      <a href="{{ $calcHref }}" class="sab-main-nav__link{{ $calcActive ? ' is-active' : '' }}">Calculator</a>
      <a href="{{ $guidesHref }}" class="sab-main-nav__link{{ $guidesActive ? ' is-active' : '' }}">Guides</a>
      <a href="{{ $navNewsHref }}" class="sab-main-nav__link{{ $newsActive ? ' is-active' : '' }}">{{ $t['nav_news'] ?? 'News' }}</a>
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
      <a href="{{ $guidesHref }}" class="sab-main-nav__link{{ $guidesActive ? ' is-active' : '' }}">Wiki</a>
      <a href="{{ $navCodesHref }}" class="sab-main-nav__link sab-main-nav__link--badge{{ $codesActive ? ' is-active' : '' }}">
        {{ $t['nav_codes'] ?? 'Codes' }}
        <span class="sab-nav-badge sab-nav-badge--new">NEW</span>
      </a>
      <a href="{{ $navNewsHref }}" class="sab-main-nav__link{{ $newsActive ? ' is-active' : '' }}">{{ $t['nav_news'] ?? 'News' }}</a>
      <a href="{{ $existCountListHref }}" class="sab-main-nav__link{{ $existCountListActive ? ' is-active' : '' }}">{{ $t['nav_exist_counts_list'] ?? 'Exist Count List' }}</a>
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
    document.querySelectorAll('[data-sab-trading-nav][open], [data-sab-account-nav][open]').forEach(function (nav) {
      if (!nav.contains(event.target)) nav.removeAttribute('open');
    });
  });
  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape') return;
    document.querySelectorAll('[data-sab-trading-nav][open], [data-sab-account-nav][open]').forEach(function (nav) {
      nav.removeAttribute('open');
    });
  });
</script>
@endonce

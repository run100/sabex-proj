@php
  $wikiDrawerLocalePrefix = rtrim((string) ($urlPrefix ?? ''), '/');
  $wikiDrawerPrefix = rtrim((string) (
    $productUrlPrefix
      ?? (str_starts_with((string) ($urlPrefix ?? ''), '/seo/sab/preview') ? '/seo/sab/preview' : '')
  ), '/');
  $wikiDrawerHref = static fn (string $slug): string => ($wikiDrawerPrefix === '' ? '' : $wikiDrawerPrefix).'/'.$slug;
  $wikiDrawerLocaleHref = static fn (string $slug): string => ($wikiDrawerLocalePrefix === '' ? '' : $wikiDrawerLocalePrefix).'/'.$slug;
  $wikiDrawerNewsHref = rtrim($wikiDrawerPrefix, '/').'/news';
  $wikiDrawerActive = (string) ($wikiPageSlug ?? '');
  $wikiDrawerCanonicalPath = rtrim((string) (parse_url((string) ($canonical ?? ''), PHP_URL_PATH) ?: ''), '/');
  $wikiDrawerPathActive = static function (string $slug) use ($wikiDrawerCanonicalPath): bool {
    if ($wikiDrawerCanonicalPath === '') {
      return false;
    }

    return $wikiDrawerCanonicalPath === '/'.$slug
      || str_ends_with($wikiDrawerCanonicalPath, '/'.$slug);
  };
  $wikiDrawerIcon = static function (string $name): string {
    $paths = [
      'calculator' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8 7h8M8 12h.01M12 12h.01M16 12h.01M8 16h.01M12 16h.01M16 16h.01"/>',
      'values' => '<path d="M3 17 9 11l4 4 8-8"/><path d="M14 7h7v7"/>',
      'codes' => '<path d="M4 9a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v2a2 2 0 1 0 0 4v2a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-2a2 2 0 1 0 0-4V9Z"/><path d="M9 7v10"/>',
      'news' => '<path d="M4 6h12a2 2 0 0 1 2 2v12H6a2 2 0 0 1-2-2V6Z"/><path d="M20 8v12M8 10h6M8 14h4"/>',
      'list' => '<path d="M8 6h13M8 12h13M8 18h13M3.5 6h.01M3.5 12h.01M3.5 18h.01"/>',
      'gallery' => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="10.5" r="1.5"/><path d="m21 16-5-5L5 19"/>',
      'book' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/>',
      'grid' => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/>',
      'cycle' => '<path d="M21 12a9 9 0 1 1-3-6.7"/><path d="M21 3v6h-6"/>',
      'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
      'spark' => '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3Z"/>',
      'layers' => '<path d="m12 3 9 4.5-9 4.5-9-4.5L12 3Z"/><path d="m3 12 9 4.5 9-4.5"/><path d="m3 16.5 9 4.5 9-4.5"/>',
      'merge' => '<circle cx="18" cy="18" r="3"/><circle cx="6" cy="6" r="3"/><path d="M6 21V9a9 9 0 0 0 9 9"/>',
      'cube' => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="M3.3 7 12 12l8.7-5M12 22V12"/>',
      'flame' => '<path d="M12 3s4 4 4 9a4 4 0 1 1-8 0c0-2.5 1-4.5 2-6 0 2 2 2 2 2s1-3 0-5Z"/>',
      'post' => '<path d="M12 5v14M5 12h14"/>',
      'bell' => '<path d="M6 8a6 6 0 1 1 12 0c0 7 3 7 3 7H3s3 0 3-7"/><path d="M10 18a2 2 0 0 0 4 0"/>',
      'user' => '<circle cx="12" cy="8" r="3"/><path d="M5 19a7 7 0 0 1 14 0"/>',
      'login' => '<path d="M15 3h4v18h-4"/><path d="M10 17 15 12 10 7"/><path d="M15 12H3"/>',
      'logout' => '<path d="M9 21H5V3h4"/><path d="M16 17 21 12 16 7"/><path d="M21 12H9"/>',
      'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 3v2M12 19v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M3 12h2M19 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
    ];

    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">'.($paths[$name] ?? '').'</svg>';
  };
  $wikiDrawerTradeBase = request()->getHost() === \App\Support\SabHost::host('www')
    ? ''
    : rtrim(\App\Support\SabHost::origin('www'), '/');
  $wikiDrawerCopy = $t ?? [];
  $wikiDrawerToolItems = array_values(array_filter([
    ['href' => $wikiDrawerLocaleHref(\App\Services\Seo\SabRenderService::PAGE_TRADING_CALCULATOR), 'label' => $wikiDrawerCopy['nav_calculator'] ?? 'Calculator', 'icon' => 'calculator', 'active' => $wikiDrawerPathActive(\App\Services\Seo\SabRenderService::PAGE_TRADING_CALCULATOR)],
    ['href' => $wikiDrawerLocaleHref(\App\Services\Seo\SabRenderService::PAGE_VALUE_LIST), 'label' => $wikiDrawerCopy['nav_value_list'] ?? 'SAB Values', 'icon' => 'values', 'active' => $wikiDrawerPathActive(\App\Services\Seo\SabRenderService::PAGE_VALUE_LIST)],
    empty($calculatorOnly)
      ? ['href' => $wikiDrawerHref(\App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_ADMIN_ABUSE), 'label' => 'Admin Abuse', 'icon' => 'clock', 'active' => $wikiDrawerActive === \App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_ADMIN_ABUSE || $wikiDrawerPathActive(\App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_ADMIN_ABUSE)]
      : null,
    ['href' => $wikiDrawerLocaleHref(\App\Services\Seo\SabRenderService::PAGE_CODES), 'label' => $wikiDrawerCopy['nav_codes'] ?? 'Codes', 'icon' => 'codes', 'active' => $wikiDrawerPathActive(\App\Services\Seo\SabRenderService::PAGE_CODES)],
    ['href' => $wikiDrawerNewsHref, 'label' => $wikiDrawerCopy['nav_news'] ?? 'News', 'icon' => 'news', 'active' => str_contains($wikiDrawerCanonicalPath, '/news')],
    ['href' => $wikiDrawerLocaleHref(\App\Services\Seo\SabRenderService::PAGE_EXIST_COUNTS_LIST), 'label' => 'Exist Count', 'icon' => 'list', 'active' => $wikiDrawerPathActive(\App\Services\Seo\SabRenderService::PAGE_EXIST_COUNTS_LIST)],
    ['href' => $wikiDrawerHref(\App\Services\Seo\SabRenderService::PAGE_EXIST_COUNT_GALLERY), 'label' => $wikiDrawerCopy['nav_exist_count_gallery'] ?? 'Exist Count Gallery', 'icon' => 'gallery', 'active' => $wikiDrawerPathActive(\App\Services\Seo\SabRenderService::PAGE_EXIST_COUNT_GALLERY)],
  ]));
  $wikiDrawerItems = [
    ['slug' => \App\Services\Seo\SabRenderService::PAGE_WIKI, 'label' => 'Wiki hub', 'icon' => 'book'],
    ['slug' => \App\Services\Seo\SabWikiPageDefinitions::PAGE_ALL_BRAINROTS, 'label' => 'All Brainrots', 'icon' => 'grid'],
    ['slug' => \App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_REBIRTHS, 'label' => 'Rebirth List', 'icon' => 'cycle'],
    ['slug' => \App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_MUTATIONS, 'label' => 'Mutations', 'icon' => 'spark'],
    ['slug' => \App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_TRAITS, 'label' => 'Traits', 'icon' => 'layers'],
    ['slug' => \App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_FUSIONS, 'label' => 'Fusions', 'icon' => 'merge'],
    ['slug' => \App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_LUCKY_BLOCKS, 'label' => 'Lucky Blocks', 'icon' => 'cube'],
    ['slug' => \App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_RITUALS, 'label' => 'Rituals', 'icon' => 'flame'],
  ];
  $wikiDrawerRarityCounts = [];
  if (! empty($wikiRarityLinks)) {
    foreach ($wikiRarityLinks as $link) {
      $wikiDrawerRarityCounts[(string) ($link['key'] ?? '')] = (int) ($link['count'] ?? 0);
    }
  } else {
    $wikiDrawerRarityCounts = app(\App\Services\Seo\SabRenderService::class)->wikiPublishedRarityCounts();
  }
@endphp
<div class="sab-wiki-drawer" data-wiki-drawer-root>
  <div class="sab-wiki-drawer__backdrop" data-wiki-drawer-close tabindex="-1"></div>
  <aside
    id="sab-wiki-drawer"
    class="sab-wiki-drawer__panel"
    role="dialog"
    aria-modal="true"
    aria-labelledby="sab-wiki-drawer-title"
    aria-hidden="true"
    inert
  >
    <div class="sab-wiki-drawer__head">
      <p class="sab-wiki-drawer__title" id="sab-wiki-drawer-title">Menu</p>
      <button type="button" class="sab-wiki-drawer__close" data-wiki-drawer-close>
        Close
      </button>
    </div>
    <nav class="sab-wiki-drawer__nav" aria-label="Menu">
      @if(!empty($languageLinks ?? []))
      @php
        $drawerActiveLanguage = collect($languageLinks)->firstWhere('active', true);
      @endphp
      <div class="sab-wiki-drawer__lang">
        <span class="sab-wiki-drawer__lang-label">{{ $wikiDrawerCopy['language_label'] ?? 'Language' }}</span>
        <label class="sab-language-switch sab-language-switch--drawer" aria-label="{{ $wikiDrawerCopy['language_label'] ?? 'Language' }}">
          <span class="sab-language-globe" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <circle cx="12" cy="12" r="10"/>
              <path d="M2 12h20"/>
              <path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>
            </svg>
          </span>
          <span class="sab-language-current">{{ $drawerActiveLanguage['label'] ?? ($wikiDrawerCopy['language_current'] ?? 'EN') }}</span>
          <select data-sab-language-switch>
            @foreach($languageLinks as $languageLink)
            <option value="{{ $languageLink['href'] }}" @selected($languageLink['active'])>{{ $languageLink['label'] }}</option>
            @endforeach
          </select>
        </label>
      </div>
      @endif
      <p class="sab-wiki-drawer__group">Trading</p>
      <a href="{{ $wikiDrawerTradeBase }}{{ \App\Support\TradePaths::create() }}" class="sab-wiki-drawer__link{{ $wikiDrawerCanonicalPath === \App\Support\TradePaths::create() ? ' is-active' : '' }}"><span class="sab-wiki-drawer__icon">{!! $wikiDrawerIcon('post') !!}</span><span>Create Trade Ad</span></a>
      <a href="{{ $wikiDrawerTradeBase }}{{ \App\Support\TradePaths::marketplace() }}" class="sab-wiki-drawer__link{{ $wikiDrawerCanonicalPath === \App\Support\TradePaths::marketplace() ? ' is-active' : '' }}"><span class="sab-wiki-drawer__icon">{!! $wikiDrawerIcon('list') !!}</span><span>View Trade Ads</span></a>
      <div data-nav-auth-drawer>
        <a href="{{ \App\Support\TradePresenter::wwwUrl('/auth/roblox') }}" class="sab-wiki-drawer__link" data-nav-sign-in rel="nofollow"><span class="sab-wiki-drawer__icon">{!! $wikiDrawerIcon('login') !!}</span><span>Login</span></a>
      </div>
      <p class="sab-wiki-drawer__group">Tools</p>
      @foreach($wikiDrawerToolItems as $item)
      <a href="{{ $item['href'] }}" class="sab-wiki-drawer__link{{ $item['active'] ? ' is-active' : '' }}"><span class="sab-wiki-drawer__icon">{!! $wikiDrawerIcon($item['icon']) !!}</span><span>{{ $item['label'] }}</span></a>
      @endforeach
      <p class="sab-wiki-drawer__group">Wiki</p>
      @foreach($wikiDrawerItems as $item)
      <a href="{{ $wikiDrawerHref($item['slug']) }}" class="sab-wiki-drawer__link{{ $wikiDrawerActive === $item['slug'] ? ' is-active' : '' }}"><span class="sab-wiki-drawer__icon">{!! $wikiDrawerIcon($item['icon']) !!}</span><span>{{ $item['label'] }}</span></a>
      @endforeach
      <p class="sab-wiki-drawer__group">Rarity</p>
      @foreach(\App\Services\Seo\SabWikiPageDefinitions::RARITY_PAGE_SLUGS as $rarityKey => $raritySlug)
      @php
        $rarityLabel = $rarityKey === 'og'
          ? 'OG'
          : \App\Services\Seo\SabRenderService::canonicalRarityLabel($rarityKey);
        $rarityClass = \App\Services\Seo\SabWikiPageDefinitions::rarityCssClass($rarityKey);
        $rarityCount = (int) ($wikiDrawerRarityCounts[$rarityKey] ?? 0);
      @endphp
      <a href="{{ $wikiDrawerHref($raritySlug) }}" class="sab-wiki-drawer__link sab-wiki-drawer__link--rarity {{ $rarityClass }}{{ $wikiDrawerActive === $raritySlug ? ' is-active' : '' }}"><span class="sab-wiki-drawer__swatch" aria-hidden="true"></span><span>{{ $rarityLabel }}</span><span class="sab-wiki-drawer__count">{{ number_format($rarityCount) }}</span></a>
      @endforeach
    </nav>
  </aside>
</div>
@once
<script>
  (function () {
    var root = document.querySelector('[data-wiki-drawer-root]');
    var panel = document.getElementById('sab-wiki-drawer');
    if (!root || !panel) return;

    var lastFocus = null;

    function triggers() {
      return document.querySelectorAll('[data-wiki-drawer-open]');
    }

    function isOpen() {
      return root.classList.contains('is-open');
    }

    function setOpen(next) {
      root.classList.toggle('is-open', next);
      document.body.classList.toggle('is-wiki-drawer-open', next);
      triggers().forEach(function (button) {
        button.setAttribute('aria-expanded', next ? 'true' : 'false');
      });
      panel.setAttribute('aria-hidden', next ? 'false' : 'true');
      if (next) {
        panel.removeAttribute('inert');
        lastFocus = document.activeElement;
        var closeButton = panel.querySelector('[data-wiki-drawer-close]');
        if (closeButton) closeButton.focus();
      } else {
        panel.setAttribute('inert', '');
        if (lastFocus && typeof lastFocus.focus === 'function') lastFocus.focus();
      }
    }

    document.addEventListener('click', function (event) {
      var opener = event.target && event.target.closest('[data-wiki-drawer-open]');
      if (opener) {
        event.preventDefault();
        setOpen(!isOpen());
        return;
      }
      if (event.target && event.target.closest('[data-wiki-drawer-close]')) {
        setOpen(false);
      }
    });

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && isOpen()) setOpen(false);
    });
  })();
</script>
@endonce

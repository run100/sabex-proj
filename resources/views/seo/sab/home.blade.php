@extends('seo.sab.layout')

@once
@push('head')
<link rel="stylesheet" href="/static/css/sab-lists.css?v={{ filemtime(public_path('static/css/sab-lists.css')) }}" />
@endpush
@endonce

@section('content')
@php
  $rarityClassFor = function (?string $rarity): string {
    $rarityKey = \App\Services\Seo\SabRenderService::canonicalRarityKey($rarity);

    return match ($rarityKey) {
      'common'       => 'brainrot-rarity-common',
      'rare'         => 'brainrot-rarity-rare',
      'epic'         => 'brainrot-rarity-epic',
      'legendary'    => 'brainrot-rarity-legendary',
      'mythic'       => 'brainrot-rarity-mythic',
      'brainrot god' => 'brainrot-rarity-brainrot-god',
      'secret'       => 'brainrot-rarity-secret',
      'og'           => 'brainrot-rarity-og',
      default        => 'brainrot-rarity-default',
    };
  };
  $badgeClassFor = $rarityClassFor;
  $rarityLabelFor = fn (string $rarityKey): string => $rarityKey === 'og'
    ? 'OG'
    : \App\Services\Seo\SabRenderService::canonicalRarityLabel($rarityKey);
  $formatCount = fn ($count) => $count !== null ? \App\Services\Seo\SabRenderService::formatLargeNumber((float) $count) : '—';
  $abbrevLabel = fn (string $label): string => $label === ''
    ? ''
    : mb_strtoupper(mb_substr($label, 0, 3));
  $isDisplayMutLabel = fn (string $label): bool => $label !== ''
    && ! preg_match('/^(n\/a|na|none|null|—|-)$/iu', $label);
  $formatDate = fn ($date) => $date ? $date->locale($locale)->diffForHumans() : ($t['date_updated_recently'] ?? 'Updated recently');
  $mutColRowClass = 'flex flex-col gap-0.5 sm:flex-row sm:items-baseline sm:gap-3';
  $mutColNameClass = 'min-w-0 font-sans text-xs leading-snug text-slate-500 group-hover:text-cyan-300 sm:text-sm sm:text-slate-300';
  $newHomeCount = (int) ($newHomeCount ?? 0);
  $ssrVisibleCount = is_countable($items ?? null) ? count($items) : 0;
  $homeTotalCount = !empty($homeRows) && is_countable($homeRows)
    ? count($homeRows)
    : (int) ($rarityTagCounts[''] ?? ($stats['total'] ?? $ssrVisibleCount));
@endphp

<header class="-mx-4 border-b border-white/10 px-4 py-5">
  <div class="max-w-4xl overflow-x-auto">
    <h1 class="inline-flex min-w-0 max-w-full flex-nowrap items-baseline font-black tracking-tight text-slate-100 md:text-5xl" style="font-size:1.35rem">
      <span class="whitespace-nowrap">
        {{ $t['hero_h1_prefix'] }}@if(!empty($t['hero_h1_cyan'])) <span class="text-cyan-400">{{ $t['hero_h1_cyan'] }}</span>@endif
      </span>
    </h1>
    {{-- <p class="mt-4 max-w-3xl text-base md:text-lg text-slate-300 leading-8">{{ $t['hero_body'] }}</p> --}}
  </div>
</header>

@if(!empty($t['home_intro']))
<section class="mb-6 rounded-2xl border border-cyan-400/20 bg-cyan-400/5 p-5">
  <p class="text-slate-300 leading-7">{!! $t['home_intro'] !!}</p>
</section>
@endif

<section id="list" class="mb-5 mt-8 scroll-mt-20">
  <h2 class="sr-only">{{ $t['table_h2'] }}</h2>

  @if(($locale ?? 'en') === 'en')
  @include('seo.sab.partials._trades-launch-notice', ['noticeClass' => 'sab-news-home-notice mt-3 mb-1'])
  @endif

  @php
    $homeToolsPrefix = rtrim((string) ($urlPrefix ?? ''), '/');
    $homeValuesHref = $homeToolsPrefix . '/' . \App\Services\Seo\SabRenderService::PAGE_VALUE_LIST;
    $homeCalcHref = $homeToolsPrefix . '/' . \App\Services\Seo\SabRenderService::PAGE_TRADING_CALCULATOR;
    $homeValuesLabel = $t['nav_value_list'] ?? 'SAB Values';
    $homeCalcLabel = ($locale ?? 'en') === 'en' ? 'SAB Trading Calculator' : ($t['nav_calculator'] ?? 'SAB Trading Calculator');
  @endphp
  <nav aria-label="Quick tools" style="display:flex;flex-wrap:wrap;align-items:center;gap:0.5rem;margin:0.75rem 0;">
    <a href="{{ $homeValuesHref }}" style="display:inline-flex;align-items:center;padding:0.35rem 0.8rem;border-radius:9999px;border:1px solid rgba(34,211,238,0.4);background:rgba(15,23,42,0.85);color:#67e8f9;font-size:0.75rem;font-weight:700;text-decoration:none;white-space:nowrap;">{{ $homeValuesLabel }}</a>
    <a href="{{ $homeCalcHref }}" style="display:inline-flex;align-items:center;padding:0.35rem 0.8rem;border-radius:9999px;border:1px solid rgba(255,255,255,0.16);background:rgba(15,23,42,0.85);color:#e2e8f0;font-size:0.75rem;font-weight:700;text-decoration:none;white-space:nowrap;">{{ $homeCalcLabel }}</a>
  </nav>

  <div class="mb-3 mt-1">
    <div style="display:flex;align-items:center;background:#1e293b;border:2px solid rgb(6,182,212);border-radius:0.75rem;overflow:hidden;width:100%;max-width:520px;">
      <span style="display:flex;align-items:center;padding-left:1rem;color:rgb(34,211,238);flex-shrink:0;pointer-events:none;">
        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
          <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/>
        </svg>
      </span>
      <input id="brainrot-search" type="search"
             placeholder="{{ $t['search_placeholder'] }}"
             style="flex:1;background:transparent;padding:0.75rem 0.625rem;font-size:1rem;color:#f1f5f9;border:none;outline:none;min-width:0;-webkit-box-shadow:0 0 0 100px #1e293b inset;color-scheme:dark;caret-color:#f1f5f9;" />
    </div>
    <p id="brainrot-search-count" class="text-xs text-slate-500 mt-1.5"></p>
  </div>

  <div id="rarity-tags" class="flex flex-wrap mb-4">
    @foreach(($rarityTags ?? []) as $tagVal => $tagLabel)
    @php
      $tagRarityClass = $tagVal === '' ? 'rarity-filter-btn-all' : $rarityClassFor($tagVal);
    @endphp
    <button data-tag="{{ $tagVal }}"
            data-active="{{ $tagVal === '' ? 'true' : 'false' }}"
            class="tag-btn rarity-filter-btn {{ $tagRarityClass }} text-xs font-bold transition-colors">
      {{ $tagLabel }} <span class="rarity-filter-count">({{ $rarityTagCounts[$tagVal] ?? 0 }})</span>
    </button>
    @endforeach
    <button type="button"
            id="brainrot-new-search"
            data-active="false"
            class="rarity-filter-btn rarity-filter-btn-new text-xs font-bold transition-colors">
      NEW <span class="rarity-filter-count">({{ $newHomeCount }})</span>
    </button>
  </div>

  <div class="sab-home-list-card bg-slate-900 overflow-hidden">
    <div class="sab-table-scroll-wrap overflow-x-auto">
    <table class="sab-home-table w-full text-xs sm:text-sm">
      <caption class="sr-only">{{ $t['table_caption'] ?? 'Steal a Brainrot exist count list' }}</caption>
      <thead class="bg-white/[0.03]">
        <tr>
          <th class="sab-col-brainrot pl-2.5 pr-2.5 py-2 sm:px-4 sm:py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider">{{ $t['col_brainrot'] }}</th>
          <th class="sab-col-rarity px-2 py-2 sm:px-4 sm:py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider hidden sm:table-cell">{{ $t['col_rarity'] }}</th>
          <th class="sab-col-count px-2 py-2 sm:px-4 sm:py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider">
            <button type="button" class="sab-sort-btn" data-sort-key="exist" aria-sort="none">
              <span class="sab-sort-label">{!! $t['col_exist_count_header'] ?? $t['col_exist_count'] !!}</span>
              <span class="sab-sort-indicator" aria-hidden="true">↕</span>
            </button>
          </th>
          <th class="sab-col-mut px-2 py-2 sm:px-4 sm:py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider leading-tight"><span class="sm:hidden">{{ $t['col_mutations_traits_short'] ?? 'M/T' }}</span><span class="hidden sm:inline">{!! $t['col_mutations_traits'] ?? 'Mutations<br>Traits' !!}</span></th>
          <th class="px-2 py-2 sm:px-4 sm:py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider hidden md:table-cell">{{ $t['col_signal'] }}</th>
        </tr>
      </thead>
      <tbody id="brainrot-list">
        @foreach($items as $item)
        @php
          $ec = $item->total_exists;
          $ecDisplay = \App\Services\Seo\SabRenderService::resolveExistCountDisplay($item, $ec !== null ? (int) $ec : null);
          $ecSort = $ecDisplay['sort_value'] !== null ? (float) $ecDisplay['sort_value'] : '';
          $ecSortTier = match ($ecDisplay['kind']) {
            'known' => 0,
            'estimated' => 1,
            default => 2,
          };
          $rarestMutationLabel = trim((string) ($item->rarest_mutation_name ?? ''));
          $rarestTraitLabel = trim((string) ($item->rarest_trait_name ?? ''));
          if (! $isDisplayMutLabel($rarestMutationLabel)) {
            $rarestMutationLabel = '';
          }
          if (! $isDisplayMutLabel($rarestTraitLabel)) {
            $rarestTraitLabel = '';
          }
          $canOpenProduct = \App\Services\Seo\SabRenderService::shouldLinkProduct($item);
          $productSlug = \App\Services\Seo\SabRenderService::productPublicSlug($item->slug ?? '');
          $rarestMutationHref = $canOpenProduct && $rarestMutationLabel !== '' ? $productUrlPrefix . '/products/' . $productSlug . '#mutation-' . \Illuminate\Support\Str::slug($rarestMutationLabel) : '';
          $rarestTraitHref = $canOpenProduct && $rarestTraitLabel !== '' ? $productUrlPrefix . '/products/' . $productSlug . '#trait-' . \Illuminate\Support\Str::slug($rarestTraitLabel) : '';
          $isNewHomeItem = \App\Services\Seo\SabRenderService::isNewHomeItem($item);

          $rarityKey = \App\Services\Seo\SabRenderService::canonicalRarityKey($item->rarity ?? null);
          $rarityLabel = $rarityKey !== '' ? $rarityLabelFor($rarityKey) : '';
          $badgeClass = $rarityClassFor($rarityKey);
          $searchParts = array_filter([
            $item->name,
            $item->slug,
            $rarityKey,
            $rarityLabel,
            $ec !== null ? (string) (int) $ec : null,
            $ec !== null ? \App\Services\Seo\SabRenderService::formatLargeNumber((float) $ec) : null,
            $ecDisplay['kind'] === 'estimated' ? $ecDisplay['primary'] : null,
            $ecDisplay['kind'] === 'estimated' ? ($ecDisplay['short'] ?? '') : null,
            $isNewHomeItem ? 'new' : null,
          ], fn ($part) => trim((string) $part) !== '');
          $searchText = implode(' ', array_unique(array_map(fn ($part) => strtolower(trim((string) $part)), $searchParts)));

          [$sigKey, $sigClass] = \App\Services\Seo\SabRenderService::raritySignal($ec);
          $sigLabel = $t['signal_' . $sigKey] ?? $sigKey;
          $sigToneClass = match($sigKey) {
            'very_high' => 'brainrot-signal-high',
            'medium' => 'brainrot-signal-medium',
            default => 'brainrot-signal-low',
          };
          $sigSymbol = match($sigKey) {
            'very_high' => '+++',
            'medium' => '++',
            'low' => '+',
            'very_low' => '-',
            'extremely_rare' => '--',
            'near_unique' => '1',
            'lowest' => '*',
            default => '+',
          };
        @endphp
        <tr class="sab-rarity-row {{ $badgeClass }} transition-colors {{ $canOpenProduct ? 'cursor-pointer' : '' }}" data-search="{{ $searchText }}" data-rarity="{{ $rarityKey }}" data-is-new="{{ $isNewHomeItem ? '1' : '0' }}" data-sort-exist="{{ $ecSort }}" data-sort-tier="{{ $ecSortTier }}" @if($canOpenProduct) data-row-href="{{ $productUrlPrefix }}/products/{{ $productSlug }}" @endif>
          <td class="sab-col-brainrot pl-2.5 pr-2.5 py-2 sm:px-4 sm:py-3 font-medium align-top">
            @if($canOpenProduct)
            <a href="{{ $productUrlPrefix }}/products/{{ $productSlug }}" class="sab-brainrot-link flex min-w-0 items-center gap-2 sm:gap-3 hover:text-cyan-300">
            @else
            <div class="sab-brainrot-link flex min-w-0 items-center gap-2 sm:gap-3">
            @endif
              @if($item->image_url || $item->local_image_url)
              @php
                $imgSrc = \App\Services\Seo\SabRenderService::listingImageSrc($item);
              @endphp
              <img src="{{ $imgSrc }}" alt="{{ $item->name }}"
                   width="64" height="64"
                   class="sab-brainrot-thumb h-14 w-14 shrink-0 object-contain sm:h-20 sm:w-20"
                   @if($loop->first) fetchpriority="high" @elseif($loop->index >= 6) loading="lazy" @endif
                   decoding="async" />
              @else
              <div class="sab-brainrot-thumb h-14 w-14 sm:h-20 sm:w-20 shrink-0"></div>
              @endif
              <div class="min-w-0 flex-1 overflow-hidden">
                @if($rarityLabel !== '')
                <div class="sab-brainrot-mobile-meta brainrot-title-line">
                  <span class="sab-brainrot-name min-w-0">{{ $item->name }}</span>
                  @if($isNewHomeItem)
                  <span class="brainrot-new-pill inline-flex shrink-0 items-center">NEW</span>
                  @endif
                  <span class="brainrot-rarity-pill brainrot-inline-rarity inline-flex shrink-0 items-center {{ $badgeClass }}">{{ $rarityLabel }}</span>
                </div>
                <div class="sab-brainrot-name-only sab-brainrot-name">{{ $item->name }} @if($isNewHomeItem)<span class="brainrot-new-pill ml-1 inline-flex align-middle">NEW</span>@endif</div>
                @else
                <div class="sab-brainrot-name">{{ $item->name }} @if($isNewHomeItem)<span class="brainrot-new-pill ml-1 inline-flex align-middle">NEW</span>@endif</div>
                @endif
              </div>
            @if($canOpenProduct)</a>@else</div>@endif
          </td>
          <td class="sab-col-rarity px-2 py-2 sm:px-4 sm:py-3 hidden sm:table-cell align-top">
            @if($rarityLabel !== '')
            <span class="brainrot-rarity-pill brainrot-table-rarity inline-flex items-center {{ $badgeClass }}">{{ $rarityLabel }}</span>
            @else
            <span class="text-slate-600">—</span>
            @endif
          </td>
          <td class="sab-col-count sab-count-cell px-2 py-2 sm:px-4 sm:py-3 font-mono align-top tabular-nums text-sm leading-tight whitespace-nowrap">
            @if($ecDisplay['kind'] === 'known')
            <div class="sab-exist-count-main">{{ \App\Services\Seo\SabRenderService::formatLargeNumber((float) $ec) }}</div>
            @elseif($ecDisplay['kind'] === 'estimated')
            <div class="sab-exist-count-main text-slate-400">{{ $ecDisplay['short'] ?? $ecDisplay['primary'] }}</div>
            <div class="mt-0.5 inline-flex items-center rounded px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wider bg-yellow-400/10 text-yellow-300" title="{{ $item->name }} exist count {{ $ecDisplay['short'] ?? $ecDisplay['primary'] }}" aria-label="{{ $item->name }} exist count {{ $ecDisplay['short'] ?? $ecDisplay['primary'] }}">~</div>
            @else
            <div class="sab-exist-count-main text-slate-600">—</div>
            @endif
          </td>
          <td class="sab-col-mut sab-mut-cell px-2 py-2 sm:px-4 sm:py-3 align-top font-mono tabular-nums text-sm leading-tight">
            @if($rarestMutationLabel || $rarestTraitLabel)
            <div class="sab-mut-chips sm:hidden">
              @if($rarestMutationLabel)
                @if($rarestMutationHref)
                <a href="{{ $rarestMutationHref }}" title="{{ $rarestMutationLabel }}" class="sab-mut-chip">
                  <span class="sab-mut-chip-label sab-mut-chip-label-m" aria-hidden="true"></span>
                  @if($item->rarest_mutation_count !== null)
                  <span class="sab-mut-chip-count">{{ $formatCount($item->rarest_mutation_count) }}</span>
                  @endif
                </a>
                @else
                <span class="sab-mut-chip" title="{{ $rarestMutationLabel }}">
                  <span class="sab-mut-chip-label sab-mut-chip-label-m" aria-hidden="true"></span>
                  @if($item->rarest_mutation_count !== null)
                  <span class="sab-mut-chip-count">{{ $formatCount($item->rarest_mutation_count) }}</span>
                  @endif
                </span>
                @endif
              @endif
              @if($rarestTraitLabel)
                @if($rarestTraitHref)
                <a href="{{ $rarestTraitHref }}" title="{{ $rarestTraitLabel }}" class="sab-mut-chip">
                  <span class="sab-mut-chip-label sab-mut-chip-label-t" aria-hidden="true"></span>
                  @if($item->rarest_trait_count !== null)
                  <span class="sab-mut-chip-count">{{ $formatCount($item->rarest_trait_count) }}</span>
                  @endif
                </a>
                @else
                <span class="sab-mut-chip" title="{{ $rarestTraitLabel }}">
                  <span class="sab-mut-chip-label sab-mut-chip-label-t" aria-hidden="true"></span>
                  @if($item->rarest_trait_count !== null)
                  <span class="sab-mut-chip-count">{{ $formatCount($item->rarest_trait_count) }}</span>
                  @endif
                </span>
                @endif
              @endif
            </div>
            <div class="hidden sm:block">
              <div>
                @if($rarestMutationLabel)
                  @if($rarestMutationHref)
                  <a href="{{ $rarestMutationHref }}" class="group {{ $mutColRowClass }}">
                    <span class="sab-mut-name {{ $mutColNameClass }}">{{ $rarestMutationLabel }}</span>
                    @if($item->rarest_mutation_count !== null)
                    <span class="sab-mut-count whitespace-nowrap">{{ $formatCount($item->rarest_mutation_count) }}</span>
                    @endif
                  </a>
                  @else
                  <span class="{{ $mutColRowClass }}">
                    <span class="sab-mut-name min-w-0 font-sans text-xs leading-snug text-slate-500 sm:text-sm sm:text-slate-300">{{ $rarestMutationLabel }}</span>
                    @if($item->rarest_mutation_count !== null)
                    <span class="sab-mut-count whitespace-nowrap">{{ $formatCount($item->rarest_mutation_count) }}</span>
                    @endif
                  </span>
                  @endif
                @else
                <span class="font-sans text-slate-500">—</span>
                @endif
              </div>
              @if($rarestTraitLabel)
              <div class="mt-1">
                @if($rarestTraitHref)
                <a href="{{ $rarestTraitHref }}" class="group {{ $mutColRowClass }}">
                  <span class="sab-mut-name {{ $mutColNameClass }}">{{ $rarestTraitLabel }}</span>
                  @if($item->rarest_trait_count !== null)
                  <span class="sab-mut-count whitespace-nowrap">{{ $formatCount($item->rarest_trait_count) }}</span>
                  @endif
                </a>
                @else
                <span class="{{ $mutColRowClass }}">
                  <span class="sab-mut-name min-w-0 font-sans text-xs leading-snug text-slate-500 sm:text-sm sm:text-slate-300">{{ $rarestTraitLabel }}</span>
                  @if($item->rarest_trait_count !== null)
                  <span class="sab-mut-count whitespace-nowrap">{{ $formatCount($item->rarest_trait_count) }}</span>
                  @endif
                </span>
                @endif
              </div>
              @endif
            </div>
            @else
            <span class="font-sans text-slate-500">—</span>
            @endif
          </td>
          <td class="px-2 py-2 sm:px-4 sm:py-3 hidden md:table-cell align-top">
            @if($ec !== null)
            <span class="brainrot-signal {{ $sigToneClass }} inline-flex items-center font-medium" data-signal-symbol="{{ $sigSymbol }}" aria-hidden="true"></span>
            @else
            <span class="text-slate-600">—</span>
            @endif
          </td>
        </tr>
        @endforeach
      </tbody>
    </table>
    </div>
    <div id="brainrot-show-all-wrap" class="sab-list-table-footer bg-white/[0.02] py-3">
      <button id="brainrot-show-all" type="button"
              class="bg-transparent px-2 py-1 text-xs font-semibold text-cyan-300 hover:text-cyan-200 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-cyan-500/50">
        {{ $t['home_show_all'] }}
      </button>
      <div id="brainrot-search-empty" class="hidden px-3 py-4 text-center text-sm" aria-live="polite">
        <p class="font-semibold text-slate-100">{{ $t['search_empty_title'] ?? $t['search_empty'] }}</p>
        <p class="mt-1 text-slate-400">
          Try another Brainrot name, rarity, or count.
        </p>
      </div>
    </div>
  </div>

  <p id="brainrot-table-updated" class="text-xs text-slate-500 mt-3">{{ $t['table_updated'] }}</p>
  @php
    $wikiShortcutPrefix = rtrim((string) (
      $productUrlPrefix
        ?? (str_starts_with((string) ($urlPrefix ?? ''), '/seo/sab/preview') ? '/seo/sab/preview' : '')
    ), '/');
  @endphp
  @include('seo.sab.partials._wiki-shortcut-module', [
    'variant' => 'home',
    'lead' => 'Exist counts can move after an Admin Abuse window or a Rebirth. Open the Wiki for the current schedule and the full Rebirth requirements.',
    'wikiHubHref' => $wikiShortcutPrefix.'/'.\App\Services\Seo\SabRenderService::PAGE_WIKI,
    'adminAbuseHref' => $wikiShortcutPrefix.'/'.\App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_ADMIN_ABUSE,
    'rebirthsHref' => $wikiShortcutPrefix.'/'.\App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_REBIRTHS,
  ])
</section>

<section id="overview" class="mb-8">
  <h2 class="mb-3 text-xl font-black text-slate-100">{{ $t['home_overview_h2'] ?? 'Overview' }}</h2>
  <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
    <div class="rounded-lg border border-white/10 bg-slate-900 px-4 py-3">
      <div class="text-2xl font-black text-cyan-400">{{ number_format($stats['total']) }}</div>
      <div class="mt-1 text-xs font-semibold uppercase leading-tight tracking-wide text-slate-500">{{ $t['stats_total'] }}</div>
    </div>
    <div class="rounded-lg border border-white/10 bg-slate-900 px-4 py-3">
      <div class="text-2xl font-black text-pink-400">{{ $stats['lowest'] !== null ? number_format($stats['lowest']) : '—' }}</div>
      <div class="mt-1 text-xs font-semibold uppercase leading-tight tracking-wide text-slate-500">{{ $t['stats_lowest'] }}</div>
    </div>
    <div class="rounded-lg border border-white/10 bg-slate-900 px-4 py-3">
      <div class="text-2xl font-black text-green-400">{{ $stats['highest'] !== null ? $formatCount($stats['highest']) : '—' }}</div>
      <div class="mt-1 text-xs font-semibold uppercase leading-tight tracking-wide text-slate-500">{{ $t['stats_highest'] }}</div>
    </div>
    <div class="rounded-lg border border-white/10 bg-slate-900 px-4 py-3">
      <div class="text-2xl font-black text-slate-200">{{ $statsMonthYear ?? date('M Y') }}</div>
      <div class="mt-1 text-xs font-semibold uppercase leading-tight tracking-wide text-slate-500">{{ $t['stats_snapshot'] }}</div>
    </div>
  </div>
</section>

<section id="rare" class="mb-16 scroll-mt-20">
  <div class="mb-4">
    <h2 class="text-xl font-black text-slate-100">{{ $t['home_latest_h2'] }}</h2>
    <p class="mt-1 text-sm text-slate-500">{{ $t['home_latest_intro'] }}</p>
  </div>
  <div class="overflow-hidden rounded-xl border border-white/10 bg-slate-900">
    @foreach($topRareItems as $rank => $entry)
    @php
      $rankNumber = $rank + 1;
      $isTop1 = $rankNumber === 1;
      $isTop3 = $rankNumber <= 3;
      $rowClass = $isTop1 ? 'sab-rare-row-top1' : ($isTop3 ? 'sab-rare-row-top3' : '');
      $rankClass = $isTop1 ? 'sab-rare-rank-top1' : ($isTop3 ? 'sab-rare-rank-top3' : '');
      $countClass = $isTop3 ? 'sab-rare-count-top3' : '';
      $rarityKey = \App\Services\Seo\SabRenderService::canonicalRarityKey($entry['rarity'] ?? '');
      $rarityLabel = $rarityKey !== '' ? $rarityLabelFor($rarityKey) : '';
      $thumbInitial = mb_strtoupper(mb_substr($entry['name'], 0, 1));
    @endphp
    <a href="{{ $productUrlPrefix }}/products/{{ $entry['slug'] }}" class="sab-rare-row group {{ $rowClass }} border-b border-white/5">
      <span class="sab-rare-rank {{ $rankClass }}">#{{ $rankNumber }}</span>
      @if($entry['imageSrc'])
      <img src="{{ $entry['imageSrc'] }}" alt="" width="48" height="48" class="sab-rare-thumb" loading="lazy" />
      @else
      <div class="sab-rare-thumb sab-rare-thumb-placeholder" aria-hidden="true">{{ $thumbInitial !== '' ? $thumbInitial : '—' }}</div>
      @endif
      <div class="min-w-0 flex-1">
        <div class="sab-rare-name font-semibold text-slate-100 group-hover:text-cyan-200">{{ $entry['name'] }}</div>
        @if($rarityLabel !== '')
        <div class="sab-rare-meta">
          <span class="brainrot-rarity-pill inline-flex items-center {{ $badgeClassFor($entry['rarity']) }}">{{ $rarityLabel }}</span>
        </div>
        @endif
      </div>
      <div class="sab-rare-count {{ $countClass }}">{{ $formatCount($entry['existCount']) }}</div>
    </a>
    @endforeach
  </div>
</section>

<section id="recent" class="mb-16 scroll-mt-20">
  <div class="mb-4">
    <h2 class="text-xl font-black text-slate-100">{{ $t['home_recent_h2'] }}</h2>
    <p class="mt-1 text-sm text-slate-500">{{ $t['home_recent_intro'] }}</p>
  </div>
  <div class="overflow-hidden rounded-xl border border-white/10 bg-slate-900">
    @foreach($recentlyChangedItems as $entry)
    <a href="{{ $productUrlPrefix }}/products/{{ $entry['slug'] }}" class="flex items-center justify-between gap-4 border-b border-white/5 px-4 py-3 hover:bg-white/[0.04] transition-colors">
      <div class="min-w-0">
        <div class="truncate font-semibold text-slate-100">{{ $entry['name'] }}</div>
        <div class="mt-1 text-xs text-slate-500">{{ $formatDate($entry['latestDate']) }}</div>
      </div>
      <div class="shrink-0 font-mono text-sm text-cyan-300">{{ $formatCount($entry['existCount']) }}</div>
    </a>
    @endforeach
  </div>
</section>

<section id="how" class="mb-16 scroll-mt-20">
  <h2 class="mb-3 text-xl font-black">{{ $t['how_h2'] }}</h2>
  <div class="max-w-3xl space-y-3 text-sm leading-6 text-slate-400">
    <p>{!! $t['how_p1'] !!}</p>
    <p>{{ $t['how_p2'] }}</p>
  </div>
</section>

<section id="updates" class="mb-16 scroll-mt-20">
  <h2 class="mb-3 text-xl font-black">{{ $t['home_update_h2'] }}</h2>
  <div class="max-w-3xl space-y-3 text-sm leading-6 text-slate-400">
    <p>{{ $t['home_update_p1'] }}</p>
    <p>{{ $t['home_update_p2'] }}</p>
  </div>
</section>

<section id="faq" class="mb-16 scroll-mt-20 mt-10 grid gap-4">
  <h2 class="text-2xl font-bold text-slate-100">{{ $t['faq_h2'] }}</h2>
  @foreach($t['faq_items'] as $faqItem)
  <div class="rounded-2xl border border-white/10 bg-white/5 p-5">
    <h3 class="font-bold text-lg text-slate-100">{{ $faqItem[0] }}</h3>
    <p class="text-slate-300 leading-7 mt-2">{!! $faqItem[1] !!}</p>
  </div>
  @endforeach
</section>
@endsection

@section('scripts')
<script>
  (() => {
    const input = document.getElementById('brainrot-search');
    const tbody = document.getElementById('brainrot-list');
    const count = document.getElementById('brainrot-search-count');
    const empty = document.getElementById('brainrot-search-empty');
    const tagBtns = Array.from(document.querySelectorAll('#rarity-tags .tag-btn'));
    const newSearchBtn = document.getElementById('brainrot-new-search');
    const toggle = document.getElementById('brainrot-show-all');
    const toggleWrap = document.getElementById('brainrot-show-all-wrap');
    const sortBtns = Array.from(document.querySelectorAll('[data-sort-key]'));
    const PRODUCT_PREFIX = {!! json_encode($productUrlPrefix ?? '', JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!};
    var DATA_URL = {!! json_encode($homeDataUrl ?? '', JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!};
    let ALL_ROWS = {!! !empty($homeDataUrl) ? '[]' : json_encode($ssrHomeRows ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!};
    let rows = ALL_ROWS.slice();
    const INITIAL_VISIBLE = {{ (int) $ssrVisibleCount }};
    const INITIAL_TOTAL = {{ (int) $homeTotalCount }};
    const defaultLimit = {{ max(1, (int) ($ssrVisibleCount ?: 40)) }};
    const LOAD_STEP = 50;
    const showingAllTpl = {!! json_encode($t['search_showing_all']) !!};
    const showingFiltered = {!! json_encode($t['search_showing_filtered']) !!};
    const showAllLabel = {!! json_encode($t['home_show_all']) !!};
    const normalize = value => String(value || '').toLowerCase().replace(/\s+/g, ' ').trim();
    const esc = value => String(value ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
    const slugify = value => normalize(value).replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
    const imgAttrs = idx => idx === 0
      ? 'fetchpriority="high" decoding="async"'
      : (idx < 6 ? 'decoding="async"' : 'loading="lazy" decoding="async"');
    const rarityClass = key => ({
      common: 'brainrot-rarity-common',
      rare: 'brainrot-rarity-rare',
      epic: 'brainrot-rarity-epic',
      legendary: 'brainrot-rarity-legendary',
      mythic: 'brainrot-rarity-mythic',
      'brainrot god': 'brainrot-rarity-brainrot-god',
      secret: 'brainrot-rarity-secret',
      og: 'brainrot-rarity-og',
    }[key] || 'brainrot-rarity-default');
    const signalTone = key => key === 'very_high'
      ? 'brainrot-signal-high'
      : (key === 'medium' ? 'brainrot-signal-medium' : 'brainrot-signal-low');

    let activeTag = '';
    let visibleLimit = defaultLimit;
    let activeSort = { key: '', direction: '' };
    let dataLoaded = !DATA_URL;
    let loadPromise = null;
    let searchTimer = null;
    let renderSeq = 0;

    const yieldToPaint = fn => {
      const seq = ++renderSeq;
      const run = () => {
        if (seq === renderSeq) fn();
      };
      if (typeof window.requestAnimationFrame === 'function') {
        window.requestAnimationFrame(() => window.setTimeout(run, 0));
      } else {
        window.setTimeout(run, 0);
      }
    };

    tbody?.addEventListener('click', event => {
      if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
      }
      if (event.target.closest('a, button, input, select, textarea')) {
        return;
      }
      const row = event.target.closest('tr[data-row-href]');
      if (row && row.dataset.rowHref) {
        window.location.href = row.dataset.rowHref;
      }
    });

    const mutationChip = (label, countValue, href, kind) => {
      if (!label) return '';
      const countHtml = countValue != null ? `<span class="sab-mut-chip-count">${esc(countValue)}</span>` : '';
      const inner = `<span class="sab-mut-chip-label sab-mut-chip-label-${kind}" aria-hidden="true"></span>${countHtml}`;
      return href
        ? `<a href="${esc(href)}" title="${esc(label)}" class="sab-mut-chip">${inner}</a>`
        : `<span class="sab-mut-chip" title="${esc(label)}">${inner}</span>`;
    };

    const mutationDesktop = (label, countValue, href) => {
      if (!label) return '<span class="font-sans text-slate-500">—</span>';
      const countHtml = countValue != null ? `<span class="sab-mut-count whitespace-nowrap">${esc(countValue)}</span>` : '';
      const body = `<span class="sab-mut-name min-w-0 font-sans text-xs leading-snug text-slate-500 group-hover:text-cyan-300 sm:text-sm sm:text-slate-300">${esc(label)}</span>${countHtml}`;
      return href
        ? `<a href="${esc(href)}" class="group flex flex-col gap-0.5 sm:flex-row sm:items-baseline sm:gap-3">${body}</a>`
        : `<span class="flex flex-col gap-0.5 sm:flex-row sm:items-baseline sm:gap-3"><span class="sab-mut-name min-w-0 font-sans text-xs leading-snug text-slate-500 sm:text-sm sm:text-slate-300">${esc(label)}</span>${countHtml}</span>`;
    };

    const rowHtml = (row, idx) => {
      const rarity = row.r || '';
      const badge = rarityClass(rarity);
      const canOpen = !!row.link && !!row.s;
      const href = canOpen ? `${PRODUCT_PREFIX}/products/${row.s}` : '';
      const mutationHref = canOpen && row.mn ? `${href}#mutation-${slugify(row.mn)}` : '';
      const traitHref = canOpen && row.tn ? `${href}#trait-${slugify(row.tn)}` : '';
      const newBadge = row.nw ? '<span class="brainrot-new-pill inline-flex shrink-0 items-center">NEW</span>' : '';
      const name = esc(row.n || '');
      const nameBlock = row.rl
        ? `<div class="sab-brainrot-mobile-meta brainrot-title-line"><span class="sab-brainrot-name min-w-0">${name}</span>${newBadge}<span class="brainrot-rarity-pill brainrot-inline-rarity inline-flex shrink-0 items-center ${badge}">${esc(row.rl)}</span></div><div class="sab-brainrot-name-only sab-brainrot-name">${name}${row.nw ? ' <span class="brainrot-new-pill ml-1 inline-flex align-middle">NEW</span>' : ''}</div>`
        : `<div class="sab-brainrot-name">${name}${row.nw ? ' <span class="brainrot-new-pill ml-1 inline-flex align-middle">NEW</span>' : ''}</div>`;
      const thumb = row.img
        ? `<img src="${esc(row.img)}" alt="${name}" width="64" height="64" class="sab-brainrot-thumb h-14 w-14 shrink-0 object-contain sm:h-20 sm:w-20" ${imgAttrs(idx)} />`
        : '<div class="sab-brainrot-thumb h-14 w-14 sm:h-20 sm:w-20 shrink-0"></div>';
      const linkOpen = canOpen ? `<a href="${esc(href)}" class="sab-brainrot-link flex min-w-0 items-center gap-2 sm:gap-3 hover:text-cyan-300">` : '<div class="sab-brainrot-link flex min-w-0 items-center gap-2 sm:gap-3">';
      const linkClose = canOpen ? '</a>' : '</div>';
      let countCell = '<div class="sab-exist-count-main text-slate-600">—</div>';
      if (row.k === 'known') countCell = `<div class="sab-exist-count-main">${esc(row.ecs)}</div>`;
      if (row.k === 'estimated') countCell = `<div class="sab-exist-count-main text-slate-400">${esc(row.ecs)}</div><div class="mt-0.5 inline-flex items-center rounded px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wider bg-yellow-400/10 text-yellow-300" title="${name} exist count ${esc(row.ecs)}" aria-label="${name} exist count ${esc(row.ecs)}">~</div>`;
      const mutationCell = row.mn || row.tn
        ? `<div class="sab-mut-chips sm:hidden">${mutationChip(row.mn, row.mc, mutationHref, 'm')}${mutationChip(row.tn, row.tc, traitHref, 't')}</div><div class="hidden sm:block"><div>${mutationDesktop(row.mn, row.mc, mutationHref)}</div>${row.tn ? `<div class="mt-1">${mutationDesktop(row.tn, row.tc, traitHref)}</div>` : ''}</div>`
        : '<span class="font-sans text-slate-500">—</span>';
      const signal = row.ss
        ? `<span class="brainrot-signal ${signalTone(row.sk)} inline-flex items-center font-medium" data-signal-symbol="${esc(row.ss)}" aria-hidden="true"></span>`
        : '<span class="text-slate-600">—</span>';

      return `<tr class="sab-rarity-row ${badge} transition-colors${canOpen ? ' cursor-pointer' : ''}" data-search="${esc(row.q || '')}" data-rarity="${esc(rarity)}" data-is-new="${row.nw ? '1' : '0'}" data-sort-exist="${esc(row.e ?? '')}" data-sort-tier="${esc(row.tier ?? 2)}"${canOpen ? ` data-row-href="${esc(href)}"` : ''}><td class="sab-col-brainrot pl-2.5 pr-2.5 py-2 sm:px-4 sm:py-3 font-medium align-top">${linkOpen}${thumb}<div class="min-w-0 flex-1 overflow-hidden">${nameBlock}</div>${linkClose}</td><td class="sab-col-rarity px-2 py-2 sm:px-4 sm:py-3 hidden sm:table-cell align-top">${row.rl ? `<span class="brainrot-rarity-pill brainrot-table-rarity inline-flex items-center ${badge}">${esc(row.rl)}</span>` : '<span class="text-slate-600">—</span>'}</td><td class="sab-col-count sab-count-cell px-2 py-2 sm:px-4 sm:py-3 font-mono align-top tabular-nums text-sm leading-tight whitespace-nowrap">${countCell}</td><td class="sab-col-mut sab-mut-cell px-2 py-2 sm:px-4 sm:py-3 align-top font-mono tabular-nums text-sm leading-tight">${mutationCell}</td><td class="px-2 py-2 sm:px-4 sm:py-3 hidden md:table-cell align-top">${signal}</td></tr>`;
    };

    const update = ({ appendFrom = null } = {}) => {
      const q = normalize(input?.value || '');
      const filtered = rows.filter(row => {
        const matchQ = !q || normalize(row.q || '').includes(q);
        const matchTag = !activeTag || (row.r || '') === activeTag;
        return matchQ && matchTag;
      });

      const limit = Math.min(visibleLimit, filtered.length);
      if (tbody) {
        if (appendFrom !== null && tbody.children.length === appendFrom && limit > appendFrom) {
          const batchHtml = filtered.slice(appendFrom, limit).map((row, i) => rowHtml(row, appendFrom + i)).join('');
          tbody.insertAdjacentHTML('beforeend', batchHtml);
        } else {
          tbody.innerHTML = filtered.slice(0, limit).map((row, idx) => rowHtml(row, idx)).join('');
        }
      }

      const total = rows.length;
      const remaining = Math.max(0, filtered.length - limit);
      if (count) {
        count.textContent = (!q && !activeTag && remaining === 0)
          ? showingAllTpl.replace('{total}', total)
          : showingFiltered.replace('{visible}', limit).replace('{total}', filtered.length);
      }

      const hasNoResults = filtered.length === 0;
      if (empty) {
        empty.classList.toggle('hidden', !hasNoResults);
        empty.style.display = hasNoResults ? 'block' : 'none';
      }
      if (toggle) {
        toggle.style.display = remaining > 0 ? 'block' : 'none';
        if (remaining > 0) {
          toggle.textContent = `${showAllLabel} (${remaining})`;
        }
      }
      if (toggleWrap) {
        if (!hasNoResults && remaining === 0) {
          toggleWrap.style.display = 'none';
        } else {
          toggleWrap.style.removeProperty('display');
        }
      }
      if (newSearchBtn) {
        newSearchBtn.dataset.active = q === 'new' ? 'true' : 'false';
      }
    };

    const ensureDataLoaded = () => {
      if (dataLoaded) return Promise.resolve(true);
      if (loadPromise) return loadPromise;
      loadPromise = fetch(DATA_URL, { credentials: 'same-origin' })
        .then(response => {
          if (!response.ok) throw new Error(`Exist count catalog request failed: ${response.status}`);
          return response.json();
        })
        .then(payload => {
          if (!payload || !Array.isArray(payload.rows)) throw new Error('Exist count catalog is invalid.');
          ALL_ROWS = payload.rows;
          rows = ALL_ROWS.slice();
          dataLoaded = true;
          return true;
        })
        .catch(error => {
          loadPromise = null;
          console.error('SAB home catalog failed', error);
          return false;
        });
      return loadPromise;
    };

    const sortRows = key => {
      const nextDirection = activeSort.key === key && activeSort.direction === 'asc' ? 'desc' : 'asc';
      activeSort = { key, direction: nextDirection };

      rows = [...ALL_ROWS].sort((a, b) => {
        if (key === 'exist') {
          const at = Number.parseInt(a.tier || '2', 10);
          const bt = Number.parseInt(b.tier || '2', 10);
          if (at !== bt) return at - bt;
        }

        const av = Number.parseFloat(a.e ?? '');
        const bv = Number.parseFloat(b.e ?? '');
        const aMissing = Number.isNaN(av);
        const bMissing = Number.isNaN(bv);

        if (aMissing && bMissing) return 0;
        if (aMissing) return 1;
        if (bMissing) return -1;

        return nextDirection === 'asc' ? av - bv : bv - av;
      });

      sortBtns.forEach(btn => {
        const isActive = btn.dataset.sortKey === key;
        btn.setAttribute('aria-sort', isActive ? (nextDirection === 'asc' ? 'ascending' : 'descending') : 'none');
        const indicator = btn.querySelector('.sab-sort-indicator');
        if (indicator) indicator.textContent = isActive ? (nextDirection === 'asc' ? '↑' : '↓') : '↕';
      });

      update();
    };

    const syncInitialUi = () => {
      const remaining = Math.max(0, INITIAL_TOTAL - INITIAL_VISIBLE);
      const hasNoResults = INITIAL_TOTAL === 0;
      if (count) {
        count.textContent = remaining === 0
          ? showingAllTpl.replace('{total}', INITIAL_TOTAL)
          : showingFiltered.replace('{visible}', INITIAL_VISIBLE).replace('{total}', INITIAL_TOTAL);
      }
      if (empty) {
        empty.classList.toggle('hidden', !hasNoResults);
        empty.style.display = hasNoResults ? 'block' : 'none';
      }
      if (toggle) {
        toggle.style.display = remaining > 0 ? 'block' : 'none';
        toggle.textContent = showAllLabel;
      }
      if (toggleWrap) {
        if (!hasNoResults && remaining === 0) {
          toggleWrap.style.display = 'none';
        } else {
          toggleWrap.style.removeProperty('display');
        }
      }
    };

    tagBtns.forEach(btn => {
      btn.addEventListener('click', () => {
        tagBtns.forEach(b => {
          b.dataset.active = b === btn ? 'true' : 'false';
        });
        yieldToPaint(() => {
          ensureDataLoaded().then(ok => {
            if (!ok) return;
            activeTag = btn.dataset.tag;
            visibleLimit = defaultLimit;
            if (input && normalize(input.value) === 'new') {
              input.value = '';
            }
            update();
          });
        });
      });
    });

    if (newSearchBtn) {
      newSearchBtn.addEventListener('click', () => {
        const nextIsNew = normalize(input?.value || '') !== 'new';
        newSearchBtn.dataset.active = nextIsNew ? 'true' : 'false';
        yieldToPaint(() => {
          ensureDataLoaded().then(ok => {
            if (!ok) return;
            if (input) {
              input.value = nextIsNew ? 'new' : '';
              input.focus();
            }
            visibleLimit = defaultLimit;
            update();
          });
        });
      });
    }

    toggle?.addEventListener('click', () => {
      yieldToPaint(() => {
        ensureDataLoaded().then(ok => {
          if (!ok) return;
          const prevLimit = visibleLimit;
          visibleLimit += LOAD_STEP;
          update({ appendFrom: prevLimit });
        });
      });
    });

    sortBtns.forEach(btn => {
      btn.addEventListener('click', () => {
        yieldToPaint(() => {
          ensureDataLoaded().then(ok => {
            if (!ok) return;
            visibleLimit = defaultLimit;
            sortRows(btn.dataset.sortKey);
          });
        });
      });
    });

    input?.addEventListener('focus', () => {
      ensureDataLoaded();
    }, { passive: true });

    input?.addEventListener('input', () => {
      if (searchTimer) clearTimeout(searchTimer);
      searchTimer = setTimeout(() => {
        yieldToPaint(() => {
          ensureDataLoaded().then(ok => {
            if (!ok) return;
            visibleLimit = defaultLimit;
            update();
          });
        });
      }, 150);
    });

    syncInitialUi();
  })();
</script>
@endsection

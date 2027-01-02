@extends('seo.sab.layout')

@once
@push('head')
<link rel="stylesheet" href="/static/css/sab-lists.css?v={{ filemtime(public_path('static/css/sab-lists.css')) }}" />
@endpush
@endonce

@section('content')
@php
  $listPerPage = (int) ($listPerPage ?? \App\Services\Seo\SabRenderService::VALUE_LIST_PER_PAGE);
  $ssrRows = $ssrValueListRows ?? array_slice($valueListRows ?? [], 0, $listPerPage);
  $trackedTotal = (int) ($listStatTotal ?? count($valueListRows ?? []));
  $ssrRenderedCount = count($ssrRows);
  $initialRemaining = max(0, $trackedTotal - $ssrRenderedCount);
  $initialNextBatch = min($listPerPage, $initialRemaining);
  $rarityFilters = ['ALL', 'OG', 'SECRET', 'BRAINROT GOD', 'MYTHIC', 'LEGENDARY'];
  $demandFilters = ['ALL', 'AMAZING', 'HIGH', 'NORMAL', 'LOW', 'TERRIBLE'];
  $trendFilters = ['ALL', 'RISING', 'STABLE', 'LOWERING'];
  $formatCompactRobux = static function (?float $value): string {
    if ($value === null) {
      return '—';
    }
    $abs = abs($value);
    if ($abs >= 1_000_000) {
      return rtrim(rtrim(number_format($value / 1_000_000, 1, '.', ''), '0'), '.') . 'M';
    }
    if ($abs >= 1_000) {
      return rtrim(rtrim(number_format($value / 1_000, 1, '.', ''), '0'), '.') . 'k';
    }

    return number_format($value);
  };
  $demandClass = static function (string $label): string {
    $key = strtolower(trim($label));
    return match (true) {
      in_array($key, ['amazing', 'insane', 'high', 'booming'], true) => 'is-high',
      in_array($key, ['normal', 'medium'], true) => 'is-mid',
      $key === 'low' => 'is-low',
      $key === 'terrible' => 'is-bad',
      default => 'is-flat',
    };
  };
  $trendClass = static function (string $label): string {
    $key = strtolower(trim($label));
    return match ($key) {
      'rising' => 'is-up',
      'lowering' => 'is-down',
      default => 'is-flat',
    };
  };
  $rarityClass = static function (string $key): string {
    return match (strtolower(trim($key))) {
      'og' => 'is-og',
      'secret' => 'is-secret',
      'brainrot god', 'brainrot_god' => 'is-god',
      'legendary' => 'is-legendary',
      'mythic' => 'is-mythic',
      default => 'is-flat',
    };
  };
@endphp

@php
  $heroBadge = (string) ($t['value_list_hero_badge'] ?? 'Live market index');
  $todayTitle = (string) ($t['value_list_today_title'] ?? "Today's summary");
  $biggestGainLabel = (string) ($t['value_list_biggest_gain'] ?? 'Biggest gain');
  $biggestDropLabel = (string) ($t['value_list_biggest_drop'] ?? 'Biggest drop');
  $noMoversLabel = (string) ($t['value_list_no_movers'] ?? 'No movers today yet.');
  $rarityLabelHeading = (string) ($t['value_list_rarity_label'] ?? 'Rarity');
  $demandLabelHeading = (string) ($t['value_list_demand_label'] ?? 'Demand');
  $trendLabelHeading = (string) ($t['value_list_trend_label'] ?? 'Trend');
  $prevLabelHeading = (string) ($t['value_list_prev_label'] ?? 'Previous');
  $changeLabelHeading = (string) ($t['value_list_change_label'] ?? 'Change');
  $incomeLabelHeading = (string) ($t['value_list_income_label'] ?? 'Income');
  $existLabelHeading = (string) ($t['value_list_exist_label'] ?? 'Exist Count');
  $openCalculatorLabel = (string) ($t['value_list_open_calculator'] ?? 'Open SAB Trading Calculator');
  $vlCalcHref = $calculatorHref ?? (rtrim((string) ($urlPrefix ?? ''), '/') . '/' . \App\Services\Seo\SabRenderService::PAGE_TRADING_CALCULATOR);
  $vlMutationsHref = $mutationsHref ?? (rtrim((string) ($productUrlPrefix ?? ''), '/') . '/' . \App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_MUTATIONS);
  $top10Rows = array_slice($ssrRows, 0, 10);
@endphp

<header class="py-5">
  <span class="sab-vl-hero-label">{{ $heroBadge }}</span>
  <h1 class="mt-3 text-3xl md:text-4xl font-black tracking-tight text-slate-100">
    {{ $t['value_list_h1'] }}
  </h1>
  <p class="mt-3 text-sm leading-relaxed text-slate-400">{{ $t['value_list_intro'] }}</p>
  @if(!empty($calculatorLastUpdatedLabel))
  <p class="mt-3 text-xs font-semibold uppercase tracking-wide text-slate-500">
    {{ $lastUpdateLabel ?? 'Last update' }}: <time datetime="{{ $calculatorLastUpdatedAt }}">{{ $calculatorLastUpdatedLabel }}</time>
    @if(!empty($valueChangesHref ?? null))
    <span aria-hidden="true"> · </span><a href="{{ $valueChangesHref }}" class="text-cyan-300 underline hover:text-cyan-100">{{ $valueTrendsLabel ?? 'View Daily Value Trends' }}</a>
    @endif
  </p>
  @endif
  <nav aria-label="Value tools" style="display:flex;flex-wrap:wrap;align-items:center;gap:0.5rem;margin-top:0.75rem;">
    <a href="{{ $vlCalcHref }}" style="display:inline-flex;align-items:center;padding:0.35rem 0.85rem;border-radius:9999px;border:1px solid rgba(34,211,238,0.45);background:rgba(15,23,42,0.9);color:#67e8f9;font-size:0.75rem;font-weight:700;text-decoration:none;white-space:nowrap;">{{ $openCalculatorLabel }}</a>
    @if(!empty($valueChangesHref ?? null))
    <a href="{{ $valueChangesHref }}" style="display:inline-flex;align-items:center;padding:0.35rem 0.85rem;border-radius:9999px;border:1px solid rgba(255,255,255,0.16);background:rgba(15,23,42,0.85);color:#e2e8f0;font-size:0.75rem;font-weight:700;text-decoration:none;white-space:nowrap;">{{ $valueTrendsLabel ?? 'Daily Value Changes' }}</a>
    @endif
    <a href="{{ $vlMutationsHref }}" style="display:inline-flex;align-items:center;padding:0.35rem 0.85rem;border-radius:9999px;border:1px solid rgba(255,255,255,0.16);background:rgba(15,23,42,0.85);color:#e2e8f0;font-size:0.75rem;font-weight:700;text-decoration:none;white-space:nowrap;">Mutations Guide</a>
    @if($top10Rows !== [])
    <a href="#top-values" style="display:inline-flex;align-items:center;padding:0.35rem 0.85rem;border-radius:9999px;border:1px solid rgba(255,255,255,0.16);background:rgba(15,23,42,0.85);color:#cbd5e1;font-size:0.75rem;font-weight:700;text-decoration:none;white-space:nowrap;">Top 10 Table</a>
    @endif
  </nav>
  @if(($locale ?? 'en') === 'en')
  @include('seo.sab.partials._trades-launch-notice')
  @endif
  @php
    $todayTopGainer = is_array($todayTopGainer ?? null) ? $todayTopGainer : null;
    $todayTopLoser = is_array($todayTopLoser ?? null) ? $todayTopLoser : null;
  @endphp
  <div class="sab-vl-today">
    <h2 class="sab-vl-today__title">{{ $todayTitle }}</h2>
    @if($todayTopGainer || $todayTopLoser)
    <div class="sab-vl-today__list">
      <div class="sab-vl-today__row">
        <span class="sab-vl-today__label">{{ $biggestGainLabel }}</span>
        @if($todayTopGainer)
          @if(!empty($todayTopGainer['productUrl']))
          <a class="sab-vl-today__name" href="{{ $todayTopGainer['productUrl'] }}">{{ $todayTopGainer['itemName'] ?? '—' }}</a>
          @else
          <span class="sab-vl-today__name">{{ $todayTopGainer['itemName'] ?? '—' }}</span>
          @endif
          <span class="sab-vl-today__pct is-up">{{ $todayTopGainer['deltaPctLabel'] ?? '—' }}</span>
          <span>{{ $todayTopGainer['after'] ?? '—' }}</span>
        @else
          <span>—</span>
        @endif
      </div>
      <div class="sab-vl-today__row">
        <span class="sab-vl-today__label">{{ $biggestDropLabel }}</span>
        @if($todayTopLoser)
          @if(!empty($todayTopLoser['productUrl']))
          <a class="sab-vl-today__name" href="{{ $todayTopLoser['productUrl'] }}">{{ $todayTopLoser['itemName'] ?? '—' }}</a>
          @else
          <span class="sab-vl-today__name">{{ $todayTopLoser['itemName'] ?? '—' }}</span>
          @endif
          <span class="sab-vl-today__pct is-down">{{ $todayTopLoser['deltaPctLabel'] ?? '—' }}</span>
          <span>{{ $todayTopLoser['after'] ?? '—' }}</span>
        @else
          <span>—</span>
        @endif
      </div>
    </div>
    @else
    <p class="sab-vl-today__empty">{{ $noMoversLabel }}</p>
    @endif
  </div>
</header>

<section id="list" class="mb-16 mt-2 scroll-mt-20">
  <h2 class="text-lg md:text-xl font-black tracking-tight text-slate-100 mb-3">{{ $t['value_list_table_h2'] ?? 'All SAB Values & Brainrot Trading Values' }}</h2>
  <div class="sab-vl-toolbar">
    <label class="sab-vl-search">
      <span class="sr-only">{{ $t['search_placeholder'] ?? 'Search' }}</span>
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/>
      </svg>
      <input id="brainrot-search" type="search" placeholder="{{ $t['search_placeholder'] }}" autocomplete="off" />
    </label>
    <label class="sab-vl-sort">
      <span class="sr-only">Sort by</span>
      <select id="brainrot-sort" aria-label="Sort items">
        <option value="value_desc" selected>Value ↓</option>
        <option value="value_asc">Value ↑</option>
        <option value="income_desc">{{ $incomeLabelHeading }} ($/s) ↓</option>
        <option value="exist_asc">Rarest ({{ $existLabelHeading }} ↑)</option>
        <option value="name_asc">A–Z</option>
      </select>
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/>
      </svg>
    </label>
  </div>
  <p class="sab-vl-meta-line">
    <span id="brainrot-tracked-count"><strong class="sab-vl-meta-num">{{ number_format($trackedTotal) }}</strong> brainrots tracked</span>
    <span aria-hidden="true">·</span>
    <span id="brainrot-search-count" aria-live="polite"><strong class="sab-vl-meta-num">{{ number_format($trackedTotal) }}</strong> matches</span>
  </p>

  <div class="sab-vl-filters">
    <div class="sab-vl-filter-row" role="group" aria-label="Filter by rarity" data-filter-group="rarity">
      <span class="sab-vl-filter-label">{{ $rarityLabelHeading }}</span>
      @foreach($rarityFilters as $filter)
        <button type="button" class="sab-vl-chip{{ $filter === 'ALL' ? ' is-active' : '' }}" data-rarity-filter="{{ $filter }}" aria-pressed="{{ $filter === 'ALL' ? 'true' : 'false' }}">{{ $filter }}</button>
      @endforeach
    </div>
    <div class="sab-vl-filter-row" role="group" aria-label="Filter by demand" data-filter-group="demand">
      <span class="sab-vl-filter-label">{{ $demandLabelHeading }}</span>
      @foreach($demandFilters as $filter)
        <button type="button" class="sab-vl-chip{{ $filter === 'ALL' ? ' is-active' : '' }}" data-demand-filter="{{ $filter }}" aria-pressed="{{ $filter === 'ALL' ? 'true' : 'false' }}">{{ $filter }}</button>
      @endforeach
    </div>
    <div class="sab-vl-filter-row" role="group" aria-label="Filter by trend" data-filter-group="trend">
      <span class="sab-vl-filter-label">{{ $trendLabelHeading }}</span>
      @foreach($trendFilters as $filter)
        <button type="button" class="sab-vl-chip{{ $filter === 'ALL' ? ' is-active' : '' }}" data-trend-filter="{{ $filter }}" aria-pressed="{{ $filter === 'ALL' ? 'true' : 'false' }}">{{ $filter }}</button>
      @endforeach
    </div>
  </div>

  @once
  <svg hidden aria-hidden="true" style="position:absolute;width:0;height:0;overflow:hidden">
    <symbol id="sab-trend-up" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 7h6v6"/><path d="m22 7-8.5 8.5-5-5L2 17"/></symbol>
    <symbol id="sab-trend-down" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 17h6v-6"/><path d="m22 17-8.5-8.5-5 5L2 7"/></symbol>
    <symbol id="sab-trend-flat" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14"/></symbol>
  </svg>
  @endonce
  <div id="brainrot-list" class="sab-vl-grid" data-values-grid>
    @foreach($ssrRows as $row)
    @php
      $name = (string) ($row['n'] ?? $row['name'] ?? data_get($row['item'] ?? null, 'name', ''));
      $canOpenProduct = (bool) ($row['link'] ?? $row['canOpenProduct'] ?? false);
      $productSlug = (string) ($row['s'] ?? '');
      $productUrl = $productSlug !== ''
        ? rtrim((string) ($productUrlPrefix ?? ''), '/') . '/products/' . $productSlug
        : ($row['productUrl'] ?? '#');
      $direction = $row['d'] ?? $row['direction'] ?? 'stable';
      $changeClass = match ($direction) {
        'up' => 'is-up',
        'down' => 'is-down',
        default => 'is-flat',
      };
      $demandLabel = (string) ($row['dm'] ?? $row['demandLabel'] ?? '—');
      $trendLabel = (string) ($row['tr'] ?? $row['trendLabel'] ?? '—');
      $rarityKey = (string) ($row['rk'] ?? $row['rarityKey'] ?? '');
      $rarityLabel = (string) ($row['r'] ?? $row['rarityLabel'] ?? '');
      $mutations = array_values($row['mut'] ?? $row['mutationLabels'] ?? []);
      $visibleMuts = array_slice($mutations, 0, 4);
      $extraMuts = max(0, count($mutations) - count($visibleMuts));
      $currentValue = is_numeric($row['cvn'] ?? ($row['currentValue'] ?? null))
        ? (float) ($row['cvn'] ?? $row['currentValue'])
        : null;
      $incomeLabel = trim((string) ($row['inc'] ?? ($row['baseIncomeLabel'] ?? '')));
      $existLabel = trim((string) ($row['ec'] ?? ($row['existCountLabel'] ?? '')));
      $tag = $canOpenProduct ? 'a' : 'div';
    @endphp
    <{{ $tag }} class="sab-vl-card"@if($canOpenProduct) href="{{ $productUrl }}"@endif>
      <div class="sab-vl-card__head">
        <div class="sab-vl-card__thumb">
          @if(!empty($row['img'] ?? $row['imageSrc'] ?? null))
          <img src="{{ $row['img'] ?? $row['imageSrc'] }}" alt="{{ $name }}" width="56" height="56"@if($loop->first) fetchpriority="high"@elseif($loop->index >= 6) loading="lazy"@endif decoding="async" />
          @endif
        </div>
        <div class="min-w-0 flex-1">
          <h3 class="sab-vl-card__title">{{ $name }}</h3>
          <div class="sab-vl-card__badges">
            @if($rarityLabel !== '')
            <span class="sab-vl-badge {{ $rarityClass($rarityKey) }}">{{ $rarityLabel }}</span>
            @endif
            @if($demandLabel !== '—')
            <span class="sab-vl-badge {{ $demandClass($demandLabel) }}">{{ $demandLabel }}</span>
            @endif
            @php
              $trendSym = match (strtolower($trendLabel)) {
                'rising' => 'sab-trend-up',
                'lowering' => 'sab-trend-down',
                default => 'sab-trend-flat',
              };
            @endphp
            <svg class="sab-vl-trend-icon {{ $trendClass($trendLabel) }}" viewBox="0 0 24 24" aria-hidden="true"><use href="#{{ $trendSym }}"/></svg>
          </div>
        </div>
      </div>
      <div class="sab-vl-value-box">
        <div class="sab-vl-value-box__row">
          <span class="sab-vl-value-box__label">Robux</span>
          <span class="sab-vl-value-box__amount">
            <span>{{ $formatCompactRobux($currentValue) }}</span>
          </span>
        </div>
      </div>
      <div class="sab-vl-meta">
        @if($incomeLabel !== '')
        <div class="sab-vl-meta__row"><span>{{ $incomeLabelHeading }}</span><strong>{{ $incomeLabel }}</strong></div>
        @endif
        @if($existLabel !== '')
        <div class="sab-vl-meta__row"><span>{{ $existLabelHeading }}</span><strong>{{ $existLabel }}</strong></div>
        @endif
        <div class="sab-vl-meta__row"><span>{{ $prevLabelHeading }}</span><strong>{{ $row['pv'] ?? ($row['previousValueLabel'] ?? '—') }}</strong></div>
        <div class="sab-vl-meta__row">
          <span>{{ $changeLabelHeading }}</span>
          <strong class="sab-vl-delta {{ $changeClass }}">
            {{ $row['dl'] ?? ($row['directionLabel'] ?? 'Stable') }}
            @if(($row['dp'] ?? ($row['deltaPctLabel'] ?? '—')) !== '—') {{ $row['dp'] ?? $row['deltaPctLabel'] }} @endif
            @if(($row['dd'] ?? ($row['deltaLabel'] ?? '—')) !== '—') · {{ $row['dd'] ?? $row['deltaLabel'] }} @endif
          </strong>
        </div>
        <div class="sab-vl-meta__row"><span>{{ $trendLabelHeading }}</span><strong>{{ $trendLabel }}</strong></div>
      </div>
      @if($visibleMuts !== [])
      <div class="sab-vl-muts">
        @foreach($visibleMuts as $mutation)
          <span>{{ $mutation }}</span>
        @endforeach
        @if($extraMuts > 0)
          <span>+{{ $extraMuts }}</span>
        @endif
      </div>
      @endif
    </{{ $tag }}>
    @endforeach
  </div>

  <div id="brainrot-search-empty" class="sab-vl-empty{{ $trackedTotal === 0 ? '' : ' hidden' }}" aria-live="polite">
    <p class="font-semibold text-slate-100">{{ $t['search_empty'] }}</p>
  </div>

  <div class="sab-vl-load-wrap">
    <button type="button" id="brainrot-load-more" class="sab-vl-load-more"@if($initialRemaining <= 0) hidden @endif>{{ $initialRemaining > 0 ? "Load {$initialNextBatch} more · {$initialRemaining} left" : 'Load more' }}</button>
  </div>

  <p class="text-xs text-slate-500 mt-4">{{ $t['value_list_updated'] }}</p>
  @php
    $vlEnglishPrefix = rtrim((string) ($productUrlPrefix ?? (str_starts_with((string) ($urlPrefix ?? ''), '/seo/sab/preview') ? '/seo/sab/preview' : '')), '/');
  @endphp
  <nav class="mt-4 flex flex-wrap items-center gap-2 text-xs text-slate-400" aria-label="Related Wiki">
    <span class="font-semibold text-slate-300">Related Wiki:</span>
    <a href="{{ $vlEnglishPrefix }}/{{ \App\Services\Seo\SabWikiPageDefinitions::RARITY_PAGE_SLUGS['secret'] }}" class="rounded-full border border-white/10 bg-slate-900/70 px-3 py-1 font-semibold text-cyan-300 hover:border-cyan-400/50 hover:text-cyan-200">All Secret Brainrots</a>
    <a href="{{ $vlEnglishPrefix }}/{{ \App\Services\Seo\SabWikiPageDefinitions::RARITY_PAGE_SLUGS['rare'] }}" class="rounded-full border border-white/10 bg-slate-900/70 px-3 py-1 font-semibold text-cyan-300 hover:border-cyan-400/50 hover:text-cyan-200">All Rare Brainrots</a>
    <a href="{{ $vlEnglishPrefix }}/{{ \App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_REBIRTHS }}" class="rounded-full border border-white/10 bg-slate-900/70 px-3 py-1 font-semibold text-cyan-300 hover:border-cyan-400/50 hover:text-cyan-200">Rebirth List (1–19)</a>
  </nav>
</section>

@if($top10Rows !== [])
<section id="top-values" class="mb-14 scroll-mt-20">
  <h2 class="text-xl font-black text-slate-100 mb-2">{{ $t['value_list_top10_h2'] ?? 'Top 10 Highest SAB Values' }}</h2>
  <p class="text-sm text-slate-400 mb-4">{{ $t['value_list_top10_intro'] ?? 'Quick reference table of the highest-valued Brainrots in Steal a Brainrot (SAB / SABR), ranked by current Robux trade value.' }}</p>
  <div style="overflow-x:auto;border:1px solid rgba(255,255,255,0.12);border-radius:0.75rem;background:rgba(15,23,42,0.75);">
    <table style="width:100%;border-collapse:collapse;font-size:0.875rem;text-align:left;">
      <thead style="background:rgba(255,255,255,0.04);color:#cbd5e1;">
        <tr>
          <th style="padding:0.65rem 0.85rem;border-bottom:1px solid rgba(255,255,255,0.1);"># / Brainrot</th>
          <th style="padding:0.65rem 0.85rem;border-bottom:1px solid rgba(255,255,255,0.1);white-space:nowrap;">{{ $rarityLabelHeading }}</th>
          <th style="padding:0.65rem 0.85rem;border-bottom:1px solid rgba(255,255,255,0.1);white-space:nowrap;">{{ $incomeLabelHeading }}</th>
          <th style="padding:0.65rem 0.85rem;border-bottom:1px solid rgba(255,255,255,0.1);white-space:nowrap;">Robux Value</th>
          <th style="padding:0.65rem 0.85rem;border-bottom:1px solid rgba(255,255,255,0.1);white-space:nowrap;">{{ $demandLabelHeading }} / {{ $trendLabelHeading }}</th>
        </tr>
      </thead>
      <tbody>
        @foreach($top10Rows as $tRow)
        @php
          $tName = (string) ($tRow['n'] ?? $tRow['name'] ?? '');
          $tSlug = (string) ($tRow['s'] ?? '');
          $tCanLink = (bool) ($tRow['link'] ?? $tRow['canOpenProduct'] ?? false) && $tSlug !== '';
          $tHref = $tCanLink ? rtrim((string) ($productUrlPrefix ?? ''), '/') . '/products/' . $tSlug : '';
          $tVal = is_numeric($tRow['cvn'] ?? ($tRow['currentValue'] ?? null)) ? (float) ($tRow['cvn'] ?? $tRow['currentValue']) : null;
          $tIncome = trim((string) ($tRow['inc'] ?? ($tRow['baseIncomeLabel'] ?? '')));
          $tRarity = (string) ($tRow['r'] ?? $tRow['rarityLabel'] ?? '—');
          $tDemand = (string) ($tRow['dm'] ?? $tRow['demandLabel'] ?? '—');
          $tTrend = (string) ($tRow['tr'] ?? $tRow['trendLabel'] ?? '—');
        @endphp
        <tr style="border-bottom:1px solid rgba(255,255,255,0.06);">
          <td style="padding:0.6rem 0.85rem;color:#f1f5f9;">
            <span style="color:#64748b;margin-right:0.35rem;">{{ $loop->iteration }}.</span>
            @if($tHref !== '')
            <a href="{{ $tHref }}" class="text-cyan-300 hover:text-cyan-200 font-semibold">{{ $tName }}</a>
            @else
            <span class="font-semibold">{{ $tName }}</span>
            @endif
          </td>
          <td style="padding:0.6rem 0.85rem;color:#cbd5e1;white-space:nowrap;">{{ $tRarity !== '' ? $tRarity : '—' }}</td>
          <td style="padding:0.6rem 0.85rem;color:#34d399;font-weight:600;white-space:nowrap;">{{ $tIncome !== '' ? $tIncome : '—' }}</td>
          <td style="padding:0.6rem 0.85rem;color:#c084fc;font-weight:700;white-space:nowrap;">{{ $tVal !== null ? number_format($tVal) : '—' }}</td>
          <td style="padding:0.6rem 0.85rem;color:#94a3b8;white-space:nowrap;">{{ $tDemand }} · {{ $tTrend }}</td>
        </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</section>
@endif

@include('seo.sab.partials._email-subscribe-card', [
  'subscribeSource' => '/sab-value-list',
  'subscribeTitle' => 'Subscribe to SAB Values & Update Alerts',
  'subscribeLead' => 'Track weekly Robux value gainers, drops, new Secret Brainrots, and upcoming Admin Abuse windows by email.',
])

<section id="faq" class="mb-16 scroll-mt-20">
  <h2 class="text-xl font-black text-slate-100 mb-4">{{ $t['value_list_faq_h2'] ?? 'Steal a Brainrot Value List FAQ' }}</h2>
  <div class="grid gap-4 md:grid-cols-2">
    @foreach($valueListFaqItems ?? [] as $faqItem)
      <article class="rounded-lg border border-white/10 bg-slate-900/60 p-4">
        <h3 class="font-bold text-slate-100">{{ $faqItem['question'] }}</h3>
        <p class="text-slate-400 text-sm mt-2 leading-relaxed">{!! $faqItem['answer'] !!}</p>
      </article>
    @endforeach
  </div>
</section>
@endsection

@section('scripts')
<script>
  (() => {
    const PER_PAGE = {{ (int) $listPerPage }};
    const PRODUCT_PREFIX = {!! json_encode($productUrlPrefix ?? '', JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!};
    const PREV_LABEL = {!! json_encode($prevLabelHeading, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!};
    const CHANGE_LABEL = {!! json_encode($changeLabelHeading, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!};
    const TREND_LABEL = {!! json_encode($trendLabelHeading, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!};
    const INCOME_LABEL = {!! json_encode($incomeLabelHeading, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!};
    const EXIST_LABEL = {!! json_encode($existLabelHeading, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!};
    var DATA_URL = {!! json_encode($valueListDataUrl ?? '', JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!};
    let ALL_ROWS = {!! !empty($valueListDataUrl) ? '[]' : json_encode($ssrRows ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!};
    const INITIAL_VISIBLE = {{ (int) $ssrRenderedCount }};
    const INITIAL_TOTAL = {{ (int) $trackedTotal }};
    const input = document.getElementById('brainrot-search');
    const sortSelect = document.getElementById('brainrot-sort');
    const grid = document.getElementById('brainrot-list');
    const count = document.getElementById('brainrot-search-count');
    const trackedCount = document.getElementById('brainrot-tracked-count');
    const empty = document.getElementById('brainrot-search-empty');
    const loadMoreBtn = document.getElementById('brainrot-load-more');
    let total = ALL_ROWS.length > 0 ? ALL_ROWS.length : INITIAL_TOTAL;
    const normalize = v => String(v || '').toLowerCase().replace(/\s+/g, ' ').trim();
    const esc = s => String(s ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
    const imgAttrs = idx => idx === 0
      ? 'fetchpriority="high" decoding="async"'
      : (idx < 6 ? 'decoding="async"' : 'loading="lazy" decoding="async"');

    let visibleCount = INITIAL_VISIBLE > 0 ? INITIAL_VISIBLE : Math.min(PER_PAGE, total);
    let rarityFilter = 'ALL';
    let demandFilter = 'ALL';
    let trendFilter = 'ALL';
    let dataLoaded = !DATA_URL;
    let loadPromise = null;
    let searchTimer = null;

    const demandClass = label => {
      const key = normalize(label);
      if (['amazing', 'insane', 'high', 'booming'].includes(key)) return 'is-high';
      if (['normal', 'medium'].includes(key)) return 'is-mid';
      if (key === 'low') return 'is-low';
      if (key === 'terrible') return 'is-bad';
      return 'is-flat';
    };
    const trendClass = label => {
      const key = normalize(label);
      if (key === 'rising') return 'is-up';
      if (key === 'lowering') return 'is-down';
      return 'is-flat';
    };
    const changeClass = direction => {
      if (direction === 'up') return 'is-up';
      if (direction === 'down') return 'is-down';
      return 'is-flat';
    };
    const rarityClass = key => {
      const k = normalize(key);
      if (k === 'og') return 'is-og';
      if (k === 'secret') return 'is-secret';
      if (k === 'brainrot god' || k === 'brainrot_god') return 'is-god';
      if (k === 'legendary') return 'is-legendary';
      if (k === 'mythic') return 'is-mythic';
      return 'is-flat';
    };
    const formatCompact = value => {
      if (value === null || value === undefined || Number.isNaN(Number(value))) return '—';
      const n = Number(value);
      const abs = Math.abs(n);
      if (abs >= 1_000_000) return `${Number((n / 1_000_000).toFixed(1)).toString()}M`;
      if (abs >= 1_000) return `${Number((n / 1_000).toFixed(1)).toString()}k`;
      return String(Math.round(n));
    };
    const trendIcon = label => {
      const key = normalize(label);
      if (key === 'rising') {
        return '<svg class="sab-vl-trend-icon is-up" viewBox="0 0 24 24" aria-hidden="true"><use href="#sab-trend-up"/></svg>';
      }
      if (key === 'lowering') {
        return '<svg class="sab-vl-trend-icon is-down" viewBox="0 0 24 24" aria-hidden="true"><use href="#sab-trend-down"/></svg>';
      }
      return '<svg class="sab-vl-trend-icon is-flat" viewBox="0 0 24 24" aria-hidden="true"><use href="#sab-trend-flat"/></svg>';
    };

    const cardHtml = (row, idx) => {
      const canOpen = !!row.link && !!row.s;
      const href = canOpen ? `${PRODUCT_PREFIX}/products/${row.s}` : '';
      const tagOpen = canOpen ? `<a class="sab-vl-card" href="${esc(href)}">` : '<div class="sab-vl-card">';
      const tagClose = canOpen ? '</a>' : '</div>';
      const thumb = row.img
        ? `<img src="${esc(row.img)}" alt="${esc(row.n)}" width="56" height="56" ${imgAttrs(idx)} />`
        : '';
      const rarity = row.r
        ? `<span class="sab-vl-badge ${rarityClass(row.rk || '')}">${esc(row.r)}</span>`
        : '';
      const demand = row.dm && row.dm !== '—'
        ? `<span class="sab-vl-badge ${demandClass(row.dm)}">${esc(row.dm)}</span>`
        : '';
      const cClass = changeClass(row.d || 'stable');
      const pct = (row.dp && row.dp !== '—') ? ` ${esc(row.dp)}` : '';
      const delta = (row.dd && row.dd !== '—') ? ` · ${esc(row.dd)}` : '';
      const muts = Array.isArray(row.mut) ? row.mut : [];
      const shown = muts.slice(0, 4);
      const extra = Math.max(0, muts.length - shown.length);
      const mutHtml = shown.length
        ? `<div class="sab-vl-muts">${shown.map(m => `<span>${esc(m)}</span>`).join('')}${extra > 0 ? `<span>+${extra}</span>` : ''}</div>`
        : '';
      const incHtml = row.inc
        ? `<div class="sab-vl-meta__row"><span>${esc(INCOME_LABEL)}</span><strong>${esc(row.inc)}</strong></div>`
        : '';
      const ecHtml = row.ec
        ? `<div class="sab-vl-meta__row"><span>${esc(EXIST_LABEL)}</span><strong>${esc(row.ec)}</strong></div>`
        : '';
      return `${tagOpen}
        <div class="sab-vl-card__head">
          <div class="sab-vl-card__thumb">${thumb}</div>
          <div class="min-w-0 flex-1">
            <h3 class="sab-vl-card__title">${esc(row.n)}</h3>
            <div class="sab-vl-card__badges">${rarity}${demand}${trendIcon(row.tr || '')}</div>
          </div>
        </div>
        <div class="sab-vl-value-box">
          <div class="sab-vl-value-box__row">
            <span class="sab-vl-value-box__label">Robux</span>
            <span class="sab-vl-value-box__amount"><span>${esc(formatCompact(row.cvn))}</span></span>
          </div>
        </div>
        <div class="sab-vl-meta">
          ${incHtml}
          ${ecHtml}
          <div class="sab-vl-meta__row"><span>${esc(PREV_LABEL)}</span><strong>${esc(row.pv || '—')}</strong></div>
          <div class="sab-vl-meta__row"><span>${esc(CHANGE_LABEL)}</span><strong class="sab-vl-delta ${cClass}">${esc(row.dl || 'Stable')}${pct}${delta}</strong></div>
          <div class="sab-vl-meta__row"><span>${esc(TREND_LABEL)}</span><strong>${esc(row.tr || '—')}</strong></div>
        </div>
        ${mutHtml}
      ${tagClose}`;
    };

    const sortRows = rows => {
      const mode = sortSelect?.value || 'value_desc';
      return rows.slice().sort((a, b) => {
        if (mode === 'name_asc') return String(a.n || '').localeCompare(String(b.n || ''));
        if (mode === 'income_desc') {
          const ai = Number(a.incn);
          const bi = Number(b.incn);
          const aHasI = Number.isFinite(ai) && ai > 0;
          const bHasI = Number.isFinite(bi) && bi > 0;
          if (aHasI !== bHasI) return aHasI ? -1 : 1;
          if (aHasI && bHasI && bi !== ai) return bi - ai;
          return String(a.n || '').localeCompare(String(b.n || ''));
        }
        if (mode === 'exist_asc') {
          const ae = Number(a.ecn);
          const be = Number(b.ecn);
          const aHasE = Number.isFinite(ae) && ae > 0;
          const bHasE = Number.isFinite(be) && be > 0;
          if (aHasE !== bHasE) return aHasE ? -1 : 1;
          if (aHasE && bHasE && ae !== be) return ae - be;
          return String(a.n || '').localeCompare(String(b.n || ''));
        }
        const av = a.cvn;
        const bv = b.cvn;
        const aHas = av !== null && av !== undefined;
        const bHas = bv !== null && bv !== undefined;
        if (aHas !== bHas) return aHas ? -1 : 1;
        if (aHas && bHas) {
          const cmp = mode === 'value_asc' ? (av - bv) : (bv - av);
          if (cmp !== 0) return cmp;
        }
        return String(a.n || '').localeCompare(String(b.n || ''));
      });
    };

    const filteredRows = () => {
      const q = normalize(input?.value || '');
      return sortRows(ALL_ROWS.filter(row => {
        if (q && !normalize(row.q || '').includes(q)) return false;
        if (rarityFilter !== 'ALL' && normalize(row.rk || row.r).replace(/_/g, ' ') !== normalize(rarityFilter)) return false;
        if (demandFilter !== 'ALL' && normalize(row.dm) !== normalize(demandFilter)) return false;
        if (trendFilter !== 'ALL' && normalize(row.tr) !== normalize(trendFilter)) return false;
        return true;
      }));
    };

    const setChipActive = (group, value) => {
      document.querySelectorAll(`[data-filter-group="${group}"] .sab-vl-chip`).forEach(btn => {
        const active = normalize(btn.textContent) === normalize(value);
        btn.classList.toggle('is-active', active);
        btn.setAttribute('aria-pressed', active ? 'true' : 'false');
      });
    };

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

    const update = ({ resetVisible = false, appendFrom = null } = {}) => {
      const filtered = filteredRows();
      if (resetVisible) visibleCount = Math.min(PER_PAGE, filtered.length);
      visibleCount = Math.min(Math.max(visibleCount, 0), filtered.length);
      const slice = filtered.slice(0, visibleCount);
      if (grid) {
        if (appendFrom !== null && grid.children.length === appendFrom && visibleCount > appendFrom) {
          const batchHtml = filtered.slice(appendFrom, visibleCount).map((row, i) => cardHtml(row, appendFrom + i)).join('');
          grid.insertAdjacentHTML('beforeend', batchHtml);
        } else {
          grid.innerHTML = slice.map((row, idx) => cardHtml(row, idx)).join('');
        }
      }
      if (count) {
        count.innerHTML = `<strong class="sab-vl-meta-num">${filtered.length.toLocaleString()}</strong> matches`;
      }
      empty?.classList.toggle('hidden', filtered.length !== 0);
      const remaining = Math.max(0, filtered.length - visibleCount);
      if (loadMoreBtn) {
        if (remaining > 0) {
          const nextBatch = Math.min(PER_PAGE, remaining);
          loadMoreBtn.hidden = false;
          loadMoreBtn.textContent = `Load ${nextBatch} more · ${remaining} left`;
        } else {
          loadMoreBtn.hidden = true;
        }
      }
    };

    const ensureDataLoaded = () => {
      if (dataLoaded) return Promise.resolve(true);
      if (loadPromise) return loadPromise;
      loadPromise = fetch(DATA_URL, { credentials: 'same-origin' })
        .then(response => {
          if (!response.ok) throw new Error(`Value list request failed: ${response.status}`);
          return response.json();
        })
        .then(payload => {
          if (!payload || !Array.isArray(payload.rows)) throw new Error('Value list payload is invalid.');
          ALL_ROWS = payload.rows;
          total = ALL_ROWS.length;
          if (trackedCount) {
            trackedCount.innerHTML = `<strong class="sab-vl-meta-num">${total.toLocaleString()}</strong> brainrots tracked`;
          }
          dataLoaded = true;
          return true;
        })
        .catch(error => {
          loadPromise = null;
          console.error('SAB value list data failed', error);
          return false;
        });
      return loadPromise;
    };

    document.querySelectorAll('[data-rarity-filter]').forEach(btn => {
      btn.addEventListener('click', () => {
        const nextRarity = btn.getAttribute('data-rarity-filter') || 'ALL';
        rarityFilter = nextRarity;
        setChipActive('rarity', rarityFilter);
        yieldToPaint(() => {
          ensureDataLoaded().then(ok => {
            if (!ok) return;
            update({ resetVisible: true });
          });
        });
      });
    });
    document.querySelectorAll('[data-demand-filter]').forEach(btn => {
      btn.addEventListener('click', () => {
        const nextDemand = btn.getAttribute('data-demand-filter') || 'ALL';
        demandFilter = nextDemand;
        setChipActive('demand', demandFilter);
        yieldToPaint(() => {
          ensureDataLoaded().then(ok => {
            if (!ok) return;
            update({ resetVisible: true });
          });
        });
      });
    });
    document.querySelectorAll('[data-trend-filter]').forEach(btn => {
      btn.addEventListener('click', () => {
        const nextTrend = btn.getAttribute('data-trend-filter') || 'ALL';
        trendFilter = nextTrend;
        setChipActive('trend', trendFilter);
        yieldToPaint(() => {
          ensureDataLoaded().then(ok => {
            if (!ok) return;
            update({ resetVisible: true });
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
            update({ resetVisible: true });
          });
        });
      }, 150);
    });
    sortSelect?.addEventListener('change', () => {
      yieldToPaint(() => {
        ensureDataLoaded().then(ok => {
          if (!ok) return;
          update({ resetVisible: true });
        });
      });
    });
    loadMoreBtn?.addEventListener('click', () => {
      ensureDataLoaded().then(ok => {
        if (!ok) return;
        const prevCount = visibleCount;
        visibleCount += PER_PAGE;
        update({ appendFrom: prevCount });
      });
    });
  })();
</script>
@endsection

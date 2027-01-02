@extends('seo.sab.layout')

@section('content')
@include('seo.sab.partials._wiki-styles')

<article class="sab-wiki">
  @include('seo.sab.partials._wiki-crumbs')
  <header class="sab-wiki-hero">
    <h1 class="sab-wiki-title">{{ $wikiH1 }}</h1>
    <p class="sab-wiki-lead">{{ $wikiLead }}</p>
    <p class="sab-wiki-meta" aria-label="Topic summary">{{ $wikiMeta ?? (number_format($wikiPageTotal).' confirmed items · Updated '.($wikiUpdatedDate ?? $wikiUpdatedLabel ?: 'Unknown')) }}</p>
  </header>

  @if(($wikiPageSlug ?? '') !== \App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_ADMIN_ABUSE)
  <div class="sab-wiki-tools">
    <a class="sab-wiki-tool" href="{{ $wikiHref }}">Wiki hub</a>
    <a class="sab-wiki-tool" href="{{ $allBrainrotsHref }}">All Brainrots</a>
    @foreach(($wikiTopicLinks ?? []) as $link)
    <a class="sab-wiki-tool" href="{{ $link['href'] }}">{{ $link['label'] }}</a>
    @endforeach
  </div>
  @endif

  @php
    $hasRebirthsGuide = !empty($rebirthsGuide) && !empty($rebirths);
    $hasAdminAbuseGuide = !empty($adminAbuseGuide) || (($wikiPageSlug ?? '') === \App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_ADMIN_ABUSE);
    $hasMutationsGuide = !empty($mutationsGuide);
    $hasTraitsGuide = !empty($traitsGuide);
    $hasFusionsGuide = !empty($fusionsGuide);
    $hasLuckyBlocksGuide = !empty($luckyBlocksGuide);
    $hasRitualsGuide = !empty($ritualsGuide);
    $hasTierListGuide = !empty($tierListGuide);
    $wikiBelowFold = $hasRebirthsGuide || $hasAdminAbuseGuide || $hasMutationsGuide || $hasTraitsGuide || $hasFusionsGuide || $hasLuckyBlocksGuide || $hasRitualsGuide || $hasTierListGuide;
    $hideEmptyCatalog = ($hasMutationsGuide || $hasTraitsGuide || $hasFusionsGuide || $hasLuckyBlocksGuide || $hasRitualsGuide || $hasTierListGuide || !empty($rebirthsGuide)) && (int) ($wikiPageTotal ?? 0) === 0;
  @endphp

  @if($hasRebirthsGuide)
  @include('seo.sab.partials._wiki-rebirth-guide')
  @endif

  @if(($wikiPageSlug ?? '') === \App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_ADMIN_ABUSE)
  @include('seo.sab.partials._wiki-admin-abuse-guide')
  @endif

  @if($hasMutationsGuide)
  @include('seo.sab.partials._wiki-mutations-guide')
  @endif

  @if($hasTraitsGuide)
  @include('seo.sab.partials._wiki-traits-guide')
  @endif

  @if($hasFusionsGuide)
  @include('seo.sab.partials._wiki-fusions-guide')
  @endif

  @if($hasLuckyBlocksGuide)
  @include('seo.sab.partials._wiki-lucky-blocks-guide')
  @endif

  @if($hasRitualsGuide)
  @include('seo.sab.partials._wiki-rituals-guide')
  @endif

  @if($hasTierListGuide)
  @include('seo.sab.partials._wiki-tier-list-guide')
  @endif

  @if(!$hideEmptyCatalog)
  <section class="sab-wiki-catalog" id="topic-list" aria-labelledby="topic-list-title">
    <div class="sab-wiki-section-head">
      <div>
        <h2 id="topic-list-title">{{ $wikiCatalogTitle }}</h2>
        <p class="sab-wiki-section-desc">{{ $wikiCatalogDesc }}</p>
      </div>
    </div>

    @if($wikiPageTotal > 0)
    @php
      $wikiCatalogData = array_key_exists('wikiCatalogData', get_defined_vars())
        ? $wikiCatalogData
        : \App\Services\Seo\SabWikiCatalogService::read();
      $wikiCatalogAvailable = $wikiCatalogData !== null;
      $wikiInitialLimit = count($wikiGroups ?? []) > 1 ? 6 : 50;
      $wikiInitialShown = 0;
      foreach (($wikiGroups ?? []) as $wikiGroupMeta) {
        $wikiGroupRowCount = isset($wikiGroupMeta['rows'])
          ? (is_array($wikiGroupMeta['rows']) ? count($wikiGroupMeta['rows']) : $wikiGroupMeta['rows']->count())
          : (int) ($wikiGroupMeta['count'] ?? 0);
        $wikiInitialShown += $wikiCatalogAvailable ? min($wikiGroupRowCount, $wikiInitialLimit) : $wikiGroupRowCount;
      }
      $wikiResultLabel = ($wikiCatalogAvailable && $wikiInitialShown < (int) $wikiPageTotal)
        ? 'Showing '.number_format($wikiInitialShown).' of '.number_format((int) $wikiPageTotal).' Brainrots'
        : number_format((int) $wikiPageTotal).' '.(((int) $wikiPageTotal) === 1 ? 'Brainrot' : 'Brainrots').' shown';
    @endphp
    <div class="sab-wiki-controls" data-wiki-controls>
      <label>
        <span class="sr-only">Search Brainrots</span>
        <input class="sab-wiki-search" type="search" placeholder="Search Brainrot name or data…" autocomplete="off" data-wiki-search>
      </label>
      <label>
        <span class="sr-only">Sort Brainrots</span>
        <select class="sab-wiki-sort" data-wiki-sort>
          <option value="value-desc" selected>Value ↓</option>
          <option value="value-asc">Value ↑</option>
          <option value="name-asc">A–Z</option>
          <option value="income-desc">Income: highest first</option>
          <option value="exist-asc">Exist Count: lowest first</option>
        </select>
      </label>
      @if(($wikiPageSlug ?? '') === \App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_ADMIN_ABUSE)
      <div class="sab-wiki-rarity-tabs" role="group" aria-label="Filter drops by supply tier">
        <button type="button" class="sab-wiki-rarity is-active" data-admin-supply="all">All Confirmed</button>
        <button type="button" class="sab-wiki-rarity" data-admin-supply="low">Low Supply (&lt;25K Exist)</button>
        <button type="button" class="sab-wiki-rarity" data-admin-supply="high">High Supply (100K+ Exist)</button>
        <button type="button" class="sab-wiki-rarity" data-admin-supply="lucky-block">Lucky Blocks</button>
      </div>
      @endif
      <div class="sab-wiki-result" aria-live="polite" data-wiki-result>{{ $wikiResultLabel }}</div>
    </div>
    @include('seo.sab.partials._wiki-table', ['wikiCatalogData' => $wikiCatalogData, 'wikiBelowFold' => $wikiBelowFold])
    @else
    <p class="sab-wiki-empty">No confirmed items are stored for this topic yet. Unconfirmed community lists are not written as facts.</p>
    @endif
  </section>
  @endif

  <section class="sab-wiki-panel" id="faq">
    <h2>{{ $wikiH1 }} FAQ</h2>
    <div class="sab-wiki-faq">
      @foreach($wikiFaqItems as $faq)
      <details>
        <summary>{{ $faq['question'] }}</summary>
        <p>{!! $faq['answer_html'] ?? e($faq['answer']) !!}</p>
      </details>
      @endforeach
    </div>
  </section>
</article>
@endsection

@section('scripts')
@include('seo.sab.partials._wiki-scripts')
@endsection

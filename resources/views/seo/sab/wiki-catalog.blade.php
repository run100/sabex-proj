@extends('seo.sab.layout')

@section('content')
@include('seo.sab.partials._wiki-styles')

<article class="sab-wiki">
  @include('seo.sab.partials._wiki-crumbs')
  <header class="sab-wiki-hero">
    <h1 class="sab-wiki-title">{{ $wikiH1 }}</h1>
    <p class="sab-wiki-lead">{{ $wikiLead }}</p>
    <p class="sab-wiki-meta" aria-label="Catalog summary">{{ number_format($wikiPageTotal) }} items · Updated {{ $wikiUpdatedDate ?? $wikiUpdatedLabel ?: 'Unknown' }}</p>
  </header>

  <div class="sab-wiki-tools">
    <a class="sab-wiki-tool{{ ($wikiPageSlug ?? '') === \App\Services\Seo\SabRenderService::PAGE_WIKI ? ' is-active' : '' }}" href="{{ $wikiHref }}">Wiki hub</a>
    <a class="sab-wiki-tool{{ ($wikiPageSlug ?? '') === \App\Services\Seo\SabWikiPageDefinitions::PAGE_ALL_BRAINROTS ? ' is-active' : '' }}" href="{{ $allBrainrotsHref }}">All Brainrots</a>
    @foreach(($wikiRarityLinks ?? []) as $link)
    @php
      $rarityClass = \App\Services\Seo\SabWikiPageDefinitions::rarityCssClass($link['key'] ?? null);
      $rarityActive = \App\Services\Seo\SabWikiPageDefinitions::rarityKeyForPage($wikiPageSlug ?? '') === ($link['key'] ?? null);
    @endphp
    <a class="sab-wiki-tool {{ $rarityClass }}{{ $rarityActive ? ' is-active' : '' }}" href="{{ $link['href'] }}">{{ $link['label'] }}</a>
    @endforeach
  </div>

  <section class="sab-wiki-catalog" id="catalog" aria-labelledby="catalog-title">
    <div class="sab-wiki-section-head">
      <div>
        <h2 id="catalog-title">{{ $wikiCatalogTitle }}</h2>
        <p class="sab-wiki-section-desc">{{ $wikiCatalogDesc }}</p>
      </div>
    </div>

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
      <div class="sab-wiki-result" aria-live="polite" data-wiki-result>{{ $wikiResultLabel }}</div>
    </div>

    @include('seo.sab.partials._wiki-table', ['wikiCatalogData' => $wikiCatalogData])
  </section>

  <section class="sab-wiki-panel" id="faq">
    <h2>{{ $wikiH1 }} FAQ</h2>
    <div class="sab-wiki-faq">
      @foreach($wikiFaqItems as $faq)
      <details>
        <summary>{{ $faq['question'] }}</summary>
        <p>{{ $faq['answer'] }}</p>
      </details>
      @endforeach
    </div>
  </section>
</article>
@endsection

@section('scripts')
@include('seo.sab.partials._wiki-scripts')
@endsection

@php
  $wikiCatalogData = array_key_exists('wikiCatalogData', get_defined_vars())
    ? $wikiCatalogData
    : \App\Services\Seo\SabWikiCatalogService::read();
  $wikiCatalogAvailable = $wikiCatalogData !== null;
  $wikiCatalogUrl = $wikiCatalogAvailable ? ($wikiCatalogData['url'] ?? \App\Services\Seo\SabWikiCatalogService::publicUrl()) : '';
  $wikiInitialLimit = count($wikiGroups) > 1 ? 6 : 50;
  $wikiProductPrefix = rtrim((string) ($productUrlPrefix ?? ''), '/');
  $wikiTopicAttr = (string) ($wikiTopicKey ?? \App\Services\Seo\SabWikiPageDefinitions::topicKeyForPage((string) ($wikiPageSlug ?? '')) ?? '');
  $isBelowFoldTable = !empty($wikiBelowFold);
@endphp
@once
<svg hidden aria-hidden="true" style="position:absolute;width:0;height:0;overflow:hidden">
  <symbol id="sab-trend-up" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 7h6v6"/><path d="m22 7-8.5 8.5-5-5L2 17"/></symbol>
  <symbol id="sab-trend-down" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 17h6v-6"/><path d="m22 17-8.5-8.5-5 5L2 7"/></symbol>
  <symbol id="sab-trend-flat" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14"/></symbol>
</svg>
@endonce
@foreach($wikiGroups as $group)
@php
  $groupIsFirst = $loop->first;
  $groupRows = array_values(is_array($group['rows']) ? $group['rows'] : $group['rows']->all());
  $groupTotal = count($groupRows);
  $groupTruncated = $wikiCatalogAvailable && $groupTotal > $wikiInitialLimit;
  $ssrGroupRows = $groupTruncated ? array_slice($groupRows, 0, $wikiInitialLimit) : $groupRows;
@endphp
<section class="sab-wiki-section" id="rarity-{{ $group['slug'] }}" data-wiki-section data-rarity="{{ $group['key'] }}" data-wiki-topic="{{ $wikiTopicAttr }}"@if($groupTruncated) data-wiki-catalog-url="{{ $wikiCatalogUrl }}" data-wiki-total="{{ $groupTotal }}" data-wiki-product-prefix="{{ $wikiProductPrefix }}"@endif>
  <div class="sab-wiki-section-head">
    <div>
      <h2>{{ $group['label'] }}@if(($wikiTableHeadingSuffix ?? '') !== '') {{ $wikiTableHeadingSuffix }}@endif</h2>
      @if(!empty($group['description']))
      <p class="sab-wiki-section-desc">{{ $group['description'] }}</p>
      @endif
    </div>
    <span class="sab-wiki-section-count"><span data-section-count>{{ $groupTruncated ? number_format(count($ssrGroupRows)).' / '.number_format($group['count']) : number_format($group['count']) }}</span> items</span>
  </div>
  <div class="sab-wiki-table-wrap">
    <table class="sab-wiki-table">
      <thead>
        <tr>
          <th scope="col">Brainrot</th>
          <th scope="col">Rarity</th>
          <th scope="col">Demand</th>
          <th scope="col">Income</th>
          <th scope="col">Exist Count</th>
          <th scope="col">Trade Value</th>
          <th scope="col">Obtain</th>
          <th scope="col">Details</th>
        </tr>
      </thead>
      <tbody data-wiki-tbody>
        @foreach($ssrGroupRows as $row)
        @php
          $isAboveFold = !$isBelowFoldTable && $groupIsFirst && $loop->index < 6;
          $isLcpCandidate = !$isBelowFoldTable && $groupIsFirst && $loop->first;
          $rarityTierClass = \App\Services\Seo\SabWikiPageDefinitions::rarityCssClass($row['rarityKey'] ?? null);
          $trendSym = match (strtolower((string) ($row['trendLabel'] ?? ''))) {
            'rising' => 'sab-trend-up',
            'lowering' => 'sab-trend-down',
            default => 'sab-trend-flat',
          };
        @endphp
        <tr data-wiki-row
            data-slug="{{ $row['slug'] ?? '' }}"
            data-search="{{ $row['search'] }}"
            data-name="{{ mb_strtolower($row['name']) }}"
            data-sort-income="{{ $row['income'] ?? '' }}"
            data-sort-exist="{{ $row['existCount'] ?? '' }}"
            data-sort-value="{{ $row['tradeValue'] ?? '' }}">
          <td data-label="Brainrot">
            <a class="sab-wiki-name" href="{{ $row['productUrl'] }}">
              @if($row['imageSrc'])
                <img class="sab-wiki-thumb" src="{{ $row['imageSrc'] }}" alt="{{ $row['name'] }}" width="64" height="64"@if($isLcpCandidate) fetchpriority="high"@elseif(!$isAboveFold) loading="lazy"@endif decoding="async">
              @else
                <span class="sab-wiki-thumb-placeholder" aria-hidden="true">{{ mb_strtoupper(mb_substr($row['name'], 0, 2)) }}</span>
              @endif
              <span class="sab-wiki-name-text">
                <span>{{ $row['name'] }}</span>
                <span class="sab-wiki-name-meta">
                  <span class="sab-wiki-tier {{ $rarityTierClass }}">{{ $row['rarityLabel'] }}</span>
                </span>
              </span>
            </a>
          </td>
          <td data-label="Rarity"><span class="sab-wiki-tier {{ $rarityTierClass }}">{{ $row['rarityLabel'] }}</span></td>
          <td data-label="Demand" class="sab-wiki-value {{ empty($row['demandLabel']) ? 'sab-wiki-unknown' : '' }}">
            @if(empty($row['demandLabel']) && empty($row['trendLabel']))
              -
            @else
              <span class="sab-wiki-demand-cell">
                @if(!empty($row['demandLabel']))
                <span class="sab-wiki-demand {{ \App\Services\Seo\SabWikiPageDefinitions::demandCssClass($row['demandLabel']) }}">{{ $row['demandLabel'] }}</span>
                @else
                -
                @endif
                @if(!empty($row['trendLabel']))
                <svg class="sab-wiki-trend-icon {{ \App\Services\Seo\SabWikiPageDefinitions::trendCssClass($row['trendLabel']) }}" viewBox="0 0 24 24" aria-hidden="true"><use href="#{{ $trendSym }}"/></svg>
                @endif
              </span>
            @endif
          </td>
          <td data-label="Income" class="sab-wiki-value {{ $row['income'] === null ? 'sab-wiki-unknown' : '' }}">{{ $row['incomeLabel'] }}</td>
          <td data-label="Exist Count" class="sab-wiki-value {{ $row['existCountKind'] === 'none' ? 'sab-wiki-unknown' : '' }}">
            {{ $row['existCountLabel'] }}
            @if($row['existCountBadge'])<span class="sab-wiki-estimate">{{ $row['existCountBadge'] }}</span>@endif
          </td>
          <td data-label="Trade Value" class="sab-wiki-value {{ $row['tradeValue'] === null ? 'sab-wiki-unknown' : '' }}">
            @if(!empty($row['deltaPctLabel']))
            <span class="sab-wiki-value-stack"><span>{{ $row['tradeValueLabel'] }}</span><span class="sab-wiki-change is-{{ $row['changeDirection'] ?? 'stable' }}">{{ $row['deltaPctLabel'] }}</span></span>
            @else
            {{ $row['tradeValueLabel'] }}
            @endif
          </td>
          <td data-label="Obtain" class="sab-wiki-value {{ $row['obtainMethod'] ? '' : 'sab-wiki-empty' }}">{{ $row['obtainMethod'] ?: '' }}</td>
          <td data-label="Details"><a class="sab-wiki-details" href="{{ $row['productUrl'] }}">View details →</a></td>
        </tr>
        @endforeach
      </tbody>
    </table>
  </div>
  @if($groupTruncated)
  <div class="sab-wiki-more-wrap">
    <button type="button" class="sab-wiki-more-btn" data-wiki-load-more data-rarity="{{ $group['key'] }}">Show all {{ number_format($groupTotal) }} items</button>
  </div>
  @endif
</section>
@endforeach

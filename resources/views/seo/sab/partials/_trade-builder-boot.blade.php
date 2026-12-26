@php
  $inlineManifest = null;
  if (empty($calculatorData)) {
      $candidateManifest = \App\Services\Seo\SabCalculatorCatalogService::readManifest();
      if (is_array($candidateManifest) && is_string($candidateManifest['bootstrap'] ?? null) && $candidateManifest['bootstrap'] !== '') {
          $inlineManifest = $candidateManifest;
      }
  }
  $builderConfig = [
      'data' => $calculatorData ?? null,
      'catalogManifestUrl' => $calculatorCatalogManifestUrl ?? \App\Services\Seo\SabCalculatorCatalogService::publicManifestUrl(),
      'catalogManifest' => $inlineManifest,
      'ui' => $calculatorUi ?? $calcUi ?? [],
      'rarityAll' => $t['rarity_filter_all'] ?? 'All',
      'publishUrl' => $tradePublishUrl ?? '/api/v1/trading/trades',
      'csrf' => !empty($tradeBuilderNeedsCsrf) ? csrf_token() : '',
      'maxItemsPerSide' => (int) ($maxItemsPerSide ?? config('sab-trades.max_items_per_side', 9)),
      'draftKey' => 'sab-trade-draft',
  ];
@endphp
@if(!empty($inlineManifest['bootstrap']))
@push('head')
<link rel="preload" href="{{ $inlineManifest['bootstrap'] }}" as="fetch" crossorigin />
@endpush
@endif
<script type="application/json" id="sab-trade-builder-config">{!! json_encode($builderConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
<script src="/static/js/sab-trade-builder.js?v={{ filemtime(public_path('static/js/sab-trade-builder.js')) }}" defer></script>

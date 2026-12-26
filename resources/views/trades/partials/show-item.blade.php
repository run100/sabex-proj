@php
  $itemName = (string) $item->brainrot_name_snapshot;
  $mutation = trim((string) $item->mutation_name_snapshot);
  $mutationLabel = $mutation !== '' ? $mutation : '—';
  $showMutationBadge = $mutation !== '';
  $traitNames = $item->traits
      ->pluck('trait_name_snapshot')
      ->map(fn ($name) => trim((string) $name))
      ->filter()
      ->values();
  $mutationColor = '#67e8f9';
  foreach ($mutationColors as $keyword => $color) {
      if (stripos($mutation, $keyword) !== false) {
          $mutationColor = $color;
          break;
      }
  }
  $mutationIsGradient = str_starts_with($mutationColor, 'linear-gradient');
  $rawImgUrl = (string) ($item->image_url_snapshot ?? '');
  $imgUrl = $rawImgUrl !== '' && class_exists(\App\Services\Seo\SabOptimizedImageService::class)
      ? (\App\Services\Seo\SabOptimizedImageService::resolve($rawImgUrl, 'card256') ?? $rawImgUrl)
      : $rawImgUrl;
  $isPriority = ! empty($priority);
  $isLazy = ! $isPriority && ! empty($lazy);
@endphp
<button type="button" class="trades-show__item" data-item-tip>
  <span class="trades-show__art">
    @if($showMutationBadge)
      <span class="trades-show__mut">{{ mb_substr($mutation, 0, 1) }}</span>
    @endif
    @if($imgUrl !== '')
      <img src="{{ $imgUrl }}" alt="{{ $itemName }}" width="128" height="128"@if($isPriority) fetchpriority="high"@elseif($isLazy) loading="lazy"@endif decoding="async">
    @else
      <span class="trades-show__item-name">{{ $itemName }}</span>
    @endif
  </span>
  <span class="trades-show__item-bar">
    <strong>{{ \App\Support\TradePresenter::compactValue($item->final_value_snapshot) }}</strong>
    <em>{{ $traitNames->isNotEmpty() ? $traitNames->implode(', ') : '—' }}</em>
  </span>
  <span class="trades-item-tip" hidden>
    <strong>{{ $itemName }}</strong>
    <span>Mutation:
      <em @class(['is-gradient' => $mutationIsGradient]) @if($mutationIsGradient) style="background-image: {{ $mutationColor }}" @else style="color: {{ $mutationColor }}" @endif>{{ $mutationLabel }}</em>
    </span>
    @if($traitNames->isNotEmpty())
      <span>Traits:</span>
      <span class="trades-item-tip__chips">
        @foreach($traitNames as $traitName)
          <em>{{ $traitName }}</em>
        @endforeach
      </span>
    @else
      <span>Traits: <em>—</em></span>
    @endif
  </span>
</button>

@php
  $resolvedCardIndex = isset($cardIndex) && is_numeric($cardIndex)
    ? (int) $cardIndex
    : (isset($loop) && is_object($loop) && isset($loop->index) ? (int) $loop->index : null);
  $eagerCardImages = $resolvedCardIndex !== null && $resolvedCardIndex < 2;
  $listing = $listing ?? null;
  $status = (string) ($listing?->status ?? '');
  $statusTone = match ($status) {
    'pending' => 'pending',
    'pending_confirmation' => 'confirm',
    'completed' => 'completed',
    'failed', 'disputed' => 'danger',
    'cancelled', 'expired', 'hidden' => 'expired',
    default => 'open',
  };
  $statusLabel = match ($status) {
    'pending' => 'Pending',
    'pending_confirmation' => 'Awaiting confirmation',
    'completed' => 'Completed',
    'failed' => 'Failed',
    'disputed' => 'Disputed',
    'cancelled' => 'Cancelled',
    'expired' => 'Expired',
    'hidden' => 'Hidden',
    default => 'Waiting for trade',
  };
  $statusSymbol = match ($statusTone) {
    'pending', 'confirm' => 'trades-icon-status-pending',
    'completed' => 'trades-icon-status-completed',
    'danger', 'expired' => 'trades-icon-status-danger',
    default => 'trades-icon-offer',
  };
  $wfl = \App\Support\TradePresenter::wflLabel($listing?->result_snapshot);
  $offering = $listing?->items?->where('side', 'offering')->sortBy('slot_no')->values() ?? collect();
  $looking = $listing?->items?->where('side', 'looking_for')->sortBy('slot_no')->values() ?? collect();
  $sides = [
    [
      'label' => "They're offering",
      'icon' => 'offer',
      'items' => $offering,
      'value' => $listing?->offering_value_snapshot,
    ],
    [
      'label' => "They're looking for",
      'icon' => 'want',
      'items' => $looking,
      'value' => $listing?->looking_value_snapshot,
    ],
  ];
@endphp
<article class="trades-card-board">
  <div class="trades-card-board__head">
    <div class="trades-card-board__who">
      @include('trades.partials.avatar', ['url' => $listing?->owner?->avatar_url, 'size' => 28, 'cardIndex' => $resolvedCardIndex])
      @if(\App\Support\TradeProfileAccess::canAccessProfile($listing?->owner))
        <a href="{{ $listing->owner->profilePath() }}" class="trades-card-board__name">{{ $listing->owner->display_name ?: $listing->owner->username }}</a>
      @else
        <span class="trades-card-board__name">{{ $listing?->owner?->display_name ?: $listing?->owner?->username ?: 'Trader' }}</span>
      @endif
      <span class="trades-card-board__status trades-card-board__status--{{ $statusTone }}">
        <svg viewBox="0 0 24 24" aria-hidden="true"><use href="#{{ $statusSymbol }}"/></svg>
        {{ $statusLabel }}
      </span>
      @if($wfl !== '')
        <span class="trades-card-board__wfl trades-card-board__wfl--{{ strtolower($wfl) }}">{{ $wfl }}</span>
      @endif
      @if(($listing?->is_top ?? 'N') === 'Y')
        <span class="trades-card-board__flag trades-card-board__flag--top">Top</span>
      @endif
      @if(($listing?->is_hot ?? 'N') === 'Y')
        <span class="trades-card-board__flag trades-card-board__flag--hot">Hot</span>
      @endif
    </div>
    <span class="trades-card-board__time">{{ optional($listing?->created_at)->diffForHumans() }}</span>
  </div>
  <div class="trades-card-board__sides">
    @foreach($sides as $index => $side)
      @if($index === 1)
        <div class="trades-card-board__arrow" aria-hidden="true">
          <img src="/static/img/trades-transfer.png" alt="" width="24" height="24"@if(! $eagerCardImages) loading="lazy"@endif decoding="async" aria-hidden="true">
        </div>
      @endif
      @php
        $demandLabel = \App\Support\TradePresenter::sideDemand($side['items']);
        $demandTone = \App\Support\TradePresenter::demandTone($demandLabel);
      @endphp
      <section class="trades-card-board__panel trades-card-board__panel--{{ $side['icon'] }}">
        <header class="trades-card-board__panel-head">
          <{{ $cardHeadingTag ?? 'h2' }}>
            <svg viewBox="0 0 24 24" aria-hidden="true"><use href="#trades-icon-{{ $side['icon'] }}"/></svg>
            {{ \App\Support\TradeSeo::cardSideTitle($side['label'], $side['items']) }}
          </{{ $cardHeadingTag ?? 'h2' }}>
        </header>
        <div class="trades-card-board__stats">
          <span class="trades-card-board__stat trades-card-board__stat--value">
            <svg viewBox="0 0 24 24" aria-hidden="true"><use href="#trades-icon-value"/></svg>
            <em>Value</em>
            <strong>{{ \App\Support\TradePresenter::compactValue($side['value']) }}</strong>
          </span>
          <span class="trades-card-board__stat trades-card-board__stat--demand trades-card-board__stat--{{ $demandTone }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><use href="#trades-icon-demand"/></svg>
            <em>Demand</em>
            <strong>{{ $demandLabel }}</strong>
          </span>
        </div>
        <div class="trades-item-grid">
          @foreach($side['items'] as $item)
            @php
              $itemName = (string) $item->brainrot_name_snapshot;
              $mutation = trim((string) $item->mutation_name_snapshot);
              $traitNames = $item->traits
                  ->pluck('trait_name_snapshot')
                  ->map(fn ($name) => trim((string) $name))
                  ->filter()
                  ->values();
              $rawImgUrl = (string) ($item->image_url_snapshot ?? '');
              $imgUrl = $rawImgUrl !== '' && class_exists(\App\Services\Seo\SabOptimizedImageService::class)
                  ? (\App\Services\Seo\SabOptimizedImageService::resolve($rawImgUrl, 'card256') ?? $rawImgUrl)
                  : $rawImgUrl;
            @endphp
            <button type="button" class="trades-item-slot trades-item-slot--filled" data-item-tip>
              <span class="trades-item-slot__art">
                @if($mutation !== '')
                  <span class="trades-item-slot__mut">{{ mb_substr($mutation, 0, 1) }}</span>
                @endif
                @if($imgUrl !== '')
                  <img src="{{ $imgUrl }}" alt="{{ $itemName }}" width="64" height="64"@if(! $eagerCardImages) loading="lazy"@endif decoding="async">
                @else
                  <span class="trades-item-slot__name">{{ $itemName }}</span>
                @endif
              </span>
              <span class="trades-item-slot__meta">
                <strong>{{ $itemName }}</strong>
                <em>{{ \App\Support\TradePresenter::compactValue($item->final_value_snapshot) }}</em>
                @if($mutation !== '')
                  <span>{{ $mutation }}</span>
                @endif
                @if($traitNames->count() > 0)
                  <span>+{{ $traitNames->count() }} Traits</span>
                @endif
              </span>
              <span class="trades-item-tip" hidden>
                <strong>{{ $itemName }}</strong>
                @if($mutation !== '' && $mutation !== 'Default')
                  <span>Mutation: <em>{{ $mutation }}</em></span>
                @endif
                @if($traitNames->isNotEmpty())
                  <span>Traits: <em>{{ $traitNames->implode(', ') }}</em></span>
                @endif
              </span>
            </button>
          @endforeach
        </div>
      </section>
    @endforeach
  </div>
  <div class="trades-card-foot">
    <a href="/trading/{{ $listing?->public_id }}" class="trades-view-btn">View Trade</a>
  </div>
</article>

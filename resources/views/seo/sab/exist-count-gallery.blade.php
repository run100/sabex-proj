@extends('seo.sab.layout')

@once
@push('head')
<link rel="stylesheet" href="/static/css/sab-lists.css?v={{ filemtime(public_path('static/css/sab-lists.css')) }}" />
@endpush
@endonce

@section('content')
<header class="-mx-4 px-4 py-5 border-b border-white/10">
  <h1 class="text-xl md:text-2xl font-bold tracking-tight text-slate-100">
    {{ $t['exist_count_gallery_h1'] }}
  </h1>
  <p class="text-xs text-slate-500 mt-2">{{ $t['exist_count_gallery_stat_label'] }}: <span class="text-cyan-400 font-semibold">{{ number_format($galleryStatTotal) }}</span></p>
  @php
    $galleryEnglishPrefix = rtrim((string) ($productUrlPrefix ?? (str_starts_with((string) ($urlPrefix ?? ''), '/seo/sab/preview') ? '/seo/sab/preview' : '')), '/');
  @endphp
  <nav class="mt-3 flex flex-wrap items-center gap-2 text-xs text-slate-400" aria-label="Related trackers">
    <a href="{{ $galleryEnglishPrefix === '' ? '/' : $galleryEnglishPrefix }}" class="rounded-full border border-white/10 bg-slate-900/70 px-3 py-1 font-semibold text-cyan-300 hover:border-cyan-400/50 hover:text-cyan-200">Live Exist Count Tracker</a>
    <a href="{{ $galleryEnglishPrefix }}/{{ \App\Services\Seo\SabRenderService::PAGE_EXIST_COUNTS_LIST }}" class="rounded-full border border-white/10 bg-slate-900/70 px-3 py-1 font-semibold text-cyan-300 hover:border-cyan-400/50 hover:text-cyan-200">Full Supply Table</a>
  </nav>
</header>

<section class="mt-8 mb-16">
  @if($galleryStatTotal === 0)
    <div class="rounded-lg border border-amber-400/20 bg-amber-400/10 px-4 py-4 text-sm text-amber-100">
      {{ $t['exist_count_gallery_empty'] }}
    </div>
  @else
    <div class="gallery-filter-row" data-gallery-filters>
      <button type="button" class="gallery-filter is-active shrink-0 rounded-lg border border-white/10 bg-slate-900 px-3 py-2 text-sm font-semibold text-slate-200" data-gallery-filter="all">
        {{ $t['exist_count_gallery_all'] }} <span class="text-slate-500">{{ number_format($galleryStatTotal) }}</span>
      </button>
      @foreach($galleryRarities as $rarity)
        <button type="button" class="gallery-filter rounded-lg border border-white/10 bg-slate-900 px-3 py-2 text-sm font-semibold text-slate-300 hover:border-cyan-400/60 hover:text-cyan-200" data-gallery-filter="{{ $rarity['key'] }}">
          {{ $rarity['label'] }} <span class="text-slate-500">{{ number_format($rarity['count']) }}</span>
        </button>
      @endforeach
    </div>

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6" data-gallery-grid>
      @php $galleryHeroAssigned = false; @endphp
      @foreach($galleryItems as $item)
        @php
          $localSrc = !empty($item['local_image_url']) ? ('/' . ltrim((string) $item['local_image_url'], '/')) : '';
          $remoteSrc = (string) ($item['remote_image_url'] ?? '');
          $baseSrc = (string) ($item['src'] ?? ($localSrc !== '' ? $localSrc : $remoteSrc));
          $fullSrc = (string) ($item['fullSrc'] ?? ($baseSrc !== '' ? $baseSrc : $remoteSrc));
          $thumbSrc = (string) ($item['thumbSrc'] ?? '');
          if ($thumbSrc === '' && $baseSrc !== '') {
            $thumbSrc = class_exists(\App\Services\Seo\SabOptimizedImageService::class)
              ? (string) (\App\Services\Seo\SabOptimizedImageService::resolve($baseSrc, 'gallery240') ?? $baseSrc)
              : $baseSrc;
          }
          $imgW = (int) ($item['width'] ?? ($item['thumbDimensions']['width'] ?? 0));
          $imgH = (int) ($item['height'] ?? ($item['thumbDimensions']['height'] ?? 0));
          if (($imgW <= 0 || $imgH <= 0) && $thumbSrc !== '' && class_exists(\App\Services\Seo\SabOptimizedImageService::class)) {
            $dims = \App\Services\Seo\SabOptimizedImageService::dimensions($thumbSrc);
            if (is_array($dims)) {
              $imgW = (int) ($dims['width'] ?? 0);
              $imgH = (int) ($dims['height'] ?? 0);
            }
          }
          if ($imgW <= 0 || $imgH <= 0) {
            $imgW = 240;
            $imgH = 462;
          }
          $isHeroImg = $thumbSrc !== '' && ($loop->first || !$galleryHeroAssigned);
          if ($isHeroImg) {
            $galleryHeroAssigned = true;
          }
        @endphp
        <article class="gallery-card rounded-lg border border-white/10 bg-slate-900/80 p-2" data-rarity="{{ $item['rarity_key'] }}">
          @if($thumbSrc !== '')
            <button type="button"
                    class="block aspect-square w-full overflow-hidden rounded-md border border-white/10 bg-slate-800"
                    data-gallery-open
                    data-name="{{ $item['name'] }}"
                    data-rarity="{{ $item['rarity'] }}"
                    data-src="{{ $fullSrc }}">
              <img src="{{ $thumbSrc }}" alt="{{ $item['name'] }}" width="{{ $imgW }}" height="{{ $imgH }}" class="h-full w-full object-contain"@if($isHeroImg) fetchpriority="high"@elseif($loop->index >= 12) loading="lazy"@endif decoding="async" />
            </button>
          @else
            <div class="flex aspect-square w-full items-center justify-center rounded-md border border-white/10 bg-slate-800 px-2 text-center text-xs text-slate-500">
              {{ $t['exist_count_gallery_image_missing'] }}
            </div>
          @endif

          <div class="mt-2 min-h-[4.5rem]">
            <h2 class="text-sm font-semibold leading-snug text-slate-100">{{ $item['name'] }}</h2>
            @if($item['rarity'])
              <p class="mt-1 text-xs font-semibold uppercase tracking-wide text-cyan-300">{{ $item['rarity'] }}</p>
            @endif
            @if($item['download_error'])
              <p class="mt-1 text-xs text-amber-300">{{ $item['download_error'] }}</p>
            @endif
          </div>
        </article>
      @endforeach
    </div>
  @endif
</section>

<section class="mb-16 border-t border-white/10 pt-8">
  <div class="max-w-3xl">
    <h2 class="text-lg font-bold text-slate-100">{{ $t['exist_count_gallery_h1'] }}</h2>
    <p class="mt-3 text-sm leading-relaxed text-slate-400">{{ $t['exist_count_gallery_intro'] }}</p>
    <p class="mt-3 text-sm leading-relaxed text-slate-400">{{ $t['exist_count_gallery_update_note'] }}</p>
  </div>
</section>

<section id="faq" class="mb-16 scroll-mt-20">
  <h2 class="text-xl font-black mb-4">{{ $t['exist_count_gallery_faq_h2'] }}</h2>
  <div class="grid md:grid-cols-2 gap-4">
    @foreach($t['exist_count_gallery_faq_items'] as $faqItem)
      <div class="rounded-lg border border-white/10 bg-slate-900 p-4">
        <h3 class="font-bold text-slate-100">{{ $faqItem[0] }}</h3>
        <p class="text-slate-400 text-sm mt-2 leading-relaxed">{{ $faqItem[1] }}</p>
      </div>
    @endforeach
  </div>
</section>

<div class="gallery-lightbox" hidden data-gallery-lightbox>
  <div class="gallery-lightbox-inner">
    <div class="mb-3 flex items-center justify-between gap-3">
      <div>
        <p class="text-sm font-semibold text-slate-100" data-gallery-lightbox-title></p>
        <p class="text-xs uppercase tracking-wide text-cyan-300" data-gallery-lightbox-rarity></p>
      </div>
      <button type="button" class="rounded-lg border border-white/10 bg-slate-900 px-3 py-2 text-sm font-semibold text-slate-200 hover:border-cyan-400/60 hover:text-cyan-200" data-gallery-close>
        Close
      </button>
    </div>
    <div class="gallery-lightbox-media">
      <img alt="" width="975" height="1878" decoding="async" hidden data-gallery-lightbox-image />
    </div>
  </div>
</div>
@endsection

@section('scripts')
<script>
  (function () {
    var filterButtons = Array.prototype.slice.call(document.querySelectorAll('[data-gallery-filter]'));
    var cards = Array.prototype.slice.call(document.querySelectorAll('.gallery-card'));
    var lightbox = document.querySelector('[data-gallery-lightbox]');
    var lightboxImage = document.querySelector('[data-gallery-lightbox-image]');
    var lightboxTitle = document.querySelector('[data-gallery-lightbox-title]');
    var lightboxRarity = document.querySelector('[data-gallery-lightbox-rarity]');

    filterButtons.forEach(function (button) {
      button.addEventListener('click', function () {
        var selected = button.getAttribute('data-gallery-filter');
        filterButtons.forEach(function (other) { other.classList.remove('is-active'); });
        button.classList.add('is-active');
        cards.forEach(function (card) {
          var show = selected === 'all' || card.getAttribute('data-rarity') === selected;
          card.classList.toggle('hidden', !show);
        });
      });
    });

    document.querySelectorAll('[data-gallery-open]').forEach(function (button) {
      button.addEventListener('click', function () {
        if (!lightbox || !lightboxImage) return;
        var src = button.getAttribute('data-src') || '';
        var name = button.getAttribute('data-name') || '';
        var rarity = button.getAttribute('data-rarity') || '';
        if (src) {
          lightboxImage.setAttribute('src', src);
          lightboxImage.hidden = false;
        } else {
          lightboxImage.removeAttribute('src');
          lightboxImage.hidden = true;
        }
        lightboxImage.setAttribute('alt', name);
        if (lightboxTitle) lightboxTitle.textContent = name;
        if (lightboxRarity) lightboxRarity.textContent = rarity;
        lightbox.hidden = false;
        document.body.style.overflow = 'hidden';
      });
    });

    function closeLightbox() {
      if (!lightbox || !lightboxImage) return;
      lightbox.hidden = true;
      lightboxImage.hidden = true;
      lightboxImage.removeAttribute('src');
      lightboxImage.setAttribute('alt', '');
      document.body.style.overflow = '';
    }

    document.querySelectorAll('[data-gallery-close]').forEach(function (button) {
      button.addEventListener('click', closeLightbox);
    });
    if (lightbox) {
      lightbox.addEventListener('click', function (event) {
        if (event.target === lightbox) closeLightbox();
      });
    }
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') closeLightbox();
    });
  })();
</script>
@endsection

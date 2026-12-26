@extends('seo.sab.layout')

@once
@push('head')
<link rel="stylesheet" href="/static/css/sab-pages.css?v={{ filemtime(public_path('static/css/sab-pages.css')) }}" />
@endpush
@endonce

@section('content')
@php
  $pagePrefix = rtrim((string) ($urlPrefix ?? ''), '/');
  $homeHref = $pagePrefix === '' ? '/' : $pagePrefix;
  $gamesHref = $pagePrefix . '/' . \App\Services\Seo\SabRenderService::gamesIndexPublicPath();
  $embedUrl = (string) ($gameEmbedUrl ?? \App\Services\Seo\SabRenderService::GAME_EMBED_URL);
  $gameSlug = (string) ($gameSlug ?? \App\Services\Seo\SabRenderService::PAGE_GAME);
  $usesPortraitMobilePlayer = $gameSlug === \App\Services\Seo\SabRenderService::PAGE_GAME_ROB;
  $gameName = (string) ($gameName ?? 'Steal a Brainrot Simulator');
  $gameH1 = (string) ($gameH1 ?? $gameName);
  $coverSrc = (string) ($gameCoverSrc ?? \App\Services\Seo\SabRenderService::GAME_COVER_SRC);
  $resolvedCoverSrc = class_exists(\App\Services\Seo\SabOptimizedImageService::class)
    ? (\App\Services\Seo\SabOptimizedImageService::resolve($coverSrc, 'game480') ?: $coverSrc)
    : $coverSrc;
  $sections = is_array($gameSections ?? null) ? $gameSections : [];
  $related = is_array($relatedGames ?? null) ? $relatedGames : [];
  $featuredCharacters = is_array($featuredCharacters ?? null) ? $featuredCharacters : [];
  $recentChanges = is_array($recentValueChanges ?? null) ? $recentValueChanges : [];
  $codesHref = (string) ($codesHref ?? '');
  $valueChangesHref = (string) ($valueChangesHref ?? '');
  $existCountHref = $pagePrefix . '/' . \App\Services\Seo\SabRenderService::PAGE_EXIST_COUNTS_LIST;
  $calculatorHref = $pagePrefix . '/' . \App\Services\Seo\SabRenderService::PAGE_TRADING_CALCULATOR;
  $valueListHref = $pagePrefix . '/' . \App\Services\Seo\SabRenderService::PAGE_VALUE_LIST;
@endphp

<div class="sab-game-page">
  <nav class="sab-game-breadcrumb" aria-label="Breadcrumb">
    <a href="{{ $homeHref }}">Home</a>
    <span aria-hidden="true">/</span>
    <a href="{{ $gamesHref }}">Games</a>
    <span aria-hidden="true">/</span>
    <span>{{ $gameName }}</span>
  </nav>

  <header class="sab-game-hero">
    <span class="sab-game-eyebrow">{{ $gameEyebrow ?? 'Browser play' }}</span>
    <h1>{{ $gameH1 }}</h1>
    <p>{{ $gameHeroLead }}</p>
  </header>

  <div class="sab-game-player{{ $usesPortraitMobilePlayer ? ' sab-game-player--portrait-mobile' : '' }}" data-sab-game-player>
    <div class="sab-game-cover" data-sab-game-cover>
      @if($resolvedCoverSrc !== '')
      <img class="sab-game-cover-img" src="{{ $resolvedCoverSrc }}" alt="{{ $gameName }}" width="480" height="273" fetchpriority="high" decoding="async">
      @endif
      <div class="sab-game-cover-title">{{ $gameCoverTitle ?? $gameName }}</div>
      <p class="sab-game-cover-note">{{ $gameCoverNote }}</p>
      <button type="button" class="sab-game-play" data-sab-game-play>Play</button>
    </div>
    <iframe
      class="sab-game-iframe"
      id="sab-game-frame"
      title="{{ $gameName }}"
      src="about:blank"
      data-embed-src="{{ $embedUrl }}"
      allow="autoplay; fullscreen; gamepad; clipboard-write; keyboard-map"
      sandbox="allow-forms allow-modals allow-orientation-lock allow-pointer-lock allow-popups allow-presentation allow-scripts allow-same-origin allow-downloads"
      allowfullscreen
    ></iframe>
    <button type="button" class="sab-game-exit" data-sab-game-exit>Exit</button>
  </div>
  <div class="sab-game-reflow" data-sab-game-reflow>
    <div class="sab-game-reflow-copy">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
        <circle cx="11" cy="11" r="7"/>
        <path stroke-linecap="round" d="m20 20-3.5-3.5"/>
        <path stroke-linecap="round" d="M8 11h6M11 8v6"/>
      </svg>
      <p>Just caught something rare? Check its exist count</p>
    </div>
    <div class="sab-game-reflow-links">
      <a class="sab-game-reflow-primary" href="{{ $existCountHref }}" data-sab-game-reflow-link data-dest="exist-count">Exist Count</a>
      <a class="sab-game-reflow-secondary" href="{{ $calculatorHref }}" data-sab-game-reflow-link data-dest="calculator">Calculator</a>
      <a class="sab-game-reflow-secondary" href="{{ $valueListHref }}" data-sab-game-reflow-link data-dest="value-list">Value List</a>
    </div>
  </div>
  <div class="sab-game-toolbar">
    <button type="button" class="sab-game-fullscreen" data-sab-game-fullscreen>Full screen</button>
  </div>
  <p class="sab-game-fallback">{{ $gameFallback }}</p>

  @if($featuredCharacters !== [] || $valueChangesHref !== '')
  <section class="sab-game-section">
    <h2>Exist counts and recent values</h2>
    <p>The player is for practice. Use the live rows below when you need supply or a value move before you trade.</p>
    @if($featuredCharacters !== [])
    <div class="sab-game-links">
      @foreach($featuredCharacters as $character)
      <a href="{{ $character['href'] }}">{{ $character['name'] }} · exist {{ $character['existCount'] }}@if($character['rarity'] !== '') · {{ $character['rarity'] }}@endif</a>
      @endforeach
      @if($codesHref !== '')
      <a href="{{ $codesHref }}">Codes</a>
      @endif
    </div>
    @endif
    @if($valueChangesHref !== '')
    <p>See <a href="{{ $valueChangesHref }}">recent value changes</a>@if($recentChanges !== []) for movers such as
      @foreach($recentChanges as $index => $change)
        <a href="{{ $change['productUrl'] }}">{{ $change['itemName'] }}</a>@if(!$loop->last), @endif
      @endforeach
    @endif.</p>
    @endif
  </section>
  @endif

  @foreach($sections as $section)
  <section class="sab-game-section">
    <h2>{{ $section['h2'] }}</h2>
    @foreach(($section['paragraphs'] ?? []) as $paragraph)
    <p>{{ $paragraph }}</p>
    @endforeach
    @if(!empty($section['list']))
    <ul>
      @foreach($section['list'] as $item)
      <li>{{ $item }}</li>
      @endforeach
    </ul>
    @endif
    @if(!empty($section['links']))
    <div class="sab-game-links">
      @foreach($section['links'] as $link)
      <a href="{{ $link['href'] }}">{{ $link['label'] }}</a>
      @endforeach
    </div>
    @endif
  </section>
  @endforeach

  @if($related !== [])
  <section class="sab-game-section">
    <h2>More brainrot games</h2>
    <div class="sab-game-links">
      @foreach($related as $link)
      <a href="{{ $link['href'] }}">{{ $link['label'] }}</a>
      @endforeach
    </div>
  </section>
  @endif

  <section class="sab-game-section" id="faq">
    <h2>FAQ</h2>
    <div class="sab-game-faq">
      @foreach($faqItems as $faq)
      <details>
        <summary>{{ $faq['question'] }}</summary>
        <p>{{ $faq['answer'] }}</p>
      </details>
      @endforeach
    </div>
    <p class="sab-game-note">SAB Exist Count is a community reference site. Game names and assets belong to their owners. Treat exist counts and values as informational, not official Roblox data.</p>
  </section>
</div>
@endsection

@section('scripts')
<script>
  (function () {
    var play = document.querySelector('[data-sab-game-play]');
    var cover = document.querySelector('[data-sab-game-cover]');
    var frame = document.getElementById('sab-game-frame');
    var fullscreen = document.querySelector('[data-sab-game-fullscreen]');
    var player = document.querySelector('[data-sab-game-player]');
    var exitBtn = document.querySelector('[data-sab-game-exit]');
    var slug = @json($gameSlug);

    function enterExpanded() {
      if (!player) return;
      player.classList.add('is-expanded');
      document.body.style.overflow = 'hidden';
    }

    function exitExpanded() {
      if (!player) return;
      player.classList.remove('is-expanded');
      document.body.style.overflow = '';
    }

    function requestPlayerFullscreen() {
      if (!player) return Promise.reject();
      var req = player.requestFullscreen || player.webkitRequestFullscreen;
      if (!req) return Promise.reject();
      try {
        var result = req.call(player);
        return result && typeof result.then === 'function' ? result : Promise.resolve();
      } catch (err) {
        return Promise.reject(err);
      }
    }

    function exitPlayerFullscreen() {
      var exitFs = document.exitFullscreen || document.webkitExitFullscreen;
      if ((document.fullscreenElement || document.webkitFullscreenElement) && exitFs) {
        exitFs.call(document);
      }
      exitExpanded();
    }

    if (play && frame) {
      play.addEventListener('click', function () {
        var src = frame.getAttribute('data-embed-src') || '';
        if (!src) return;
        frame.src = src;
        if (cover) cover.hidden = true;
        if (typeof gtag === 'function') {
          gtag('event', 'game_play_click', { game_slug: slug });
        }
      });
    }

    if (exitBtn) {
      exitBtn.addEventListener('click', function () {
        exitPlayerFullscreen();
      });
    }

    document.addEventListener('fullscreenchange', function () {
      if (!document.fullscreenElement) exitExpanded();
    });
    document.addEventListener('webkitfullscreenchange', function () {
      if (!document.webkitFullscreenElement) exitExpanded();
    });

    if (fullscreen && player) {
      fullscreen.addEventListener('click', function () {
        requestPlayerFullscreen().catch(function () {
          enterExpanded();
        });
      });
    }

    document.querySelectorAll('[data-sab-game-reflow-link]').forEach(function (link) {
      link.addEventListener('click', function () {
        if (typeof gtag === 'function') {
          gtag('event', 'game_reflow_click', { dest: link.getAttribute('data-dest') || '' });
        }
      });
    });
  })();
</script>
@endsection

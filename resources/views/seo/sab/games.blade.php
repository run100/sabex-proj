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
  $hotCards = is_array($hotGameCards ?? null) ? $hotGameCards : [];
  $newCards = is_array($newGameCards ?? null) ? $newGameCards : [];
  $roadmap = is_array($gamesRoadmap ?? null) ? $gamesRoadmap : [];
  $recentChanges = is_array($recentValueChanges ?? null) ? $recentValueChanges : [];
  $codesHref = (string) ($codesHref ?? '');
  $valueChangesHref = (string) ($valueChangesHref ?? '');
@endphp

<div class="sab-games-page">
  <nav class="sab-games-breadcrumb" aria-label="Breadcrumb">
    <a href="{{ $homeHref }}">Home</a>
    <span aria-hidden="true">/</span>
    <span>Games</span>
  </nav>

  <header class="sab-games-hero">
    <h1>{{ $gamesH1 ?? 'Brainrot Games' }}</h1>
    <p>{{ $gamesLead ?? 'Play Steal a Brainrot and Rob Brainrot in your browser, then check exist counts, codes, and rarity on SAB Exist Count. No download.' }}</p>
  </header>

  <div class="sab-games-search">
    <label for="sab-games-filter">Search games</label>
    <input id="sab-games-filter" type="search" placeholder="Steal a Brainrot, Rob Brainrot" data-sab-games-filter autocomplete="off">
  </div>

  <section class="sab-games-section" style="border-top:0;margin-top:1.5rem;padding-top:0">
    <h2>Hot Games</h2>
    <div class="sab-games-grid" data-sab-games-grid>
      @foreach($hotCards as $card)
      @php
        $hotCoverSrc = class_exists(\App\Services\Seo\SabOptimizedImageService::class)
          ? (\App\Services\Seo\SabOptimizedImageService::resolve((string) ($card['coverSrc'] ?? ''), 'game480') ?: ($card['coverSrc'] ?? ''))
          : ($card['coverSrc'] ?? '');
      @endphp
      <article class="sab-games-card-wrap" data-sab-game-card data-search="{{ strtolower($card['name'].' '.$card['category'].' '.$card['blurb']) }}">
        <a class="sab-games-card" href="{{ $card['href'] }}">
          <div class="sab-games-card-cover">
            @if($hotCoverSrc !== '')
            <img src="{{ $hotCoverSrc }}" alt="{{ $card['name'] }}" width="480" height="273"@if($loop->first) fetchpriority="high"@elseif($loop->index >= 4) loading="lazy"@endif decoding="async">
            @endif
          </div>
          <div class="sab-games-card-body">
            <div class="sab-games-card-tag">{{ $card['category'] }}</div>
            <h3>{{ $card['name'] }}</h3>
            <p>{{ $card['blurb'] }}</p>
          </div>
        </a>
        @if(!empty($card['characters']))
        <div class="sab-games-card-chars">
          @foreach($card['characters'] as $character)
          <span>
            <a href="{{ $character['href'] }}">{{ $character['name'] }} · exist {{ $character['existCount'] }}@if($character['rarity'] !== '') · {{ $character['rarity'] }}@endif</a>
            @if($codesHref !== '')
            · <a href="{{ $codesHref }}">Codes</a>
            @endif
          </span>
          @endforeach
        </div>
        @endif
      </article>
      @endforeach
    </div>
  </section>

  @if($newCards !== [])
  <section class="sab-games-section">
    <h2>New Games</h2>
    <div class="sab-games-new">
      @foreach($newCards as $card)
      @php
        $newCoverSrc = class_exists(\App\Services\Seo\SabOptimizedImageService::class)
          ? (\App\Services\Seo\SabOptimizedImageService::resolve((string) ($card['coverSrc'] ?? ''), 'game480') ?: ($card['coverSrc'] ?? ''))
          : ($card['coverSrc'] ?? '');
      @endphp
      <a href="{{ $card['href'] }}" data-sab-game-card data-search="{{ strtolower($card['name'].' '.$card['category'].' '.$card['blurb']) }}">
        <span class="sab-games-new-thumb">
          @if($newCoverSrc !== '')
          <img src="{{ $newCoverSrc }}" alt="{{ $card['name'] }}" width="480" height="273" loading="lazy" decoding="async">
          @endif
        </span>
        <span>
          <strong>{{ $card['name'] }}</strong>
          <span style="display:block;color:#94a3b8;font-size:.82rem">{{ $card['blurb'] }}</span>
        </span>
      </a>
      @endforeach
    </div>
  </section>
  @endif

  @if($valueChangesHref !== '')
  <section class="sab-games-section">
    <h2>Recent value changes</h2>
    <p>Community values move. Open the <a href="{{ $valueChangesHref }}">value changes</a> page for the full list.@if($recentChanges === []) Those rows appear when this site has a fresh calculator update.@endif</p>
    @if($recentChanges !== [])
    <ul>
      @foreach($recentChanges as $change)
      <li>
        <a href="{{ $change['productUrl'] }}">{{ $change['itemName'] }}</a>
        @if(!empty($change['deltaPctLabel']) && $change['deltaPctLabel'] !== '—')
        · {{ $change['deltaPctLabel'] }}
        @endif
      </li>
      @endforeach
    </ul>
    @endif
  </section>
  @endif

  <section class="sab-games-section">
    <h2>Best Brainrot Games List</h2>
    <p>Playable pages come first. Planned titles stay on this list so you can see what is next; they do not have game URLs yet.</p>
    <ul>
      @foreach($roadmap as $entry)
      <li>
        @if(!empty($entry['href']))
        <a href="{{ $entry['href'] }}">{{ $entry['name'] }}</a>
        @else
        <strong>{{ $entry['name'] }}</strong>
        <span> · planned</span>
        @endif
        — {{ $entry['body'] }}
      </li>
      @endforeach
    </ul>
  </section>

  <section class="sab-games-section">
    <h2>What Are Brainrot Games?</h2>
    <p>Brainrot games are short meme tycoons. You collect Italian-brainrot characters, steal from unlocked bases, and earn cash while you defend your own pile. The joke is the roster; the loop is still buy, rob, lock, and grow.</p>
    <p>SAB Exist Count is a community reference for exist counts, rarity, values, and codes. The game pages on this list are unofficial browser practice rooms for that same economy, not a replacement for the data tools.</p>
  </section>

  <section class="sab-games-section">
    <h2>Brainrot Games vs Steal a Brainrot</h2>
    <p>Steal a Brainrot is the Roblox game this site documents. Brainrot games on this page are unofficial web versions you can open without the Roblox client. Use them to learn the loop; use exist counts, values, and codes when you go back to trade.</p>
    <p>If you arrived from a character page, play a round, then return to the exist count list when you need supply or rarity before a trade.</p>
  </section>

  <section class="sab-games-section">
    <h2>How to Play Brainrot Games Online</h2>
    <p>There is no download and no SAB account. Open a live game card, click Play, and stay on the tab until the browser package loads. That is the steal a brainrot online game no download path: instant play in this tab.</p>
    <p>Desktop browsers are usually steadier than phones. After a session, use Exist Count List, SAB Values, the trading calculator, and Codes. Browser progress does not sync to Roblox.</p>
  </section>

  <section class="sab-games-section" id="faq">
    <h2>FAQ</h2>
    <div class="sab-games-faq">
      @foreach($faqItems as $faq)
      <details>
        <summary>{{ $faq['question'] }}</summary>
        <p>{!! $faq['answer'] !!}</p>
      </details>
      @endforeach
    </div>
    <p class="sab-games-note">SAB Exist Count is a community reference site. Game names and assets belong to their owners. Treat exist counts and values as informational, not official Roblox data.</p>
  </section>
</div>
@endsection

@section('scripts')
<script>
  (function () {
    var input = document.querySelector('[data-sab-games-filter]');
    var cards = document.querySelectorAll('[data-sab-game-card]');
    if (!input || !cards.length) return;
    input.addEventListener('input', function () {
      var q = (input.value || '').toLowerCase().trim();
      cards.forEach(function (card) {
        var hay = card.getAttribute('data-search') || '';
        card.hidden = q !== '' && hay.indexOf(q) === -1;
      });
    });
  })();
</script>
@endsection

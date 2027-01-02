@extends('seo.sab.layout')

@once
@push('head')
<link rel="stylesheet" href="/static/css/sab-pages.css?v={{ filemtime(public_path('static/css/sab-pages.css')) }}" />
@endpush
@endonce

@section('content')
@php
  $productPrefix = rtrim((string) ($productUrlPrefix ?? ''), '/');
  $pagePrefix = rtrim((string) ($urlPrefix ?? ''), '/');
  $englishPrefix = rtrim((string) ($englishUrlPrefix ?? ''), '/');
  $homeHref = $pagePrefix === '' ? '/' : $pagePrefix;
  $productHref = fn (string $slug): string => $productPrefix . '/products/' . $slug;
  $pageHref = fn (string $slug): string => $pagePrefix . '/' . $slug;
  $englishPageHref = fn (string $slug): string => $englishPrefix . '/' . $slug;
  $newsHref = fn (string $slug): string => $englishPrefix . '/news/' . $slug;
  $c = $codesCopy ?? [];
  $redeemScreenshotSrc = class_exists(\App\Services\Seo\SabOptimizedImageService::class)
    ? (\App\Services\Seo\SabOptimizedImageService::resolve((string) ($redeemScreenshot ?? ''), 'code960') ?: ($redeemScreenshot ?? ''))
    : ($redeemScreenshot ?? '');
  $redeemScreenshotDims = class_exists(\App\Services\Seo\SabOptimizedImageService::class)
    ? \App\Services\Seo\SabOptimizedImageService::dimensions((string) $redeemScreenshotSrc)
    : null;
  $redeemScreenshotWidth = (int) ($redeemScreenshotDims['width'] ?? 1536);
  $redeemScreenshotHeight = (int) ($redeemScreenshotDims['height'] ?? 882);
@endphp

<div class="sab-codes-page">
  <nav class="sab-codes-breadcrumb" aria-label="{{ $c['breadcrumb_codes'] }}">
    <a href="{{ $homeHref }}">{{ $c['breadcrumb_home'] }}</a>
    <span aria-hidden="true">/</span>
    <span>{{ $c['breadcrumb_codes'] }}</span>
  </nav>

  <header class="sab-codes-hero @if(($locale ?? 'en') === 'en') sab-codes-hero--en @endif">
    <span class="sab-codes-eyebrow">{{ $c['eyebrow'] }}</span>
    <h1>{{ $c['h1'] }}</h1>
    <p>{{ $c['hero_intro'] }}</p>
    <div class="sab-codes-meta">
      <strong>{{ $c['active_count'] }}</strong>
      <span>{{ $updatedLabelBeforeDate }}<time datetime="{{ $verifiedAt }}">{{ $verifiedLabel }}</time>{{ $updatedLabelAfterDate }}</span>
      <span>{{ $c['expired_count'] }}</span>
    </div>
  </header>

  <div class="sab-codes-layout">
    <div>
      <section id="active-codes" class="sab-codes-section">
        <h2>{{ $c['active_title'] }}</h2>
        <p class="sab-codes-lede">{{ $c['active_intro'] }}</p>

        @foreach($activeCodes as $entry)
        <article class="sab-codes-card">
          <img src="{{ $entry['reward_image'] }}" alt="{{ $entry['reward'] }}" width="72" height="72"@if($loop->first) fetchpriority="high"@endif decoding="async">
          <div>
            <span class="sab-codes-status">{{ $c['active_status'] }}</span>
            <code class="sab-codes-code">{{ $entry['code'] }}</code>
            <p class="sab-codes-reward">
              {{ $c['reward_label'] }}
              <a href="{{ $productHref($entry['reward_slug']) }}">{{ $entry['reward'] }}</a>.
              {{ $entry['note'] }}
            </p>
          </div>
          <button type="button" class="sab-codes-copy" data-copy-code="{{ $entry['code'] }}" data-copied="false" aria-label="{{ strtr($c['copy_aria'], ['{code}' => $entry['code']]) }}">
            <span data-copy-label>{{ $c['copy_code'] }}</span>
          </button>
        </article>
        @endforeach

        <div class="sab-codes-note">
          {{ $c['active_warning'] }}
        </div>
      </section>

      @include('seo.sab.partials._email-subscribe-card', [
        'subscribeSource' => '/steal-a-brainrot-codes',
        'subscribeTitle' => 'Get Instant Alerts When New SAB Codes Drop',
        'subscribeLead' => 'Limited-stock and riddle codes expire fast during Saturday Admin Abuse. Get notified when verified codes and major patches go live.',
      ])

      <section id="dlc-codes" class="sab-codes-section">
        <h2>{{ $c['dlc_title'] }}</h2>
        <p class="sab-codes-lede">{{ $randomDlc['description'] }}</p>
        <p class="sab-codes-lede"><strong>{{ $c['dlc_no_public'] }}</strong> {{ $c['dlc_explanation'] }}</p>

        <div class="sab-codes-pool" aria-label="{{ $c['dlc_pool_aria'] }}">
          @foreach($randomDlc['possible_rewards'] as $reward)
            @if(!empty($reward['slug']))
            <a class="sab-codes-pool-item" href="{{ $productHref($reward['slug']) }}">
              <img src="{{ $reward['image'] }}" alt="" width="44" height="44" loading="lazy" decoding="async">
              <span>{{ $reward['name'] }}</span>
            </a>
            @else
            <a class="sab-codes-pool-item" href="{{ $reward['wiki_url'] }}" target="_blank" rel="nofollow noopener noreferrer">
              <span class="sab-codes-luck" aria-hidden="true">{{ str_starts_with($reward['name'], '2x') ? '2x' : '4x' }}</span>
              <span>{{ $reward['name'] }}</span>
            </a>
            @endif
          @endforeach
        </div>

        <div class="sab-codes-note">
          {{ $c['generator_warning'] }}
        </div>
      </section>

      <section id="expired-codes" class="sab-codes-section">
        <h2>{{ $c['expired_title'] }}</h2>
        <p class="sab-codes-lede">{{ $c['expired_intro'] }}</p>
        <div class="sab-codes-table-wrap">
          <table class="sab-codes-table">
            <thead>
              <tr>
                <th scope="col">{{ $c['expired_code_header'] }}</th>
                <th scope="col">{{ $c['former_reward_header'] }}</th>
                <th scope="col">{{ $c['status_header'] }}</th>
              </tr>
            </thead>
            <tbody>
              @foreach($expiredCodes as $entry)
              <tr>
                <td><code>{{ $entry['code'] }}</code></td>
                <td>{{ $entry['reward'] }}</td>
                <td>{{ $c['expired_status'] }}</td>
              </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </section>

      <section id="redeem" class="sab-codes-section">
        <h2>{{ $c['redeem_title'] }}</h2>
        <p class="sab-codes-lede">{{ $c['redeem_intro'] }}</p>
        <ol class="sab-codes-steps">
          <li><b>01</b><span>{{ $c['redeem_step_1_before'] }}<a class="sab-codes-body-link" href="https://www.roblox.com/games/109983668079237/Steal-a-Brainrot" target="_blank" rel="nofollow noopener noreferrer">{{ $c['redeem_step_1_link'] }}</a>{{ $c['redeem_step_1_after'] }}</span></li>
          <li><b>02</b><span>{{ $c['redeem_step_2_before'] }}<strong>Codes</strong>{{ $c['redeem_step_2_after'] }}</span></li>
          <li><b>03</b><span>{{ $c['redeem_step_3'] }}</span></li>
          <li><b>04</b><span>{{ $c['redeem_step_4_before'] }}<strong>Submit</strong>{{ $c['redeem_step_4_after'] }}</span></li>
        </ol>
        <figure class="sab-codes-screenshot">
          <img src="{{ $redeemScreenshotSrc }}" alt="{{ $c['redeem_image_alt'] }}" width="{{ $redeemScreenshotWidth }}" height="{{ $redeemScreenshotHeight }}" loading="lazy" decoding="async">
          <figcaption>{{ $c['redeem_image_caption'] }}</figcaption>
        </figure>
      </section>

      <section id="not-working" class="sab-codes-section">
        <h2>{{ $c['not_working_title'] }}</h2>
        <ul class="sab-codes-checklist">
          @foreach($c['not_working_items'] as $item)
          <li><strong>{{ $item['title'] }}</strong> {{ $item['body'] }}</li>
          @endforeach
        </ul>
      </section>

      <section id="more-codes" class="sab-codes-section">
        <h2>{{ $c['more_codes_title'] }}</h2>
        <p class="sab-codes-lede">{{ $c['more_codes_before_wiki'] }}<a href="{{ $wikiUrl }}" target="_blank" rel="nofollow noopener noreferrer">{{ $wikiLabel }}</a>{{ $c['more_codes_after_wiki'] }}</p>
        <p class="sab-codes-lede">{{ $c['trading_before_calculator'] }}<a href="{{ $pageHref(\App\Services\Seo\SabRenderService::PAGE_TRADING_CALCULATOR) }}">{{ $c['sidebar_calculator'] }}</a>{{ $c['trading_between_calculator_exist'] }}<a href="{{ $pageHref(\App\Services\Seo\SabRenderService::PAGE_EXIST_COUNTS_LIST) }}">{{ $c['sidebar_exist'] }}</a>{{ $c['trading_between_exist_value'] }}<a href="{{ $pageHref(\App\Services\Seo\SabRenderService::PAGE_VALUE_LIST) }}">{{ $c['sidebar_value'] }}</a>{{ $c['trading_after_value'] }}</p>
      </section>

      <section id="faq" class="sab-codes-section">
        <h2>{{ $c['faq_title'] }}</h2>
        <div class="sab-codes-faq">
          @foreach($faqItems as $faq)
          <details>
            <summary>{{ $faq['question'] }}</summary>
            <p>{{ $faq['answer'] }}</p>
          </details>
          @endforeach
        </div>
      </section>
    </div>

    <aside class="sab-codes-sidebar" aria-label="{{ $c['sidebar_aria'] }}">
      <section class="sab-codes-side-panel">
        <h2>{{ $c['sidebar_on_page'] }}</h2>
        <nav>
          <a href="#active-codes"><span>{{ $c['sidebar_active'] }}</span><strong>{{ count($activeCodes) }}</strong></a>
          <a href="#dlc-codes"><span>{{ $c['sidebar_dlc'] }}</span></a>
          <a href="#expired-codes"><span>{{ $c['sidebar_expired'] }}</span><strong>{{ count($expiredCodes) }}</strong></a>
          <a href="#redeem"><span>{{ $c['sidebar_redeem'] }}</span></a>
          <a href="#not-working"><span>{{ $c['sidebar_not_working'] }}</span></a>
          <a href="#faq"><span>{{ $c['sidebar_faq'] }}</span></a>
        </nav>
      </section>

      <section class="sab-codes-side-panel">
        <h2>{{ $c['sidebar_related'] }}</h2>
        <nav>
          <a href="{{ $pageHref(\App\Services\Seo\SabRenderService::PAGE_TRADING_CALCULATOR) }}"><span>{{ $c['sidebar_calculator'] }}</span></a>
          <a href="{{ $pageHref(\App\Services\Seo\SabRenderService::PAGE_EXIST_COUNTS_LIST) }}"><span>{{ $c['sidebar_exist'] }}</span></a>
          <a href="{{ $pageHref(\App\Services\Seo\SabRenderService::PAGE_VALUE_LIST) }}"><span>{{ $c['sidebar_value'] }}</span></a>
          <a href="{{ $newsHref('steal-a-brainrot-july-25-2026-crystal-mutation-5-new-brainrots') }}"><span>{{ $c['sidebar_news'] }}</span></a>
        </nav>
      </section>

      <section class="sab-codes-side-panel">
        <h2>{{ $c['sidebar_source'] }}</h2>
        <p>{{ $c['sidebar_checked_before_date'] }}<time datetime="{{ $verifiedAt }}">{{ $verifiedLabel }}</time>{{ $c['sidebar_checked_after_date'] }}</p>
        <nav>
          <a href="{{ $wikiUrl }}" target="_blank" rel="nofollow noopener noreferrer"><span>{{ $wikiLabel }}</span></a>
        </nav>
      </section>
    </aside>
  </div>
</div>
@endsection

@section('scripts')
<script>
  (function () {
    var buttons = document.querySelectorAll('[data-copy-code]');
    var copiedLabel = @json($c['copied']);
    var copyLabel = @json($c['copy_code']);

    function fallbackCopy(value) {
      var field = document.createElement('textarea');
      field.value = value;
      field.setAttribute('readonly', '');
      field.style.position = 'fixed';
      field.style.opacity = '0';
      document.body.appendChild(field);
      field.select();
      var copied = document.execCommand('copy');
      document.body.removeChild(field);
      return copied;
    }

    buttons.forEach(function (button) {
      button.addEventListener('click', function () {
        var code = button.getAttribute('data-copy-code') || '';
        var label = button.querySelector('[data-copy-label]');
        var result = navigator.clipboard && window.isSecureContext
          ? navigator.clipboard.writeText(code).then(function () { return true; })
          : Promise.resolve(fallbackCopy(code));

        result.then(function (copied) {
          if (!copied) return;
          button.setAttribute('data-copied', 'true');
          if (label) label.textContent = copiedLabel;
          window.setTimeout(function () {
            button.setAttribute('data-copied', 'false');
            if (label) label.textContent = copyLabel;
          }, 1800);
        });
      });
    });
  })();
</script>
@endsection

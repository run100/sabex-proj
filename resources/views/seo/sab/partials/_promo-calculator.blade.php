@php
  $wwwOrigin = rtrim(\App\Support\SabHost::origin('www'), '/');
  $onWwwHost = request()->getHost() === \App\Support\SabHost::host('www');
  $englishPrefix = str_starts_with((string) ($urlPrefix ?? ''), '/seo/sab/preview') ? '/seo/sab/preview' : '';
  $promoNewsPath = $englishPrefix.'/news/steal-a-brainrot-2-release-date-summer-2027-update-no-wipe';
  $promoNewsHref = ($onWwwHost ? '' : $wwwOrigin).$promoNewsPath;
@endphp
<div class="sab-calc-promo" role="note" data-sab-calc-promo>
  <div class="sab-calc-promo-inner">
    <span>News: Sammy confirms Steal a Brainrot 2 is a Summer 2027 update with no data wipe</span>
    <a href="{{ $promoNewsHref }}">
      Read Update <span aria-hidden="true">→</span>
    </a>
  </div>
  <button type="button" class="sab-calc-promo-close" aria-label="Close" data-sab-calc-promo-close>
    <svg viewBox="0 0 20 20" width="16" height="16" aria-hidden="true">
      <path d="M6 6l8 8M14 6l-8 8" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/>
    </svg>
  </button>
</div>
<script>
(function(){
  var k='sab_sab2_news_promo_closed',el=document.querySelector('[data-sab-calc-promo]');
  if(!el)return;
  if(sessionStorage.getItem(k)){el.remove();return;}
  el.querySelector('[data-sab-calc-promo-close]').addEventListener('click',function(){
    el.remove();sessionStorage.setItem(k,'1');
  });
})();
</script>

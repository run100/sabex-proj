@php
  $fusionCards = $fusionsGuide ?? [];
@endphp

@if(!empty($fusionCards))
<section class="sab-wiki-panel" id="fusion-machines">
  <h2>Confirmed Fusion &amp; Crafting Systems</h2>
  <p>Only Brainrots whose stored obtain method mentions a fuse, fusion, or crafting system appear in the searchable table below. Check each item page for its latest exist count, income, and community trade value before combining rare copies.</p>
  <div class="sab-wiki-definition-grid">
    @foreach($fusionCards as $card)
    <div class="sab-wiki-definition">
      <strong>{{ $card['name'] }}</strong>
      <p style="font-size:12px;opacity:.75;margin:2px 0 6px;">{{ $card['kind'] }}</p>
      <p>{{ $card['desc'] }}</p>
    </div>
    @endforeach
  </div>
  <div class="sab-wiki-tools" style="margin-top:14px;">
    <a class="sab-wiki-tool" href="{{ $calculatorHref }}">Compare Fusion Trade Value</a>
    <a class="sab-wiki-tool" href="{{ $urlPrefix }}/wiki/mutations">Mutations Multipliers</a>
    <a class="sab-wiki-tool" href="{{ $valueListHref }}">SAB Values List</a>
  </div>
</section>
@endif

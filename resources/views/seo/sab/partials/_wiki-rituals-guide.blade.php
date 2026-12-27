@php
  $ritualCards = $ritualsGuide ?? [];
@endphp

@if(!empty($ritualCards))
<section class="sab-wiki-panel" id="rituals-overview">
  <h2>Ritual Routes Overview</h2>
  <p>Browse published Brainrots with a confirmed ritual obtain method below. Check each item page for its latest rarity, base income, exist count, and community trade value.</p>
  <div class="sab-wiki-definition-grid">
    @foreach($ritualCards as $card)
    <div class="sab-wiki-definition">
      <strong>{{ $card['name'] }}</strong>
      <p style="font-size:12px;opacity:.75;margin:2px 0 6px;">{{ $card['kind'] }}</p>
      <p>{{ $card['desc'] }}</p>
    </div>
    @endforeach
  </div>
  <div class="sab-wiki-tools" style="margin-top:14px;">
    <a class="sab-wiki-tool" href="{{ $urlPrefix }}/wiki/admin-abuse">Admin Abuse Schedule</a>
    <a class="sab-wiki-tool" href="{{ $urlPrefix }}/wiki/traits">Traits Multipliers</a>
    <a class="sab-wiki-tool" href="{{ $calculatorHref }}">Open Trading Calculator</a>
  </div>
</section>
@endif

@php
  $lbCards = $luckyBlocksGuide ?? [];
@endphp

@if(!empty($lbCards))
<section class="sab-wiki-panel" id="lucky-blocks-overview">
  <h2>Lucky Block Overview</h2>
  <p>Only Lucky Block containers and Brainrots with a confirmed Lucky Block obtain path appear in the searchable table below. Missing drop chances are never guessed.</p>
  <div class="sab-wiki-definition-grid">
    @foreach($lbCards as $card)
    <div class="sab-wiki-definition">
      <strong>{{ $card['name'] }}</strong>
      <p style="font-size:12px;opacity:.75;margin:2px 0 6px;">{{ $card['kind'] }}</p>
      <p>{{ $card['desc'] }}</p>
    </div>
    @endforeach
  </div>
  <div class="sab-wiki-tools" style="margin-top:14px;">
    <a class="sab-wiki-tool" href="{{ $valueListHref }}">SAB Values List</a>
    <a class="sab-wiki-tool" href="{{ $calculatorHref }}">Open Trading Calculator</a>
    <a class="sab-wiki-tool" href="{{ $urlPrefix }}/wiki/mutations">Mutations Multipliers</a>
  </div>
</section>
@endif

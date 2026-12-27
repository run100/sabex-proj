@php
  $mutationRows = $mutationsGuide['rows'] ?? [];
@endphp

<section class="sab-wiki-panel" id="mutation-formula">
  <h2>Effective Income Formula</h2>
  <p>In Steal a Brainrot, mutations scale your base cash per second alongside additive trait multipliers:</p>
  <p style="font-family: ui-monospace, SFMono-Regular, Menlo, monospace; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.12); border-radius: 10px; padding: 12px 14px; overflow-x: auto;">
    Effective Income = (Base Income &times; Mutation Multiplier) + &Sigma;(Base Income &times; Trait Multipliers)
  </p>
  <p><strong>Trade Value Multiplier</strong> reflects community market premiums rather than raw income alone, so scarce event mutations (such as Bloodrot or Rainbow) can trade higher than their income rate suggests. Test exact offers in the <a href="{{ $calculatorHref }}">SAB Trading Calculator</a>.</p>
</section>

<section class="sab-wiki-catalog" id="mutations-table" aria-labelledby="mutations-table-title">
  <div class="sab-wiki-section-head">
    <div>
      <h2 id="mutations-table-title">All {{ count($mutationRows) }} Mutations — Income vs Trade Value Multipliers</h2>
      <p class="sab-wiki-section-desc">Synced from calculator metadata ({{ $mutationsGuide['syncedLabel'] ?? 'Unknown' }}). Compare both multiplier columns before trading mutated Brainrots.</p>
    </div>
  </div>
  <div class="sab-wiki-table-wrap">
    <table class="sab-wiki-table">
      <thead>
        <tr>
          <th>Mutation</th>
          <th>Income Mult.</th>
          <th>Trade Value Mult.</th>
          <th>Notes</th>
        </tr>
      </thead>
      <tbody>
        @foreach($mutationRows as $row)
        <tr id="mutation-{{ $row['slug'] }}">
          <td data-label="Mutation">
            <span style="display:inline-flex;align-items:center;gap:10px;">
              @if(!empty($row['image']))
              <img src="{{ $row['image'] }}" alt="{{ $row['name'] }} mutation icon" width="28" height="28" loading="lazy" style="width:28px;height:28px;object-fit:contain;border-radius:6px;flex:0 0 28px;">
              @endif
              <strong>{{ $row['name'] }}</strong>
            </span>
          </td>
          <td data-label="Income Mult."><strong>{{ $row['incomeMultiplierLabel'] }}</strong></td>
          <td data-label="Trade Value Mult.">{{ $row['valueMultiplierLabel'] }}</td>
          <td data-label="Notes">{{ $row['note'] }}</td>
        </tr>
        @endforeach
      </tbody>
    </table>
  </div>
  <div class="sab-wiki-tools" style="margin-top:16px;">
    <a class="sab-wiki-tool" href="{{ $calculatorHref }}">Open Trading Calculator</a>
    <a class="sab-wiki-tool" href="{{ $urlPrefix }}/wiki/traits">Browse Traits List</a>
    <a class="sab-wiki-tool" href="{{ $valueListHref }}">Check SAB Values</a>
  </div>
</section>

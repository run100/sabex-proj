@php
  $valueTiers = $tierListGuide['valueTiers'] ?? [];
  $incomeTiers = $tierListGuide['incomeTiers'] ?? [];
@endphp

<nav class="sab-wiki-panel" aria-label="Tier list jump links">
  <p class="sab-wiki-nav-title">Jump to Tier Track</p>
  <div class="sab-wiki-tools">
    <a class="sab-wiki-tool" href="#trading-value-tier-list">1. Trading Value Tier List (Robux)</a>
    <a class="sab-wiki-tool" href="#base-income-tier-list">2. Base Income Tier List ($/s)</a>
    <a class="sab-wiki-tool" href="{{ $valueListHref }}">Full SAB Values List</a>
    <a class="sab-wiki-tool" href="{{ $calculatorHref }}">SAB Trading Calculator</a>
    <a class="sab-wiki-tool" href="{{ $existCountHref }}">SAB Exist Count List</a>
  </div>
</nav>

<section class="sab-wiki-panel" id="trading-value-tier-list">
  <h2>1. Steal a Brainrot Trading Value Tier List (S+ to C)</h2>
  <p>Ranked by live community Robux trade value, demand, and supply scarcity. High-tier collectibles with locked or serialized supply often hold S+ or S value even when newer machines release higher cash-per-second units.</p>

  @foreach($valueTiers as $tier)
  <div id="value-tier-{{ strtolower(str_replace('+', '-plus', $tier['tier'])) }}" style="margin-top:1.25rem;border:1px solid rgba(255,255,255,0.12);border-radius:0.75rem;background:rgba(15,23,42,0.72);overflow:hidden;">
    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:0.5rem;padding:0.75rem 1rem;background:rgba(255,255,255,0.04);border-bottom:1px solid rgba(255,255,255,0.1);">
      <div style="display:flex;align-items:center;gap:0.65rem;">
        <span style="display:inline-flex;align-items:center;justify-content:center;min-width:2.5rem;padding:0.2rem 0.6rem;border-radius:0.5rem;font-weight:900;font-size:0.9rem;background:{{ $tier['bg'] }};color:{{ $tier['fg'] }};border:1px solid {{ $tier['border'] }};">{{ $tier['tier'] }}</span>
        <h3 style="margin:0;font-size:1rem;font-weight:800;color:#f1f5f9;">{{ $tier['label'] }}</h3>
      </div>
      <span style="font-size:0.75rem;color:#94a3b8;">{{ $tier['criteria'] }} · {{ number_format($tier['totalCount']) }} Brainrots</span>
    </div>
    @if(!empty($tier['rows']))
    <div style="overflow-x:auto;">
      <table style="width:100%;border-collapse:collapse;font-size:0.85rem;text-align:left;">
        <thead style="color:#94a3b8;border-bottom:1px solid rgba(255,255,255,0.08);">
          <tr>
            <th style="padding:0.55rem 0.85rem;">Brainrot</th>
            <th style="padding:0.55rem 0.85rem;white-space:nowrap;">Rarity</th>
            <th style="padding:0.55rem 0.85rem;white-space:nowrap;">Trade Value</th>
            <th style="padding:0.55rem 0.85rem;white-space:nowrap;">Base Income</th>
            <th style="padding:0.55rem 0.85rem;white-space:nowrap;">Demand / Exist</th>
          </tr>
        </thead>
        <tbody>
          @foreach($tier['rows'] as $row)
          <tr style="border-bottom:1px solid rgba(255,255,255,0.05);">
            <td style="padding:0.55rem 0.85rem;font-weight:700;">
              <a href="{{ $row['productUrl'] }}" class="text-cyan-300 hover:text-cyan-200">{{ $row['name'] }}</a>
            </td>
            <td style="padding:0.55rem 0.85rem;color:#cbd5e1;white-space:nowrap;">{{ $row['rarityLabel'] }}</td>
            <td style="padding:0.55rem 0.85rem;color:#c084fc;font-weight:700;white-space:nowrap;">{{ number_format((float) $row['tradeValue']) }} ROBUX</td>
            <td style="padding:0.55rem 0.85rem;color:#34d399;white-space:nowrap;">{{ $row['incomeLabel'] }}</td>
            <td style="padding:0.55rem 0.85rem;color:#94a3b8;white-space:nowrap;">
              {{ $row['demandLabel'] ?: '—' }}@if(($row['existCountLabel'] ?? '-') !== '-') · {{ $row['existCountLabel'] }} exist @endif
            </td>
          </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    @else
    <p style="padding:0.85rem 1rem;margin:0;font-size:0.85rem;color:#94a3b8;">No priced Brainrots currently sit in this bracket.</p>
    @endif
  </div>
  @endforeach
</section>

<section class="sab-wiki-panel" id="base-income-tier-list">
  <h2>2. Steal a Brainrot Base Income ($/s) Tier List (S+ to C)</h2>
  <p>Ranked strictly by verified base cash generation per second ($/s) for base building and Rebirth cash grinding. Applying <a href="{{ rtrim($urlPrefix ?? '', '/') }}/wiki/mutations" class="text-cyan-300 underline">Mutations (up to 14x)</a> and <a href="{{ rtrim($urlPrefix ?? '', '/') }}/wiki/traits" class="text-cyan-300 underline">Traits</a> scales these baseline rates higher.</p>

  @foreach($incomeTiers as $tier)
  <div id="income-tier-{{ strtolower(str_replace('+', '-plus', $tier['tier'])) }}" style="margin-top:1.25rem;border:1px solid rgba(255,255,255,0.12);border-radius:0.75rem;background:rgba(15,23,42,0.72);overflow:hidden;">
    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:0.5rem;padding:0.75rem 1rem;background:rgba(255,255,255,0.04);border-bottom:1px solid rgba(255,255,255,0.1);">
      <div style="display:flex;align-items:center;gap:0.65rem;">
        <span style="display:inline-flex;align-items:center;justify-content:center;min-width:2.5rem;padding:0.2rem 0.6rem;border-radius:0.5rem;font-weight:900;font-size:0.9rem;background:{{ $tier['bg'] }};color:{{ $tier['fg'] }};border:1px solid {{ $tier['border'] }};">{{ $tier['tier'] }}</span>
        <h3 style="margin:0;font-size:1rem;font-weight:800;color:#f1f5f9;">{{ $tier['label'] }}</h3>
      </div>
      <span style="font-size:0.75rem;color:#94a3b8;">{{ $tier['criteria'] }} · {{ number_format($tier['totalCount']) }} Brainrots</span>
    </div>
    @if(!empty($tier['rows']))
    <div style="overflow-x:auto;">
      <table style="width:100%;border-collapse:collapse;font-size:0.85rem;text-align:left;">
        <thead style="color:#94a3b8;border-bottom:1px solid rgba(255,255,255,0.08);">
          <tr>
            <th style="padding:0.55rem 0.85rem;">Brainrot</th>
            <th style="padding:0.55rem 0.85rem;white-space:nowrap;">Rarity</th>
            <th style="padding:0.55rem 0.85rem;white-space:nowrap;">Base Income</th>
            <th style="padding:0.55rem 0.85rem;white-space:nowrap;">Base Cost</th>
            <th style="padding:0.55rem 0.85rem;white-space:nowrap;">Trade Value</th>
          </tr>
        </thead>
        <tbody>
          @foreach($tier['rows'] as $row)
          <tr style="border-bottom:1px solid rgba(255,255,255,0.05);">
            <td style="padding:0.55rem 0.85rem;font-weight:700;">
              <a href="{{ $row['productUrl'] }}" class="text-cyan-300 hover:text-cyan-200">{{ $row['name'] }}</a>
            </td>
            <td style="padding:0.55rem 0.85rem;color:#cbd5e1;white-space:nowrap;">{{ $row['rarityLabel'] }}</td>
            <td style="padding:0.55rem 0.85rem;color:#34d399;font-weight:700;white-space:nowrap;">{{ $row['incomeLabel'] }}</td>
            <td style="padding:0.55rem 0.85rem;color:#cbd5e1;white-space:nowrap;">{{ $row['costLabel'] }}</td>
            <td style="padding:0.55rem 0.85rem;color:#c084fc;white-space:nowrap;">{{ ($row['tradeValueLabel'] ?? '-') !== '-' ? $row['tradeValueLabel'].' ROBUX' : 'Pending' }}</td>
          </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    @else
    <p style="padding:0.85rem 1rem;margin:0;font-size:0.85rem;color:#94a3b8;">No Brainrots currently sit in this income bracket.</p>
    @endif
  </div>
  @endforeach
</section>

@php
  $traitRows = $traitsGuide['rows'] ?? [];
@endphp

<section class="sab-wiki-panel" id="traits-overview">
  <h2>How Traits Stack in Steal a Brainrot</h2>
  <p>A Brainrot holds one mutation tier, while multiple event traits can stack on the same copy. Compare both the <strong>in-game income multiplier</strong> and the <strong>calculator trade value multiplier</strong> across all {{ number_format((int) ($traitsGuide['total'] ?? count($traitRows))) }} tracked traits below (synced {{ $traitsGuide['syncedLabel'] ?? 'Unknown' }}). Top tracked income bonus: <strong>{{ $traitsGuide['maxIncomeLabel'] ?? '—' }}</strong>; highest value multiplier: <strong>{{ $traitsGuide['maxValueLabel'] ?? '—' }}</strong>.</p>
  <div class="sab-wiki-tools">
    <a class="sab-wiki-tool" href="{{ $calculatorHref }}">Compare in Calculator</a>
    <a class="sab-wiki-tool" href="{{ $urlPrefix }}/wiki/mutations">View Mutations List</a>
  </div>
</section>

<section class="sab-wiki-catalog" id="traits-table" aria-labelledby="traits-table-title">
  <div class="sab-wiki-section-head">
    <div>
      <h2 id="traits-table-title">All {{ number_format(count($traitRows)) }} Tracked Traits</h2>
      <p class="sab-wiki-section-desc">Filter by trait name or sort by income multiplier vs trade value multiplier.</p>
    </div>
  </div>
  <div class="sab-wiki-controls">
    <label>
      <span class="sr-only">Search traits</span>
      <input class="sab-wiki-search" type="search" placeholder="Search trait name…" autocomplete="off" data-trait-search>
    </label>
    <label>
      <span class="sr-only">Sort traits</span>
      <select class="sab-wiki-sort" data-trait-sort>
        <option value="income-desc" selected>Income Mult. ↓</option>
        <option value="value-desc">Trade Value Mult. ↓</option>
        <option value="name-asc">Name A–Z</option>
      </select>
    </label>
    <div class="sab-wiki-result" aria-live="polite" data-trait-count>{{ number_format(count($traitRows)) }} traits shown</div>
  </div>
  <div class="sab-wiki-table-wrap">
    <table class="sab-wiki-table">
      <thead>
        <tr>
          <th>Trait</th>
          <th>Income Mult.</th>
          <th>Trade Value Mult.</th>
        </tr>
      </thead>
      <tbody data-trait-tbody>
        @foreach($traitRows as $row)
        <tr id="trait-{{ $row['slug'] }}" data-trait-name="{{ strtolower($row['name']) }}" data-trait-income="{{ $row['incomeMultiplier'] }}" data-trait-value="{{ $row['valueMultiplier'] }}">
          <td data-label="Trait">
            <span style="display:inline-flex;align-items:center;gap:10px;">
              @if(!empty($row['image']))
              <img src="{{ $row['image'] }}" alt="{{ $row['name'] }} trait icon" width="28" height="28" loading="lazy" style="width:28px;height:28px;object-fit:contain;border-radius:6px;flex:0 0 28px;">
              @endif
              <strong>{{ $row['name'] }}</strong>
            </span>
          </td>
          <td data-label="Income Mult."><strong>{{ $row['incomeMultiplierLabel'] }}</strong></td>
          <td data-label="Trade Value Mult.">{{ $row['valueMultiplierLabel'] }}</td>
        </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</section>

<script>
(function () {
  var q = document.querySelector('[data-trait-search]');
  var s = document.querySelector('[data-trait-sort]');
  var body = document.querySelector('[data-trait-tbody]');
  var count = document.querySelector('[data-trait-count]');
  if (!body || !q || !s) return;
  var rows = Array.prototype.slice.call(body.querySelectorAll('tr'));
  function apply() {
    var term = (q.value || '').trim().toLowerCase();
    var mode = s.value || 'income-desc';
    var visible = rows.filter(function (r) {
      var ok = !term || (r.getAttribute('data-trait-name') || '').indexOf(term) !== -1;
      r.hidden = !ok;
      return ok;
    });
    visible.sort(function (a, b) {
      if (mode === 'name-asc') return (a.getAttribute('data-trait-name') || '').localeCompare(b.getAttribute('data-trait-name') || '');
      if (mode === 'value-desc') return parseFloat(b.getAttribute('data-trait-value') || '0') - parseFloat(a.getAttribute('data-trait-value') || '0');
      return parseFloat(b.getAttribute('data-trait-income') || '0') - parseFloat(a.getAttribute('data-trait-income') || '0');
    });
    visible.forEach(function (r) { body.appendChild(r); });
    if (count) count.textContent = visible.length + (visible.length === 1 ? ' trait shown' : ' traits shown');
  }
  q.addEventListener('input', apply);
  s.addEventListener('change', apply);
})();
</script>

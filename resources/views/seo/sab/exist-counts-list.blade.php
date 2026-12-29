@extends('seo.sab.layout')

@once
@push('head')
<link rel="stylesheet" href="/static/css/sab-lists.css?v={{ filemtime(public_path('static/css/sab-lists.css')) }}" />
@endpush
@endonce

@section('content')
@php
  $rarityClassFor = function (?string $rarity): string {
    $rarityKey = \App\Services\Seo\SabRenderService::canonicalRarityKey($rarity);

    return match ($rarityKey) {
      'common'       => 'brainrot-rarity-common',
      'rare'         => 'brainrot-rarity-rare',
      'epic'         => 'brainrot-rarity-epic',
      'legendary'    => 'brainrot-rarity-legendary',
      'mythic'       => 'brainrot-rarity-mythic',
      'brainrot god' => 'brainrot-rarity-brainrot-god',
      'secret'       => 'brainrot-rarity-secret',
      'og'           => 'brainrot-rarity-og',
      default        => 'brainrot-rarity-default',
    };
  };
  $listRows = $listRows ?? [];
  $listPerPage = (int) ($listPerPage ?? \App\Services\Seo\SabRenderService::EXIST_COUNTS_LIST_PER_PAGE);
  $ssrRows = array_slice($listRows, 0, $listPerPage);
  $totalTrackedCount = (int) ($listStatTotal ?? ($rarityTagCounts[''] ?? count($listRows)));
@endphp

<header class="-mx-4 overflow-x-auto px-4 py-5 border-b border-white/10">
  <div class="flex flex-wrap items-center gap-2">
    <h1 class="text-xl font-black tracking-tight text-slate-100 md:text-3xl">
      {{ $t['exist_counts_list_h1_prefix'] }} <span class="text-cyan-400">{{ $t['exist_counts_list_h1_cyan'] }}</span>
    </h1>
    <span class="inline-flex items-center rounded-full border border-cyan-500/30 bg-cyan-500/10 px-2.5 py-0.5 text-xs font-semibold text-cyan-300">{{ $t['exist_counts_list_month_badge'] ?? '' }}</span>
  </div>
  <p class="mt-4 max-w-3xl text-base md:text-lg text-slate-300 leading-8">{{ $t['exist_counts_list_intro'] }}</p>
</header>


<section id="list" class="mb-16 mt-8 scroll-mt-20">
  <h2 class="sr-only">{{ $t['exist_counts_list_table_h2'] }}</h2>

  @php
    $relatedEnglishPrefix = $productUrlPrefix
      ?? (str_starts_with((string) ($urlPrefix ?? ''), '/seo/sab/preview') ? '/seo/sab/preview' : '');
    $relatedPrefix = rtrim((string) ($urlPrefix ?? ''), '/');
    $relatedEnglish = rtrim((string) $relatedEnglishPrefix, '/');
    $toolChips = [
      [
        'href' => $relatedPrefix === '' ? '/' : $relatedPrefix,
        'label' => 'Live Tracker',
      ],
      [
        'href' => $relatedPrefix . '/' . \App\Services\Seo\SabRenderService::PAGE_TRADING_CALCULATOR,
        'label' => $t['exist_counts_list_tool_calculator'] ?? 'Calculator',
      ],
      [
        'href' => $relatedPrefix . '/' . \App\Services\Seo\SabRenderService::PAGE_VALUE_LIST,
        'label' => $t['exist_counts_list_tool_value_list'] ?? 'Value List',
      ],
      [
        'href' => $relatedPrefix . '/' . \App\Services\Seo\SabRenderService::PAGE_CODES,
        'label' => $t['exist_counts_list_tool_codes'] ?? 'Codes',
      ],
      [
        'href' => $relatedEnglish . '/' . \App\Services\Seo\SabRenderService::PAGE_EXIST_COUNT_GALLERY,
        'label' => $t['exist_counts_list_tool_gallery'] ?? 'Gallery',
      ],
    ];
  @endphp
  <div class="mb-3 mt-4">
    <nav class="ecl-tool-chips" aria-label="{{ $t['exist_counts_list_tools_label'] ?? 'Tools' }}">
      @foreach($toolChips as $tool)
      <a class="ecl-tool-chip" href="{{ $tool['href'] }}">{{ $tool['label'] }}</a>
      @endforeach
    </nav>
    <div style="display:flex;align-items:center;background:#1e293b;border:2px solid rgb(6,182,212);border-radius:0.75rem;overflow:hidden;width:100%;max-width:520px;">
      <span style="display:flex;align-items:center;padding-left:1rem;color:rgb(34,211,238);flex-shrink:0;pointer-events:none;">
        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
          <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/>
        </svg>
      </span>
      <input id="brainrot-search" type="search"
             placeholder="{{ $t['search_placeholder'] }}"
             style="flex:1;background:transparent;padding:0.75rem 0.625rem;font-size:1rem;color:#f1f5f9;border:none;outline:none;min-width:0;-webkit-box-shadow:0 0 0 100px #1e293b inset;color-scheme:dark;caret-color:#f1f5f9;" />
    </div>
    <p id="brainrot-search-count" class="text-xs text-slate-500 mt-1.5"></p>
  </div>

  <div id="rarity-tags" class="flex flex-wrap mb-4">
    @foreach(($rarityTags ?? []) as $tagVal => $tagLabel)
    @php
      $tagRarityClass = $tagVal === '' ? 'rarity-filter-btn-all' : $rarityClassFor($tagVal);
    @endphp
    <button data-tag="{{ $tagVal }}"
            data-active="{{ $tagVal === '' ? 'true' : 'false' }}"
            class="tag-btn rarity-filter-btn {{ $tagRarityClass }} text-xs font-bold transition-colors">
      {{ $tagLabel }} <span class="rarity-filter-count">({{ $rarityTagCounts[$tagVal] ?? 0 }})</span>
    </button>
    @endforeach
  </div>


  <div class="sab-home-list-card sab-list-page-card rounded-xl border border-white/10 bg-slate-900 shadow-sm shadow-black/20 overflow-hidden">
    <div class="sab-table-scroll-wrap overflow-x-auto">
    <table class="sab-home-table w-full text-xs sm:text-sm">
      <caption class="sr-only">{{ $t['exist_counts_list_table_caption'] }}</caption>
      <thead class="bg-white/[0.03]">
        <tr>
          <th class="sab-col-brainrot pl-2.5 pr-2.5 py-2 sm:px-4 sm:py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider">{{ $t['col_brainrot'] }}</th>
          <th class="sab-col-rarity px-2 py-2 sm:px-4 sm:py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider">{{ $t['col_rarity'] }}</th>
          <th class="sab-col-count px-2 py-2 sm:px-4 sm:py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider">
            <button type="button" class="sab-sort-btn" data-sort-key="exist" aria-sort="none">
              <span class="sab-sort-label">Exist<br>Count</span>
              <span class="sab-sort-indicator" aria-hidden="true">↕</span>
            </button>
          </th>
          <th class="sab-col-mut px-2 py-2 sm:px-4 sm:py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider leading-tight"><span class="sab-col-mut-header-short">{{ $t['col_mutations_traits_short'] ?? 'M/T' }}</span><span class="sab-col-mut-header-full">{!! $t['col_mutations_traits'] ?? 'Mutations<br>Traits' !!}</span></th>
          <th class="px-2 py-2 sm:px-4 sm:py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider sab-col-signal">{{ $t['col_signal'] }}</th>
        </tr>
      </thead>
      <tbody id="brainrot-list">
        @foreach($ssrRows as $row)
          @include('seo.sab.partials._exist-counts-list-row', [
            'row' => $row,
            'productUrlPrefix' => $productUrlPrefix ?? '',
            'index' => $loop->index,
          ])
        @endforeach
      </tbody>
    </table>
    </div>
    <div class="sab-list-table-footer border-t border-white/10 bg-white/[0.02] px-3 py-3 sm:px-4">
      <div id="brainrot-search-empty" class="hidden text-center text-sm" aria-live="polite">
        <p class="font-semibold text-slate-100">{{ $t['search_empty_title'] ?? $t['search_empty'] }}</p>
        <p class="mt-1 text-slate-400">
          {{ $t['search_empty_body'] ?? 'Try another Brainrot name, rarity, or count.' }}
        </p>
      </div>
      <div id="brainrot-pagination-wrap">
        <nav id="brainrot-pagination" class="sab-ecl-pagination" aria-label="Pagination"></nav>
        <p id="brainrot-page-info" class="sab-ecl-page-info" aria-live="polite"></p>
      </div>
    </div>
  </div>

  <p class="text-xs text-slate-500 mt-3">{{ $t['exist_counts_list_updated'] }}</p>
</section>

<section id="faq" class="mb-16 scroll-mt-20">
  <h2 class="text-xl font-black text-slate-100 mb-4">{{ $t['exist_counts_list_faq_h2'] ?? 'Frequently Asked Questions About Steal a Brainrot Exist Count' }}</h2>
  <div class="grid gap-4 md:grid-cols-2">
    @foreach($existCountsListFaqItems ?? [] as $faqItem)
      <article class="rounded-lg border border-white/10 bg-slate-900/60 p-4">
        <h3 class="font-bold text-slate-100">{{ $faqItem['question'] }}</h3>
        <p class="text-slate-400 text-sm mt-2 leading-relaxed">{!! $faqItem['answer'] !!}</p>
      </article>
    @endforeach
  </div>
</section>
@endsection

@section('scripts')
<script>
  (() => {
    const PER_PAGE = {{ (int) $listPerPage }};
    const PRODUCT_PREFIX = {!! json_encode($productUrlPrefix ?? '', JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!};
    var DATA_URL = {!! json_encode($existCountsDataUrl ?? '', JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!};
    let ALL_ROWS = {!! !empty($existCountsDataUrl) ? '[]' : json_encode($ssrRows ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!};
    const INITIAL_TOTAL = {{ $totalTrackedCount }};
    const input = document.getElementById('brainrot-search');
    const tbody = document.getElementById('brainrot-list');
    const count = document.getElementById('brainrot-search-count');
    const empty = document.getElementById('brainrot-search-empty');
    const pagWrap = document.getElementById('brainrot-pagination-wrap');
    const pagNav = document.getElementById('brainrot-pagination');
    const pageInfo = document.getElementById('brainrot-page-info');
    const tagBtns = Array.from(document.querySelectorAll('#rarity-tags .tag-btn'));
    const sortBtns = Array.from(document.querySelectorAll('[data-sort-key]'));
    const showingAllTpl = {!! json_encode($t['search_showing_all']) !!};
    const showingFiltered = {!! json_encode($t['search_showing_filtered']) !!};
    const pageInfoTpl = {!! json_encode($t['exist_counts_list_page_info'] ?? '{start}–{end} of {total}') !!};
    const prevLabel = {!! json_encode($t['exist_counts_list_page_prev'] ?? 'Prev') !!};
    const nextLabel = {!! json_encode($t['exist_counts_list_page_next'] ?? 'Next') !!};
    let total = ALL_ROWS.length > 0 ? ALL_ROWS.length : INITIAL_TOTAL;
    let showingAll = showingAllTpl.replace('{total}', total);
    const normalize = v => String(v || '').toLowerCase().replace(/\s+/g, ' ').trim();
    const esc = s => String(s ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
    const slugify = s => normalize(s).replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
    const imgAttrs = idx => idx === 0
      ? 'fetchpriority="high" decoding="async"'
      : (idx < 6 ? 'decoding="async"' : 'loading="lazy" decoding="async"');

    const rarityClass = key => ({
      common: 'brainrot-rarity-common',
      rare: 'brainrot-rarity-rare',
      epic: 'brainrot-rarity-epic',
      legendary: 'brainrot-rarity-legendary',
      mythic: 'brainrot-rarity-mythic',
      'brainrot god': 'brainrot-rarity-brainrot-god',
      secret: 'brainrot-rarity-secret',
      og: 'brainrot-rarity-og',
    }[key] || 'brainrot-rarity-default');

    const sigTone = key => key === 'very_high'
      ? 'brainrot-signal-high'
      : (key === 'medium' ? 'brainrot-signal-medium' : 'brainrot-signal-low');

    let activeTag = '';
    let activeSort = { key: '', direction: '' };
    let currentPage = 1;
    let workingRows = ALL_ROWS.slice();
    let dataLoaded = !DATA_URL;
    let loadPromise = null;
    let searchTimer = null;

    tbody?.addEventListener('click', event => {
      if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
      }
      if (event.target.closest('a, button, input, select, textarea')) {
        return;
      }
      const row = event.target.closest('tr[data-row-href]');
      if (row && row.dataset.rowHref) {
        window.location.href = row.dataset.rowHref;
      }
    });

    const mutChip = (label, countValue, href, kind) => {
      if (!label) return '';
      const countHtml = countValue != null ? `<span class="sab-mut-chip-count">${esc(countValue)}</span>` : '';
      const inner = `<span class="sab-mut-chip-label sab-mut-chip-label-${kind}" aria-hidden="true"></span>${countHtml}`;
      if (href) {
        return `<a href="${esc(href)}" title="${esc(label)}" class="sab-mut-chip">${inner}</a>`;
      }
      return `<span class="sab-mut-chip" title="${esc(label)}">${inner}</span>`;
    };

    const mutDesktop = (label, countValue, href) => {
      if (!label) return '<span class="sab-ecl-muted">—</span>';
      const countHtml = countValue != null ? `<span class="sab-mut-count">${esc(countValue)}</span>` : '';
      const body = `<span class="sab-mut-name sab-ecl-mut-name">${esc(label)}</span>${countHtml}`;
      if (href) {
        return `<a href="${esc(href)}" class="sab-ecl-mut-row group">${body}</a>`;
      }
      return `<span class="sab-ecl-mut-row">${body}</span>`;
    };

    const rowHtml = (row, idx) => {
      const badge = rarityClass(row.r || '');
      const canOpen = !!row.link && !!row.s;
      const href = canOpen ? `${PRODUCT_PREFIX}/products/${row.s}` : '';
      const mutHref = canOpen && row.mn ? `${href}#mutation-${slugify(row.mn)}` : '';
      const traitHref = canOpen && row.tn ? `${href}#trait-${slugify(row.tn)}` : '';
      const clickable = canOpen ? ' is-clickable' : '';
      const rowHrefAttr = canOpen ? ` data-row-href="${esc(href)}"` : '';
      const thumb = row.img
        ? `<img src="${esc(row.img)}" alt="${esc(row.n)}" width="64" height="64" class="sab-brainrot-thumb sab-ecl-thumb" ${imgAttrs(idx)} />`
        : '<div class="sab-brainrot-thumb sab-ecl-thumb"></div>';
      const nameBlock = row.rl
        ? `<div class="sab-brainrot-mobile-meta brainrot-title-line"><span class="sab-brainrot-name">${esc(row.n)}</span><span class="brainrot-rarity-pill brainrot-inline-rarity ${badge}">${esc(row.rl)}</span></div><div class="sab-brainrot-name-only sab-brainrot-name">${esc(row.n)}</div>`
        : `<div class="sab-brainrot-name">${esc(row.n)}</div>`;
      const linkOpen = canOpen ? `<a href="${esc(href)}" class="sab-brainrot-link sab-ecl-link">` : '<div class="sab-brainrot-link sab-ecl-link">';
      const linkClose = canOpen ? '</a>' : '</div>';
      const rarityCell = row.rl
        ? `<span class="brainrot-rarity-pill brainrot-table-rarity ${badge}">${esc(row.rl)}</span>`
        : '<span class="sab-ecl-muted">—</span>';
      let countCell = '<div class="sab-exist-count-main sab-ecl-muted">—</div>';
      if (row.k === 'known') {
        countCell = `<div class="sab-exist-count-main">${esc(row.ecs)}</div>`;
      } else if (row.k === 'estimated') {
        countCell = `<div class="sab-exist-count-main sab-ecl-est">${esc(row.ecs)}</div><div class="sab-ecl-guess" title="${esc(row.n)} exist count ${esc(row.ecs)}" aria-label="${esc(row.n)} exist count ${esc(row.ecs)}">~</div>`;
      }
      let mutCell = '<span class="sab-ecl-muted">—</span>';
      if (row.mn || row.tn) {
        const chips = `${mutChip(row.mn, row.mc, mutHref, 'm')}${mutChip(row.tn, row.tc, traitHref, 't')}`;
        const second = row.tn ? `<div class="sab-ecl-mut-second">${mutDesktop(row.tn, row.tc, traitHref)}</div>` : '';
        mutCell = `<div class="sab-mut-chips">${chips}</div><div class="sab-mut-desktop"><div>${mutDesktop(row.mn, row.mc, mutHref)}</div>${second}</div>`;
      }
      const signalCell = row.ss
        ? `<span class="brainrot-signal ${sigTone(row.sk)}" data-signal-symbol="${esc(row.ss)}" aria-hidden="true"></span>`
        : '<span class="sab-ecl-muted">—</span>';
      const sortExist = row.e == null ? '' : row.e;

      return `<tr class="sab-rarity-row ${badge}${clickable}" data-search="${esc(row.q || '')}" data-rarity="${esc(row.r || '')}" data-sort-exist="${esc(sortExist)}" data-sort-tier="${esc(row.tier ?? 2)}"${rowHrefAttr}><td class="sab-col-brainrot sab-ecl-td">${linkOpen}${thumb}<div class="sab-ecl-name-wrap">${nameBlock}</div>${linkClose}</td><td class="sab-col-rarity sab-ecl-td">${rarityCell}</td><td class="sab-col-count sab-count-cell sab-ecl-td sab-ecl-count">${countCell}</td><td class="sab-col-mut sab-mut-cell sab-ecl-td sab-ecl-count">${mutCell}</td><td class="sab-col-signal sab-ecl-td">${signalCell}</td></tr>`;
    };

    const pageButtons = pages => {
      const MAX_VISIBLE = 7;
      if (pages <= MAX_VISIBLE) return Array.from({ length: pages }, (_, i) => i + 1);
      const buttons = [1];
      let start = Math.max(2, currentPage - 1);
      let end = Math.min(pages - 1, currentPage + 1);
      if (currentPage <= 3) { start = 2; end = 4; }
      else if (currentPage >= pages - 2) { start = pages - 3; end = pages - 1; }
      if (start > 2) buttons.push('…');
      for (let i = start; i <= end; i++) buttons.push(i);
      if (end < pages - 1) buttons.push('…');
      buttons.push(pages);
      return buttons;
    };

    const renderPagination = (pages, filteredCount) => {
      if (!pagNav || !pageInfo || !pagWrap) return;
      const hasPages = filteredCount > 0 && pages > 1;
      pagWrap.classList.toggle('hidden', filteredCount === 0);
      if (!hasPages) {
        pagNav.innerHTML = '';
        pageInfo.textContent = filteredCount > 0
          ? pageInfoTpl.replace('{start}', '1').replace('{end}', String(filteredCount)).replace('{total}', String(filteredCount))
          : '';
        return;
      }
      const start = (currentPage - 1) * PER_PAGE + 1;
      const end = Math.min(currentPage * PER_PAGE, filteredCount);
      pageInfo.textContent = pageInfoTpl
        .replace('{start}', String(start))
        .replace('{end}', String(end))
        .replace('{total}', String(filteredCount));
      const parts = [];
      parts.push(`<button type="button" class="sab-ecl-page-btn" data-page="prev" ${currentPage === 1 ? 'disabled' : ''}>${prevLabel}</button>`);
      pageButtons(pages).forEach(item => {
        if (item === '…') {
          parts.push('<span class="sab-ecl-page-ellipsis" aria-hidden="true">…</span>');
          return;
        }
        const active = item === currentPage ? ' is-active' : '';
        const aria = item === currentPage ? ' aria-current="page"' : '';
        parts.push(`<button type="button" class="sab-ecl-page-btn${active}" data-page="${item}"${aria}>${item}</button>`);
      });
      parts.push(`<button type="button" class="sab-ecl-page-btn" data-page="next" ${currentPage === pages ? 'disabled' : ''}>${nextLabel}</button>`);
      pagNav.innerHTML = parts.join('');
    };

    const update = () => {
      const q = normalize(input?.value || '');
      const filtered = workingRows.filter(row => {
        const matchQ = !q || normalize(row.q || '').includes(q);
        const matchTag = !activeTag || (row.r || '') === activeTag;
        return matchQ && matchTag;
      });
      const pages = Math.max(1, Math.ceil(filtered.length / PER_PAGE));
      currentPage = Math.min(Math.max(1, currentPage), pages);
      const start = (currentPage - 1) * PER_PAGE;
      const slice = filtered.slice(start, start + PER_PAGE);
      if (tbody) {
        tbody.innerHTML = slice.map((row, idx) => rowHtml(row, idx)).join('');
      }
      if (count) {
        count.textContent = q || activeTag
          ? showingFiltered.replace('{visible}', filtered.length).replace('{total}', filtered.length)
          : showingAll;
      }
      empty?.classList.toggle('hidden', filtered.length !== 0);
      renderPagination(pages, filtered.length);
    };

    const ensureDataLoaded = () => {
      if (dataLoaded) return Promise.resolve(true);
      if (loadPromise) return loadPromise;
      loadPromise = fetch(DATA_URL, { credentials: 'same-origin' })
        .then(response => {
          if (!response.ok) throw new Error(`Exist count catalog request failed: ${response.status}`);
          return response.json();
        })
        .then(payload => {
          if (!payload || !Array.isArray(payload.rows)) throw new Error('Exist count catalog is invalid.');
          ALL_ROWS = payload.rows;
          total = ALL_ROWS.length;
          showingAll = showingAllTpl.replace('{total}', total);
          workingRows = ALL_ROWS.slice();
          dataLoaded = true;
          return true;
        })
        .catch(error => {
          loadPromise = null;
          console.error('SAB exist count catalog failed', error);
          return false;
        });
      return loadPromise;
    };

    const sortRows = key => {
      const nextDirection = activeSort.key === key && activeSort.direction === 'asc' ? 'desc' : 'asc';
      activeSort = { key, direction: nextDirection };
      currentPage = 1;
      workingRows = [...ALL_ROWS].sort((a, b) => {
        if (key === 'exist') {
          const at = Number(a.tier ?? 2);
          const bt = Number(b.tier ?? 2);
          if (at !== bt) return at - bt;
        }
        const av = Number.parseFloat(a.e);
        const bv = Number.parseFloat(b.e);
        const aMissing = Number.isNaN(av);
        const bMissing = Number.isNaN(bv);
        if (aMissing && bMissing) return 0;
        if (aMissing) return 1;
        if (bMissing) return -1;
        return nextDirection === 'asc' ? av - bv : bv - av;
      });
      sortBtns.forEach(btn => {
        const isActive = btn.dataset.sortKey === key;
        btn.setAttribute('aria-sort', isActive ? (nextDirection === 'asc' ? 'ascending' : 'descending') : 'none');
        const indicator = btn.querySelector('.sab-sort-indicator');
        if (indicator) indicator.textContent = isActive ? (nextDirection === 'asc' ? '↑' : '↓') : '↕';
      });
      update();
    };

    const syncInitialUi = () => {
      if (count) count.textContent = showingAll;
      empty?.classList.toggle('hidden', total !== 0);
      renderPagination(Math.max(1, Math.ceil(total / PER_PAGE)), total);
    };

    tagBtns.forEach(btn => {
      btn.addEventListener('click', () => {
        ensureDataLoaded().then(ok => {
          if (!ok) return;
          activeTag = btn.dataset.tag;
          currentPage = 1;
          tagBtns.forEach(b => { b.dataset.active = b === btn ? 'true' : 'false'; });
          update();
        });
      });
    });
    sortBtns.forEach(btn => {
      btn.addEventListener('click', () => {
        ensureDataLoaded().then(ok => {
          if (!ok) return;
          sortRows(btn.dataset.sortKey);
        });
      });
    });
    pagNav?.addEventListener('click', event => {
      const btn = event.target.closest('[data-page]');
      if (!btn || btn.disabled) return;
      ensureDataLoaded().then(ok => {
        if (!ok) return;
        const target = btn.dataset.page;
        if (target === 'prev') currentPage = Math.max(1, currentPage - 1);
        else if (target === 'next') currentPage += 1;
        else currentPage = Number.parseInt(target, 10) || 1;
        update();
      });
    });
    input?.addEventListener('focus', () => {
      ensureDataLoaded();
    }, { passive: true });
    input?.addEventListener('input', () => {
      if (searchTimer) clearTimeout(searchTimer);
      searchTimer = setTimeout(() => {
        ensureDataLoaded().then(ok => {
          if (!ok) return;
          currentPage = 1;
          update();
        });
      }, 100);
    });

    syncInitialUi();
  })();
</script>
@endsection

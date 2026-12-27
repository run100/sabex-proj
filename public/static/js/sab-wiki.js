(function () {
  'use strict';
  var root = document.querySelector('.sab-wiki');
  if (!root) return;

  var search = root.querySelector('[data-wiki-search]');
  var sort = root.querySelector('[data-wiki-sort]');
  var result = root.querySelector('[data-wiki-result]');
  var buttons = Array.from(root.querySelectorAll('[data-wiki-rarity]'));
  var sections = Array.from(root.querySelectorAll('[data-wiki-section]'));

  // Schedule cards are server-rendered first; local timezone and countdown
  // are progressive enhancements and never the only way to read the time.
  var clockOffsetMs = 0;
  var localTimes = Array.from(root.querySelectorAll('[data-admin-abuse-local]'));
  var verdictLocal = root.querySelector('[data-admin-verdict-local]');

  function formatLocalNodes(overrideTimeZone) {
    localTimes.forEach(function (time) {
      var target = new Date(time.getAttribute('datetime') || '');
      if (Number.isNaN(target.getTime())) return;
      try {
        var opts = { weekday: 'short', dateStyle: 'medium', timeStyle: 'short' };
        if (overrideTimeZone) opts.timeZone = overrideTimeZone;
        time.textContent = new Intl.DateTimeFormat(undefined, opts).format(target);
      } catch (error) {
        try {
          var fallbackOpts = { dateStyle: 'medium', timeStyle: 'short' };
          if (overrideTimeZone) fallbackOpts.timeZone = overrideTimeZone;
          time.textContent = new Intl.DateTimeFormat(undefined, fallbackOpts).format(target);
        } catch (innerError) {
          time.textContent = target.toLocaleString();
        }
      }
    });

    if (verdictLocal) {
      var verdictTarget = new Date(verdictLocal.getAttribute('data-target') || '');
      var verdictLabel = verdictLocal.getAttribute('data-label') || 'Next window';
      if (!Number.isNaN(verdictTarget.getTime())) {
        try {
          var displayTz = overrideTimeZone || Intl.DateTimeFormat().resolvedOptions().timeZone || '';
          var vOpts = { weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' };
          if (overrideTimeZone) vOpts.timeZone = overrideTimeZone;
          var formatted = new Intl.DateTimeFormat(undefined, vOpts).format(verdictTarget);
          verdictLocal.textContent = 'In your timezone' + (displayTz ? ' (' + displayTz + ')' : '') + ': ' + verdictLabel + ' is ' + formatted + '.';
        } catch (error) {
          verdictLocal.textContent = '';
        }
      }
    }
  }

  formatLocalNodes('');

  function pad2(num) {
    return num < 10 ? '0' + num : String(num);
  }

  function renderTimerBoxes(node, seconds, prefix) {
    var d = Math.floor(seconds / 86400);
    var rem = seconds % 86400;
    var h = Math.floor(rem / 3600);
    rem %= 3600;
    var m = Math.floor(rem / 60);
    var s = rem % 60;
    var items = [
      { v: String(d), l: 'd' },
      { v: pad2(h), l: 'h' },
      { v: pad2(m), l: 'm' },
      { v: pad2(s), l: 's' }
    ];
    node.textContent = '';
    if (prefix) {
      var pre = document.createElement('span');
      pre.className = 'sab-wiki-timer-prefix';
      pre.textContent = prefix;
      node.appendChild(pre);
    }
    var grid = document.createElement('span');
    grid.className = 'sab-wiki-timer-grid';
    items.forEach(function (part) {
      var box = document.createElement('span');
      box.className = 'sab-wiki-timer-box';
      var val = document.createElement('strong');
      val.textContent = part.v;
      var unit = document.createElement('small');
      unit.textContent = part.l;
      box.appendChild(val);
      box.appendChild(unit);
      grid.appendChild(box);
    });
    node.appendChild(grid);
  }

  var countdowns = Array.from(root.querySelectorAll('[data-admin-abuse-countdown]'));
  function renderCountdown(node) {
    var target = new Date(node.getAttribute('data-target') || '');
    if (Number.isNaN(target.getTime())) {
      node.textContent = 'Not confirmed';
      return;
    }
    var endRaw = node.getAttribute('data-end-target') || '';
    var endTarget = endRaw ? new Date(endRaw) : null;
    var now = Date.now() + clockOffsetMs;
    var card = node.closest('[data-admin-event-card]');
    var progressWrap = card ? card.querySelector('[data-admin-progress]') : null;
    var progressBar = card ? card.querySelector('[data-admin-progress-bar]') : null;

    if (endTarget && !Number.isNaN(endTarget.getTime()) && now >= target.getTime() && now < endTarget.getTime()) {
      var remainingSec = Math.max(0, Math.floor((endTarget.getTime() - now) / 1000));
      var totalMs = Math.max(1, endTarget.getTime() - target.getTime());
      var pct = Math.min(100, Math.max(0, ((now - target.getTime()) / totalMs) * 100));
      renderTimerBoxes(node, remainingSec, 'LIVE · Ends in');
      if (progressWrap && progressBar) {
        progressWrap.hidden = false;
        progressBar.style.width = pct.toFixed(1) + '%';
      }
      return;
    }

    if (progressWrap) progressWrap.hidden = true;
    var seconds = Math.floor((target.getTime() - now) / 1000);
    if (seconds <= 0) {
      node.textContent = 'Live now or starting soon';
      return;
    }
    renderTimerBoxes(node, seconds, '');
  }

  if (countdowns.length) {
    countdowns.forEach(renderCountdown);
    window.setInterval(function () {
      if (document.hidden) return;
      countdowns.forEach(renderCountdown);
    }, 1000);
    document.addEventListener('visibilitychange', function () {
      if (!document.hidden) countdowns.forEach(renderCountdown);
    });
  }

  var copyButtons = Array.from(root.querySelectorAll('[data-copy-discord]'));
  copyButtons.forEach(function (btn) {
    var orig = btn.textContent;
    btn.addEventListener('click', function () {
      var text = btn.getAttribute('data-copy-discord') || '';
      if (!text) return;
      function done() {
        btn.textContent = 'Copied!';
        btn.classList.add('is-copied');
        window.setTimeout(function () {
          btn.textContent = orig;
          btn.classList.remove('is-copied');
        }, 1800);
      }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done).catch(function () {});
      } else {
        var area = document.createElement('textarea');
        area.value = text;
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        try { document.execCommand('copy'); done(); } catch (error) {}
        document.body.removeChild(area);
      }
    });
  });

  var updateFilters = Array.from(root.querySelectorAll('[data-update-filter]'));
  var updateCards = Array.from(root.querySelectorAll('[data-update-log-list] [data-window-type]'));
  if (updateFilters.length && updateCards.length) {
    updateFilters.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var filter = btn.getAttribute('data-update-filter') || 'all';
        updateFilters.forEach(function (b) { b.classList.toggle('is-active', b === btn); });
        updateCards.forEach(function (card) {
          var match = filter === 'all' || card.getAttribute('data-window-type') === filter;
          card.hidden = !match;
          card.classList.toggle('sab-wiki-hidden', !match);
        });
      });
    });
  }

  var tzSelect = root.querySelector('[data-admin-tz-select]');
  var tzBody = root.querySelector('[data-admin-tz-tbody]');
  var tzHighlightApi = null;
  var savedTz = '';
  if (tzBody) {
    var tzRows = Array.from(tzBody.querySelectorAll('tr[data-iana-tz]'));
    var tzToggleBtn = root.querySelector('[data-admin-tz-toggle]');
    var coreTzIds = { eastern: 1, pacific: 1, utc: 1, london: 1, india: 1 };
    var tzExpanded = false;
    var tzMobileQuery = window.matchMedia ? window.matchMedia('(max-width: 759px)') : null;
    var tzStorageKey = 'sab_admin_abuse_tz';

    function applyTzMobileCollapse() {
      var isMobile = Boolean(tzMobileQuery && tzMobileQuery.matches);
      var shouldCollapse = isMobile && !tzExpanded && tzRows.length > 6;
      tzRows.forEach(function (row) {
        var keep = !shouldCollapse
          || row.classList.contains('is-user-tz')
          || Boolean(coreTzIds[row.getAttribute('data-timezone-row') || '']);
        row.classList.toggle('is-tz-collapsed', !keep);
      });
      if (tzToggleBtn) {
        if (!isMobile || tzRows.length <= 6) {
          tzToggleBtn.hidden = true;
        } else {
          tzToggleBtn.hidden = false;
          tzToggleBtn.textContent = tzExpanded
            ? 'Show fewer timezones'
            : 'Show all ' + tzRows.length + ' timezones';
        }
      }
    }

    function highlightTz(selection) {
      var targetTz = selection;
      if (!targetTz || targetTz === 'auto') {
        try {
          targetTz = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
        } catch (error) {
          targetTz = '';
        }
      }
      var matchedRow = null;
      tzRows.forEach(function (row) {
        var isMatch = Boolean(targetTz) && row.getAttribute('data-iana-tz') === targetTz;
        row.classList.toggle('is-user-tz', isMatch);
        var badge = row.querySelector('[data-tz-you]');
        if (badge) badge.hidden = !isMatch;
        if (isMatch) matchedRow = row;
      });
      if (matchedRow) {
        tzBody.insertBefore(matchedRow, tzBody.firstChild);
      }
      applyTzMobileCollapse();
      return Boolean(matchedRow);
    }

    if (tzToggleBtn) {
      tzToggleBtn.addEventListener('click', function () {
        tzExpanded = !tzExpanded;
        applyTzMobileCollapse();
      });
    }
    if (tzMobileQuery) {
      if (tzMobileQuery.addEventListener) {
        tzMobileQuery.addEventListener('change', applyTzMobileCollapse);
      } else if (tzMobileQuery.addListener) {
        tzMobileQuery.addListener(applyTzMobileCollapse);
      }
    }

    tzHighlightApi = highlightTz;
    try { savedTz = window.localStorage.getItem(tzStorageKey) || ''; } catch (error) {}
    if (tzSelect) {
      if (savedTz) tzSelect.value = savedTz;
      highlightTz(tzSelect.value || 'auto');
      tzSelect.addEventListener('change', function () {
        savedTz = tzSelect.value;
        try { window.localStorage.setItem(tzStorageKey, tzSelect.value); } catch (error) {}
        highlightTz(tzSelect.value);
      });
    } else {
      highlightTz('auto');
    }
  }

  // Opportunistic Cloudflare /cdn-cgi/trace enrichment: zero-origin-hit edge
  // endpoint providing loc, colo, and ts without busting page CDN caching.
  if ((countdowns.length || tzBody || verdictLocal) && typeof window.fetch === 'function') {
    var COLO_TO_TZ = {
      HNL: 'Pacific/Honolulu',
      LAX: 'America/Los_Angeles', SJC: 'America/Los_Angeles', SFO: 'America/Los_Angeles',
      SEA: 'America/Los_Angeles', PDX: 'America/Los_Angeles', SAN: 'America/Los_Angeles',
      SMF: 'America/Los_Angeles', LAS: 'America/Los_Angeles', YVR: 'America/Los_Angeles',
      DEN: 'America/Denver', SLC: 'America/Denver', PHX: 'America/Denver',
      ABQ: 'America/Denver', BOI: 'America/Denver', YYC: 'America/Denver', YEG: 'America/Denver',
      DFW: 'America/Chicago', ORD: 'America/Chicago', IAH: 'America/Chicago',
      MSP: 'America/Chicago', MCI: 'America/Chicago', STL: 'America/Chicago',
      AUS: 'America/Chicago', SAT: 'America/Chicago', MEM: 'America/Chicago',
      BNA: 'America/Chicago', OMA: 'America/Chicago', OKC: 'America/Chicago',
      MSY: 'America/Chicago', MKE: 'America/Chicago', YWG: 'America/Chicago',
      IAD: 'America/New_York', EWR: 'America/New_York', JFK: 'America/New_York',
      BOS: 'America/New_York', ATL: 'America/New_York', MIA: 'America/New_York',
      CLT: 'America/New_York', DTW: 'America/New_York', PHL: 'America/New_York',
      TPA: 'America/New_York', MCO: 'America/New_York', PIT: 'America/New_York',
      BUF: 'America/New_York', CMH: 'America/New_York', IND: 'America/New_York',
      RDU: 'America/New_York', CLE: 'America/New_York', BWI: 'America/New_York',
      YYZ: 'America/New_York', YUL: 'America/New_York', YOW: 'America/New_York',
      SYD: 'Australia/Sydney', MEL: 'Australia/Sydney', BNE: 'Australia/Sydney',
      ADL: 'Australia/Sydney', CBR: 'Australia/Sydney', AKL: 'Australia/Sydney',
      PER: 'Asia/Singapore'
    };
    var LOC_TO_TZ = {
      IN: 'Asia/Kolkata', LK: 'Asia/Kolkata', NP: 'Asia/Kolkata',
      GB: 'Europe/London', IE: 'Europe/London', PT: 'Europe/London',
      FR: 'Europe/Paris', DE: 'Europe/Paris', ES: 'Europe/Paris', IT: 'Europe/Paris',
      NL: 'Europe/Paris', BE: 'Europe/Paris', CH: 'Europe/Paris', AT: 'Europe/Paris',
      PL: 'Europe/Paris', SE: 'Europe/Paris', NO: 'Europe/Paris', DK: 'Europe/Paris',
      CZ: 'Europe/Paris', HU: 'Europe/Paris',
      AE: 'Asia/Dubai', SA: 'Asia/Dubai', QA: 'Asia/Dubai', KW: 'Asia/Dubai', BH: 'Asia/Dubai', OM: 'Asia/Dubai',
      SG: 'Asia/Singapore', MY: 'Asia/Singapore', PH: 'Asia/Singapore', HK: 'Asia/Singapore',
      TW: 'Asia/Singapore', CN: 'Asia/Singapore', ID: 'Asia/Singapore', TH: 'Asia/Singapore', VN: 'Asia/Singapore',
      JP: 'Asia/Tokyo', KR: 'Asia/Tokyo',
      AU: 'Australia/Sydney', NZ: 'Australia/Sydney',
      US: 'America/New_York', CA: 'America/New_York'
    };

    window.fetch('/cdn-cgi/trace', { cache: 'no-store', credentials: 'same-origin' })
      .then(function (resp) {
        if (!resp.ok) return '';
        return resp.text();
      })
      .then(function (raw) {
        if (!raw) return;
        var map = {};
        raw.split('\n').forEach(function (line) {
          var idx = line.indexOf('=');
          if (idx > 0) map[line.slice(0, idx).trim()] = line.slice(idx + 1).trim();
        });

        var tsNum = Number(map.ts || '');
        if (Number.isFinite(tsNum) && tsNum > 1700000000) {
          var diff = Math.round(tsNum * 1000) - Date.now();
          if (Math.abs(diff) >= 1500 && Math.abs(diff) <= 86400000 * 7) {
            clockOffsetMs = diff;
            if (countdowns.length) countdowns.forEach(renderCountdown);
          }
        }

        var colo = String(map.colo || '').toUpperCase();
        var loc = String(map.loc || '').toUpperCase();
        var cfTz = COLO_TO_TZ[colo] || LOC_TO_TZ[loc] || '';
        if (!cfTz) return;

        var browserTz = '';
        try { browserTz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (error) {}
        var utcLocations = ['GB', 'IE', 'PT', 'IS', 'GH'];
        var browserLockedUtc = !browserTz || (browserTz === 'UTC' && utcLocations.indexOf(loc) === -1);
        if (browserLockedUtc) {
          formatLocalNodes(cfTz);
        }

        if (tzHighlightApi && (!savedTz || savedTz === 'auto')) {
          var hasExactRow = tzBody && Boolean(tzBody.querySelector('tr[data-iana-tz="' + browserTz + '"]'));
          if (browserLockedUtc || !hasExactRow || Boolean(COLO_TO_TZ[colo])) {
            tzHighlightApi(cfTz);
          }
        }
      })
      .catch(function () {});
  }

  if (!search || !sort || !result || sections.length === 0) return;

  var activeRarity = 'all';
  var activeSupply = 'all';
  var supplyButtons = Array.from(root.querySelectorAll('[data-admin-supply]'));
  var catalogPromise = null;
  var lastSortValue = sort.value || 'value-desc';
  var searchDebounceTimer = null;
  var sectionRowsMap = new Map();

  sections.forEach(function (section) {
    var body = section.querySelector('[data-wiki-tbody]');
    sectionRowsMap.set(section, body ? Array.from(body.querySelectorAll('[data-wiki-row]')) : []);
  });

  function allCatalogSectionsHydrated() {
    return sections.every(function (section) {
      return !section.getAttribute('data-wiki-catalog-url') || section.dataset.wikiHydrated === '1';
    });
  }

  var hydrated = allCatalogSectionsHydrated();

  function rarityClass(key) {
    switch (key) {
      case 'common': return 'brainrot-rarity-common';
      case 'rare': return 'brainrot-rarity-rare';
      case 'epic': return 'brainrot-rarity-epic';
      case 'legendary': return 'brainrot-rarity-legendary';
      case 'mythic': return 'brainrot-rarity-mythic';
      case 'brainrot god': return 'brainrot-rarity-brainrot-god';
      case 'secret': return 'brainrot-rarity-secret';
      case 'og': return 'brainrot-rarity-og';
      default: return 'brainrot-rarity-default';
    }
  }

  function demandClass(label) {
    var key = String(label || '').trim().toLowerCase();
    if (key === 'amazing' || key === 'insane' || key === 'high' || key === 'booming') return 'is-high';
    if (key === 'normal' || key === 'medium') return 'is-mid';
    if (key === 'low') return 'is-low';
    if (key === 'terrible') return 'is-bad';
    return 'is-flat';
  }

  function trendMeta(label) {
    var key = String(label || '').trim().toLowerCase();
    if (key === 'rising') return { cls: 'is-up', sym: 'sab-trend-up' };
    if (key === 'lowering') return { cls: 'is-down', sym: 'sab-trend-down' };
    return { cls: 'is-flat', sym: 'sab-trend-flat' };
  }

  function appendCell(tr, label, cls, content) {
    var td = document.createElement('td');
    td.setAttribute('data-label', label);
    if (cls) td.className = cls;
    if (typeof content === 'string') {
      td.textContent = content;
    } else if (content) {
      td.appendChild(content);
    }
    tr.appendChild(td);
    return td;
  }

  function buildRowElement(row, prefix) {
    var name = String(row.name || '');
    var slug = String(row.slug || '');
    var productUrl = prefix + '/products/' + encodeURIComponent(slug);
    var rKey = row.rarityKey || '';
    var rCls = rarityClass(rKey);
    var rLabel = String(row.rarityLabel || '');

    var tr = document.createElement('tr');
    tr.setAttribute('data-wiki-row', '');
    tr.setAttribute('data-slug', slug);
    tr.setAttribute('data-search', String(row.search || ''));
    tr.setAttribute('data-name', name.toLowerCase());
    tr.setAttribute('data-sort-income', row.income == null ? '' : String(row.income));
    tr.setAttribute('data-sort-exist', row.existCount == null ? '' : String(row.existCount));
    tr.setAttribute('data-sort-value', row.tradeValue == null ? '' : String(row.tradeValue));

    var nameLink = document.createElement('a');
    nameLink.className = 'sab-wiki-name';
    nameLink.href = productUrl;
    if (row.imageSrc) {
      var img = document.createElement('img');
      img.className = 'sab-wiki-thumb';
      img.src = String(row.imageSrc);
      img.alt = name;
      img.width = 64;
      img.height = 64;
      img.loading = 'lazy';
      img.decoding = 'async';
      nameLink.appendChild(img);
    } else {
      var placeholder = document.createElement('span');
      placeholder.className = 'sab-wiki-thumb-placeholder';
      placeholder.setAttribute('aria-hidden', 'true');
      placeholder.textContent = name.slice(0, 2).toUpperCase();
      nameLink.appendChild(placeholder);
    }
    var nameText = document.createElement('span');
    nameText.className = 'sab-wiki-name-text';
    var nameLabel = document.createElement('span');
    nameLabel.textContent = name;
    var nameMeta = document.createElement('span');
    nameMeta.className = 'sab-wiki-name-meta';
    var metaTier = document.createElement('span');
    metaTier.className = 'sab-wiki-tier ' + rCls;
    metaTier.textContent = rLabel;
    nameMeta.appendChild(metaTier);
    nameText.appendChild(nameLabel);
    nameText.appendChild(nameMeta);
    nameLink.appendChild(nameText);
    appendCell(tr, 'Brainrot', '', nameLink);

    var rarityTier = document.createElement('span');
    rarityTier.className = 'sab-wiki-tier ' + rCls;
    rarityTier.textContent = rLabel;
    appendCell(tr, 'Rarity', '', rarityTier);

    if (!row.demandLabel && !row.trendLabel) {
      appendCell(tr, 'Demand', 'sab-wiki-value sab-wiki-unknown', '-');
    } else {
      var demandCell = document.createElement('span');
      demandCell.className = 'sab-wiki-demand-cell';
      if (row.demandLabel) {
        var demandBadge = document.createElement('span');
        demandBadge.className = 'sab-wiki-demand ' + demandClass(row.demandLabel);
        demandBadge.textContent = String(row.demandLabel);
        demandCell.appendChild(demandBadge);
      } else {
        demandCell.textContent = '-';
      }
      if (row.trendLabel) {
        var tm = trendMeta(row.trendLabel);
        var svgNS = 'http://www.w3.org/2000/svg';
        var svg = document.createElementNS(svgNS, 'svg');
        svg.setAttribute('class', 'sab-wiki-trend-icon ' + tm.cls);
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        var use = document.createElementNS(svgNS, 'use');
        use.setAttribute('href', '#' + tm.sym);
        svg.appendChild(use);
        demandCell.appendChild(svg);
      }
      appendCell(tr, 'Demand', 'sab-wiki-value' + (!row.demandLabel ? ' sab-wiki-unknown' : ''), demandCell);
    }

    appendCell(tr, 'Income', 'sab-wiki-value' + (row.income == null ? ' sab-wiki-unknown' : ''), String(row.incomeLabel || '-'));

    var existTd = appendCell(tr, 'Exist Count', 'sab-wiki-value' + (row.existCountKind === 'none' ? ' sab-wiki-unknown' : ''), String(row.existCountLabel || '-'));
    if (row.existCountBadge) {
      var badge = document.createElement('span');
      badge.className = 'sab-wiki-estimate';
      badge.textContent = String(row.existCountBadge);
      existTd.appendChild(document.createTextNode(' '));
      existTd.appendChild(badge);
    }

    var tradeValCls = 'sab-wiki-value' + (row.tradeValue == null ? ' sab-wiki-unknown' : '');
    var tradeValText = String(row.tradeValueLabel || '-');
    if (row.deltaPctLabel) {
      var valueStack = document.createElement('span');
      valueStack.className = 'sab-wiki-value-stack';
      var valueMain = document.createElement('span');
      valueMain.textContent = tradeValText;
      valueStack.appendChild(valueMain);
      var change = document.createElement('span');
      change.className = 'sab-wiki-change is-' + String(row.changeDirection || 'stable');
      change.textContent = String(row.deltaPctLabel);
      valueStack.appendChild(change);
      appendCell(tr, 'Trade Value', tradeValCls, valueStack);
    } else {
      appendCell(tr, 'Trade Value', tradeValCls, tradeValText);
    }

    var obtain = String(row.obtainMethod || '');
    appendCell(tr, 'Obtain', 'sab-wiki-value' + (obtain ? '' : ' sab-wiki-empty'), obtain);

    var detailsLink = document.createElement('a');
    detailsLink.className = 'sab-wiki-details';
    detailsLink.href = productUrl;
    detailsLink.textContent = 'View details →';
    appendCell(tr, 'Details', '', detailsLink);

    return tr;
  }

  function ensureCatalogHydrated(targetRarity) {
    if (hydrated) return Promise.resolve(false);
    var pending = sections.filter(function (section) {
      return section.getAttribute('data-wiki-catalog-url')
        && section.dataset.wikiHydrated !== '1'
        && (!targetRarity || targetRarity === 'all' || section.dataset.rarity === targetRarity);
    });
    if (pending.length === 0) {
      if (allCatalogSectionsHydrated()) hydrated = true;
      return Promise.resolve(false);
    }

    var url = pending[0].getAttribute('data-wiki-catalog-url');
    if (!catalogPromise) {
      catalogPromise = fetch(url, { credentials: 'same-origin' }).then(function (resp) {
        if (!resp.ok) throw new Error('Wiki catalog request failed: ' + resp.status);
        return resp.json();
      }).catch(function (err) {
        catalogPromise = null;
        throw err;
      });
    }

    return catalogPromise.then(function (payload) {
      var rows = Array.isArray(payload.rows) ? payload.rows : [];
      var insertedAny = false;
      pending.forEach(function (section) {
        if (section.dataset.wikiHydrated === '1') return;
        var rarity = section.dataset.rarity || '';
        var topic = (section.dataset.wikiTopic || '').trim();
        var prefix = section.getAttribute('data-wiki-product-prefix') || '';
        var body = section.querySelector('[data-wiki-tbody]');
        if (!body) return;
        var currentRows = sectionRowsMap.get(section) || Array.from(body.querySelectorAll('[data-wiki-row]'));
        var existing = new Set(currentRows.map(function (tr) {
          return tr.getAttribute('data-slug') || '';
        }));
        var matched = rows.filter(function (row) {
          var rk = String(row.rarityKey || '');
          var matchesRarity = rarity === 'all' || rarity === '' || rk === rarity;
          var matchesTopic = !topic || (Array.isArray(row.topicKeys) && row.topicKeys.includes(topic));
          return matchesRarity && matchesTopic && !existing.has(String(row.slug || ''));
        });
        if (matched.length > 0) {
          var frag = document.createDocumentFragment();
          var appended = [];
          matched.forEach(function (row) {
            var tr = buildRowElement(row, prefix);
            appended.push(tr);
            frag.appendChild(tr);
          });
          body.appendChild(frag);
          sectionRowsMap.set(section, currentRows.concat(appended));
          insertedAny = true;
        }
        section.dataset.wikiHydrated = '1';
        var btn = section.querySelector('[data-wiki-load-more]');
        if (btn && btn.parentNode) btn.parentNode.remove();
      });
      if (allCatalogSectionsHydrated()) {
        hydrated = true;
      }
      return insertedAny;
    });
  }

  function numeric(row, key) {
    var raw = row.getAttribute('data-sort-' + key);
    if (raw === null || raw === '') return null;
    var value = Number(raw);
    return Number.isFinite(value) ? value : null;
  }

  function compareRows(a, b, mode) {
    if (mode === 'name-asc') return (a.dataset.name || '').localeCompare(b.dataset.name || '');
    var parts = mode.split('-');
    var av = numeric(a, parts[0]);
    var bv = numeric(b, parts[0]);
    if (av === null && bv === null) return (a.dataset.name || '').localeCompare(b.dataset.name || '');
    if (av === null) return 1;
    if (bv === null) return -1;
    var delta = parts[1] === 'asc' ? av - bv : bv - av;
    return delta || (a.dataset.name || '').localeCompare(b.dataset.name || '');
  }

  function apply(forceResort) {
    var query = (search.value || '').trim().toLowerCase();
    var currentSort = sort.value || 'value-desc';
    var needSort = Boolean(forceResort) || currentSort !== lastSortValue;
    var shown = 0;
    var hasTruncatedSection = false;
    var serverGrandTotal = 0;

    sections.forEach(function (section) {
      var rarityMatches = activeRarity === 'all' || section.dataset.rarity === activeRarity;
      var body = section.querySelector('[data-wiki-tbody]');
      if (!body) return;
      var rows = sectionRowsMap.get(section) || Array.from(body.querySelectorAll('[data-wiki-row]'));

      if (needSort && rows.length > 1) {
        rows.sort(function (a, b) { return compareRows(a, b, currentSort); });
        var frag = document.createDocumentFragment();
        rows.forEach(function (row) { frag.appendChild(row); });
        body.appendChild(frag);
        sectionRowsMap.set(section, rows);
      }

      var sectionShown = 0;
      rows.forEach(function (row) {
        var matchesQuery = !query || (row.dataset.search || '').includes(query);
        var matchesSupply = true;
        if (activeSupply !== 'all') {
          var existVal = numeric(row, 'exist');
          var haystack = ((row.dataset.name || '') + ' ' + (row.dataset.search || '')).toLowerCase();
          if (activeSupply === 'low') {
            matchesSupply = existVal !== null && existVal < 25000;
          } else if (activeSupply === 'high') {
            matchesSupply = existVal !== null && existVal >= 100000;
          } else if (activeSupply === 'lucky-block') {
            matchesSupply = haystack.indexOf('lucky block') !== -1;
          }
        }
        var matches = rarityMatches && matchesQuery && matchesSupply;
        row.hidden = !matches;
        row.classList.toggle('sab-wiki-hidden', !matches);
        if (matches) {
          sectionShown += 1;
          shown += 1;
        }
      });

      var hideSection = sectionShown === 0;
      section.hidden = hideSection;
      section.classList.toggle('sab-wiki-hidden', hideSection);

      var isTruncated = Boolean(section.getAttribute('data-wiki-catalog-url')) && section.dataset.wikiHydrated !== '1';
      var serverTotal = Number(section.getAttribute('data-wiki-total') || '0');
      if (rarityMatches) {
        if (isTruncated && serverTotal > rows.length) {
          hasTruncatedSection = true;
          serverGrandTotal += serverTotal;
        } else {
          serverGrandTotal += rows.length;
        }
      }

      var count = section.querySelector('[data-section-count]');
      if (count) {
        if (query) {
          count.textContent = sectionShown.toLocaleString();
        } else if (isTruncated && serverTotal > rows.length) {
          count.textContent = sectionShown.toLocaleString() + ' / ' + serverTotal.toLocaleString();
        } else {
          count.textContent = sectionShown.toLocaleString();
        }
      }
    });

    if (needSort) {
      lastSortValue = currentSort;
    }

    if (!query && hasTruncatedSection && serverGrandTotal > shown) {
      result.textContent = 'Showing ' + shown.toLocaleString() + ' of ' + serverGrandTotal.toLocaleString() + ' Brainrots';
    } else {
      result.textContent = shown.toLocaleString() + (shown === 1 ? ' Brainrot shown' : ' Brainrots shown');
    }
  }

  var loadMoreButtons = Array.from(root.querySelectorAll('[data-wiki-load-more]'));
  loadMoreButtons.forEach(function (btn) {
    var originalLabel = btn.textContent;
    btn.addEventListener('click', function () {
      var rarity = btn.getAttribute('data-rarity') || 'all';
      btn.disabled = true;
      btn.textContent = 'Loading…';
      ensureCatalogHydrated(rarity).then(function (inserted) {
        apply(inserted);
      }).catch(function (err) {
        console.error('SAB wiki catalog hydrate failed', err);
        if (btn.isConnected) {
          btn.disabled = false;
          btn.textContent = originalLabel;
        }
      });
    });
  });

  search.addEventListener('input', function () {
    if (searchDebounceTimer) window.clearTimeout(searchDebounceTimer);
    searchDebounceTimer = window.setTimeout(function () {
      searchDebounceTimer = null;
      apply(false);
      if (hydrated) return;
      ensureCatalogHydrated('all').then(function (inserted) {
        apply(inserted);
      }).catch(function (err) {
        console.error('SAB wiki catalog hydrate failed', err);
      });
    }, 120);
  });

  sort.addEventListener('change', function () {
    if (hydrated) {
      apply(true);
      return;
    }
    ensureCatalogHydrated('all').then(function () {
      apply(true);
    }).catch(function (err) {
      console.error('SAB wiki catalog hydrate failed', err);
      apply(true);
    });
  });

  buttons.forEach(function (button) {
    button.addEventListener('click', function () {
      activeRarity = button.dataset.wikiRarity || 'all';
      buttons.forEach(function (candidate) { candidate.classList.toggle('is-active', candidate === button); });
      ensureCatalogHydrated(activeRarity).then(function (inserted) {
        apply(inserted);
      }).catch(function (err) {
        console.error('SAB wiki catalog hydrate failed', err);
        apply(false);
      });
    });
  });

  supplyButtons.forEach(function (button) {
    button.addEventListener('click', function () {
      activeSupply = button.getAttribute('data-admin-supply') || 'all';
      supplyButtons.forEach(function (candidate) { candidate.classList.toggle('is-active', candidate === button); });
      if (hydrated) {
        apply(false);
        return;
      }
      ensureCatalogHydrated('all').then(function (inserted) {
        apply(inserted);
      }).catch(function (err) {
        console.error('SAB wiki catalog hydrate failed', err);
        apply(false);
      });
    });
  });
})();

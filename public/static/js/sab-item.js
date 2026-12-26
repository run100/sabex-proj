(function () {
  'use strict';

  var pageConfig = {};
  var configEl = document.getElementById('sab-item-page-config');
  if (configEl) {
    try {
      pageConfig = JSON.parse(configEl.textContent || '{}') || {};
    } catch (e) {
      pageConfig = {};
    }
  }

  // 1. Sticky section navigation
  (function initSectionNav() {
    var nav = document.querySelector('[data-section-nav]');
    if (!nav) return;
    var navShell = document.querySelector('[data-section-nav-shell]');
    var siteHeader = document.querySelector('body > header');

    var links = Array.prototype.slice.call(nav.querySelectorAll('[data-section-link]'));
    if (!links.length) return;

    var activeClasses = ['border-cyan-300', 'text-cyan-300'];
    var inactiveClasses = ['border-transparent'];
    var sections = links
      .map(function (link) {
        var id = link.getAttribute('data-section-link') || '';
        var section = document.getElementById(id);
        return section ? { id: id, section: section, link: link } : null;
      })
      .filter(Boolean);

    if (!sections.length) return;

    function syncStickyTop() {
      if (!navShell || !siteHeader) return;
      var headerBottom = Math.ceil(siteHeader.getBoundingClientRect().bottom);
      navShell.style.setProperty('--sab-sticky-anchor-top', Math.max(0, headerBottom) + 'px');
    }

    function setActive(id) {
      links.forEach(function (link) {
        var isActive = link.getAttribute('data-section-link') === id;
        activeClasses.forEach(function (className) { link.classList.toggle(className, isActive); });
        inactiveClasses.forEach(function (className) { link.classList.toggle(className, !isActive); });
        if (isActive) {
          link.setAttribute('aria-current', 'true');
        } else {
          link.removeAttribute('aria-current');
        }
      });
    }

    function activeByScrollPosition() {
      var offset = Math.max(120, Math.floor(window.innerHeight * 0.22));
      var current = sections[0];
      sections.forEach(function (entry) {
        if (entry.section.getBoundingClientRect().top <= offset) {
          current = entry;
        }
      });
      setActive(current.id);
    }

    if ('IntersectionObserver' in window) {
      var visibleIds = {};
      var observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          visibleIds[entry.target.id] = entry.isIntersecting;
        });

        var visible = sections.filter(function (entry) { return visibleIds[entry.id]; });
        if (visible.length) {
          visible.sort(function (a, b) {
            return Math.abs(a.section.getBoundingClientRect().top) - Math.abs(b.section.getBoundingClientRect().top);
          });
          setActive(visible[0].id);
        } else {
          activeByScrollPosition();
        }
      }, {
        rootMargin: '-28% 0px -55% 0px',
        threshold: [0, 0.1, 0.25, 0.5],
      });

      sections.forEach(function (entry) { observer.observe(entry.section); });
    }

    window.addEventListener('scroll', activeByScrollPosition, { passive: true });
    window.addEventListener('resize', function () {
      syncStickyTop();
      activeByScrollPosition();
    });
    syncStickyTop();
    activeByScrollPosition();
  })();

  // 2. 30D Price history canvas chart & mutation tabs
  (function initPriceHistoryChart() {
    var canvas = document.getElementById('sabPriceHistoryChart');
    if (!canvas) return;

    var emptyEl = document.getElementById('sabPriceHistoryEmpty');
    var signalEl = document.getElementById('sabPriceHistorySignal');
    var pctEl = document.getElementById('sabPriceHistoryPct');
    var rangeEl = document.getElementById('sabPriceHistoryRange');
    var curValEl = document.getElementById('sabPriceHistoryCurVal');
    var mutValueEl = document.getElementById('sabItemMutValue');
    var mutTabsEl = document.getElementById('sabItemMutTabs');

    var mutations = [];
    var legacyHistory = [];
    var historyUrl = canvas.getAttribute('data-price-history-url') || pageConfig.priceHistoryUrl || '';

    function normalizeHistory(raw) {
      return (raw || [])
        .filter(function (point) { return point && point.value !== null && point.value !== undefined; })
        .map(function (point) {
          return { date: String(point.date || ''), value: Number(point.value) };
        })
        .filter(function (point) { return Number.isFinite(point.value); });
    }

    function fmtDate(dateStr) {
      if (!dateStr) return '';
      var d = new Date(dateStr);
      if (Number.isNaN(d.getTime())) return dateStr;
      return String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }

    function fmtValue(n) {
      if (n === null || n === undefined || !Number.isFinite(Number(n))) return '—';
      n = Number(n);
      if (n >= 1e9) return '$' + (n / 1e9).toFixed(2) + 'B';
      if (n >= 1e6) return '$' + (n / 1e6).toFixed(2) + 'M';
      if (n >= 1e3) return '$' + (n / 1e3).toFixed(1) + 'K';
      return '$' + n.toFixed(2);
    }

    function fmtRobuxFooter(n) {
      if (n === null || n === undefined || !Number.isFinite(Number(n))) return '';
      n = Number(n);
      return n.toLocaleString('en-US', { maximumFractionDigits: n >= 1000 ? 0 : 2 }) + ' ROBUX';
    }

    function updateMeta(history, robuxValue) {
      var lastVal = history.length > 0 ? history[history.length - 1].value : robuxValue;
      var firstVal = history.length > 0 ? history[0].value : null;
      var pctChange = (history.length >= 2 && firstVal > 0)
        ? ((lastVal - firstVal) / firstVal) * 100
        : null;

      if (mutValueEl && robuxValue != null) {
        mutValueEl.textContent = fmtValue(robuxValue);
      }
      if (curValEl) {
        curValEl.textContent = lastVal != null ? fmtRobuxFooter(lastVal) : '';
      }

      if (signalEl && pctEl) {
        if (pctChange !== null) {
          var isPositive = pctChange >= 0;
          signalEl.textContent = isPositive ? 'High' : 'Low';
          signalEl.className = 'rounded-full border px-3 py-1 text-xs font-black '
            + (isPositive
              ? 'border-emerald-400/40 bg-emerald-400/10 text-emerald-300'
              : 'border-rose-400/40 bg-rose-400/10 text-rose-300');
          signalEl.classList.remove('hidden');
          pctEl.textContent = (isPositive ? '+' : '') + pctChange.toFixed(1) + '%';
          pctEl.className = 'text-lg font-black ' + (isPositive ? 'text-emerald-300' : 'text-rose-300');
          pctEl.classList.remove('hidden');
        } else {
          signalEl.classList.add('hidden');
          pctEl.classList.add('hidden');
        }
      }

      if (rangeEl) {
        if (history.length === 0) {
          rangeEl.textContent = '';
        } else if (history.length === 1) {
          rangeEl.textContent = '1 price point · ' + fmtDate(history[0].date);
        } else {
          rangeEl.textContent = history.length + ' days · ' + fmtDate(history[0].date) + ' - ' + fmtDate(history[history.length - 1].date);
        }
      }
    }

    function drawHistory(history) {
      history = normalizeHistory(history);

      if (history.length === 0) {
        canvas.style.display = 'none';
        if (emptyEl) emptyEl.style.display = 'block';
        return;
      }

      canvas.style.display = 'block';
      if (emptyEl) emptyEl.style.display = 'none';

      var dpr = window.devicePixelRatio || 1;
      var width = canvas.clientWidth || 720;
      var height = canvas.clientHeight || 112;
      canvas.width = width * dpr;
      canvas.height = height * dpr;

      var ctx = canvas.getContext('2d');
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      ctx.clearRect(0, 0, width, height);

      var padX = 12;
      var padY = 10;
      var plotW = width - padX * 2;
      var plotH = height - padY * 2;

      ctx.strokeStyle = 'rgba(148, 163, 184, .12)';
      ctx.lineWidth = 1;
      ctx.setLineDash([5, 5]);
      for (var i = 0; i < 3; i++) {
        var gridY = padY + (plotH / 2) * i;
        ctx.beginPath();
        ctx.moveTo(padX, gridY);
        ctx.lineTo(width - padX, gridY);
        ctx.stroke();
      }
      ctx.setLineDash([]);

      var values = history.map(function (point) { return point.value; });
      var minVal = Math.min.apply(Math, values);
      var maxVal = Math.max.apply(Math, values);
      var range = maxVal - minVal || Math.max(maxVal, 1);

      var points = values.map(function (value, index) {
        return {
          x: history.length === 1 ? width / 2 : padX + (index / (history.length - 1)) * plotW,
          y: padY + (1 - (value - minVal) / range) * plotH,
        };
      });

      if (history.length === 1) {
        ctx.beginPath();
        ctx.arc(points[0].x, points[0].y, 5, 0, Math.PI * 2);
        ctx.fillStyle = '#fbbf24';
        ctx.fill();
        ctx.lineWidth = 2;
        ctx.strokeStyle = '#22c55e';
        ctx.stroke();
        return;
      }

      var firstVal = values[0];
      var lastVal = values[values.length - 1];
      var isPositive = lastVal >= firstVal;
      var lineColor = isPositive ? '#22c55e' : '#ef4444';
      var grad = ctx.createLinearGradient(0, padY, 0, height);
      grad.addColorStop(0, isPositive ? 'rgba(34,197,94,.24)' : 'rgba(239,68,68,.22)');
      grad.addColorStop(1, isPositive ? 'rgba(34,197,94,.02)' : 'rgba(239,68,68,.02)');

      ctx.beginPath();
      ctx.moveTo(points[0].x, points[0].y);
      for (var j = 1; j < points.length; j++) {
        var cpX = (points[j - 1].x + points[j].x) / 2;
        ctx.bezierCurveTo(cpX, points[j - 1].y, cpX, points[j].y, points[j].x, points[j].y);
      }
      ctx.lineTo(points[points.length - 1].x, height - padY);
      ctx.lineTo(points[0].x, height - padY);
      ctx.closePath();
      ctx.fillStyle = grad;
      ctx.fill();

      ctx.beginPath();
      ctx.moveTo(points[0].x, points[0].y);
      for (var k = 1; k < points.length; k++) {
        var cp = (points[k - 1].x + points[k].x) / 2;
        ctx.bezierCurveTo(cp, points[k - 1].y, cp, points[k].y, points[k].x, points[k].y);
      }
      ctx.strokeStyle = lineColor;
      ctx.lineWidth = 3;
      ctx.stroke();

      var minIdx = values.indexOf(minVal);
      var maxIdx = values.indexOf(maxVal);
      [[minIdx, '#f59e0b'], [maxIdx, '#fbbf24']].forEach(function (entry) {
        ctx.beginPath();
        ctx.arc(points[entry[0]].x, points[entry[0]].y, 4, 0, Math.PI * 2);
        ctx.fillStyle = entry[1];
        ctx.fill();
      });
    }

    var currentHistory = [];
    var currentRobux = null;
    var tabsBound = false;

    function renderCurrent() {
      updateMeta(currentHistory, currentRobux);
      drawHistory(currentHistory);
    }

    function bindMutationTabs() {
      if (tabsBound || !mutTabsEl || mutations.length === 0) return;
      tabsBound = true;
      mutTabsEl.querySelectorAll('.sab-item-mut-tab').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var idx = Number(btn.getAttribute('data-mut-idx'));
          if (!Number.isFinite(idx) || !mutations[idx]) return;
          mutTabsEl.querySelectorAll('.sab-item-mut-tab').forEach(function (b) { b.classList.remove('is-active'); });
          btn.classList.add('is-active');
          currentHistory = normalizeHistory(mutations[idx].priceHistory);
          currentRobux = mutations[idx].robuxValue;
          renderCurrent();
        });
      });
    }

    function applyPayload(data) {
      mutations = (data && Array.isArray(data.mutations)) ? data.mutations : [];
      if (data && Array.isArray(data.legacyHistory)) {
        legacyHistory = data.legacyHistory;
      }
      if (mutations.length > 0) {
        currentHistory = normalizeHistory(mutations[0].priceHistory);
        currentRobux = mutations[0].robuxValue;
      } else {
        currentHistory = normalizeHistory(legacyHistory);
        currentRobux = null;
      }
      bindMutationTabs();
      renderCurrent();
    }

    var inlineData = pageConfig.inlinePriceHistory;
    if (inlineData && (Array.isArray(inlineData.mutations) || Array.isArray(inlineData.legacyHistory))) {
      applyPayload(inlineData);
    } else if (historyUrl) {
      fetch(historyUrl, { credentials: 'omit' })
        .then(function (response) { return response.ok ? response.json() : { mutations: [] }; })
        .then(applyPayload)
        .catch(function () { applyPayload({ mutations: [] }); });
    } else {
      applyPayload({ mutations: [] });
    }

    window.addEventListener('resize', renderCurrent, { passive: true });
  })();

  // 3. Variants table sorting and more/less toggle
  (function initVariantsTable() {
    var table = document.querySelector('[data-variants-table]');
    var body = document.querySelector('[data-variants-body]');
    var button = document.querySelector('[data-variants-value-sort]');
    var moreWrap = document.getElementById('variants-more-wrap');
    var moreBtn = document.getElementById('variants-more-btn');
    if (!table || !body || !button) return;

    var defaultLimit = 15;
    var expanded = false;
    var showAllLabel = pageConfig.showAllLabel || (moreBtn ? moreBtn.textContent.trim() : 'Show all');
    var showTopLabel = pageConfig.showTopLabel || 'Show top 10';

    function refreshRowsMeta() {
      return Array.prototype.slice.call(body.querySelectorAll('tr')).map(function (row, index) {
        return {
          row: row,
          index: index,
          value: row.getAttribute('data-value-sort') === '' ? null : Number(row.getAttribute('data-value-sort')),
        };
      });
    }

    var rows = refreshRowsMeta();

    function applyVariantMoreLimit() {
      var domRows = Array.prototype.slice.call(body.querySelectorAll('tr'));
      if (!moreWrap || !moreBtn) return;
      if (domRows.length <= defaultLimit) {
        moreWrap.classList.add('hidden');
        domRows.forEach(function (tr) { tr.classList.remove('hidden'); });
        return;
      }
      moreWrap.classList.remove('hidden');
      moreBtn.style.display = 'block';
      if (expanded) {
        domRows.forEach(function (tr) { tr.classList.remove('hidden'); });
        moreBtn.textContent = showTopLabel;
      } else {
        domRows.forEach(function (tr, i) {
          tr.classList.toggle('hidden', i >= defaultLimit);
        });
        moreBtn.textContent = showAllLabel;
      }
    }

    if (moreBtn) {
      moreBtn.addEventListener('click', function () {
        expanded = !expanded;
        applyVariantMoreLimit();
      });
    }

    var icon = document.querySelector('[data-variants-value-sort-icon]');
    var valueHeader = button.closest('th');
    var direction = '';

    button.addEventListener('click', function () {
      direction = direction === 'desc' ? 'asc' : 'desc';

      rows = refreshRowsMeta();
      rows
        .slice()
        .sort(function (a, b) {
          var aMissing = a.value === null || Number.isNaN(a.value);
          var bMissing = b.value === null || Number.isNaN(b.value);
          if (aMissing && bMissing) return a.index - b.index;
          if (aMissing) return 1;
          if (bMissing) return -1;
          if (a.value === b.value) return a.index - b.index;

          return direction === 'desc' ? b.value - a.value : a.value - b.value;
        })
        .forEach(function (entry) {
          body.appendChild(entry.row);
        });

      rows = refreshRowsMeta();

      if (icon) icon.textContent = direction === 'desc' ? '↓ High to low' : '↑ Low to high';
      if (valueHeader) valueHeader.setAttribute('aria-sort', direction === 'desc' ? 'descending' : 'ascending');

      applyVariantMoreLimit();
    });

    applyVariantMoreLimit();
  })();

  // 4. Gallery lightbox
  (function initGalleryLightbox() {
    var lightbox = document.querySelector('[data-item-gallery-lightbox]');
    var image = document.querySelector('[data-item-gallery-lightbox-image]');
    if (!lightbox || !image) return;
    var title = document.querySelector('[data-item-gallery-lightbox-title]');

    document.querySelectorAll('[data-item-gallery-open]').forEach(function (button) {
      button.addEventListener('click', function () {
        var src = button.getAttribute('data-src') || '';
        if (!src) return;
        var name = button.getAttribute('data-name') || '';
        image.setAttribute('src', src);
        image.setAttribute('alt', name);
        image.hidden = false;
        if (title) title.textContent = name;
        lightbox.hidden = false;
        document.body.style.overflow = 'hidden';
      });
    });

    function closeLightbox() {
      if (lightbox.hidden) return;
      lightbox.hidden = true;
      image.removeAttribute('src');
      image.setAttribute('alt', '');
      image.hidden = true;
      document.body.style.overflow = '';
    }

    document.querySelectorAll('[data-item-gallery-close]').forEach(function (button) {
      button.addEventListener('click', closeLightbox);
    });
    lightbox.addEventListener('click', function (event) {
      if (event.target === lightbox) closeLightbox();
    });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') closeLightbox();
    });
  })();
})();

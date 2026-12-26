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
  var localTimes = Array.from(root.querySelectorAll('[data-admin-abuse-local]'));
  localTimes.forEach(function (time) {
    var target = new Date(time.getAttribute('datetime') || '');
    if (Number.isNaN(target.getTime())) return;
    try {
      time.textContent = new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium', timeStyle: 'short'
      }).format(target);
    } catch (error) {
      time.textContent = target.toLocaleString();
    }
  });
  var countdowns = Array.from(root.querySelectorAll('[data-admin-abuse-countdown]'));
  function renderCountdown(node) {
    var target = new Date(node.getAttribute('data-target') || '');
    if (Number.isNaN(target.getTime())) {
      node.textContent = 'Not confirmed';
      return;
    }
    var seconds = Math.floor((target.getTime() - Date.now()) / 1000);
    if (seconds <= 0) {
      node.textContent = 'Live now or starting soon';
      return;
    }
    var days = Math.floor(seconds / 86400);
    seconds %= 86400;
    var hours = Math.floor(seconds / 3600);
    seconds %= 3600;
    var minutes = Math.floor(seconds / 60);
    var parts = [];
    if (days) parts.push(days + 'd');
    if (hours || days) parts.push(hours + 'h');
    parts.push(minutes + 'm');
    node.textContent = 'Starts in ' + parts.join(' ');
  }
  countdowns.forEach(renderCountdown);
  if (countdowns.length) window.setInterval(function () { countdowns.forEach(renderCountdown); }, 30000);

  if (!search || !sort || !result || sections.length === 0) return;

  var activeRarity = 'all';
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
        var matches = rarityMatches && (!query || (row.dataset.search || '').includes(query));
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
})();

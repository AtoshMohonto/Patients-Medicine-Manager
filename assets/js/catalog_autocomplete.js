(function () {
  'use strict';

  var API_URL = window.MM_CATALOG_API || '';
  var activeDropdown = null;
  var activeTimer = null;

  function closeDropdown() {
    if (activeDropdown && activeDropdown.parentNode) {
      activeDropdown.parentNode.removeChild(activeDropdown);
    }
    activeDropdown = null;
  }

  function escapeText(str) {
    return String(str == null ? '' : str);
  }

  function positionDropdown(input, box) {
    var parent = input.parentNode;
    if (!parent) return;
    var computed = window.getComputedStyle(parent);
    if (computed.position === 'static') {
      parent.style.position = 'relative';
    }
    box.style.position = 'absolute';
    box.style.left = '0';
    box.style.right = '0';
    box.style.top = (input.offsetTop + input.offsetHeight + 4) + 'px';
    box.style.zIndex = '70';
  }

  function renderResults(input, query, items) {
    closeDropdown();

    var box = document.createElement('div');
    box.className = 'rounded-2xl border border-slate-200 bg-white shadow-xl overflow-hidden max-h-72 overflow-y-auto';
    box.setAttribute('role', 'listbox');

    if (items && items.length > 0) {
      items.forEach(function (item) {
        var row = document.createElement('button');
        row.type = 'button';
        row.className = 'w-full text-left px-3.5 py-2.5 flex items-center justify-between gap-3 border-b border-slate-100 last:border-b-0 hover:bg-teal-50/70 focus:bg-teal-50 focus:outline-none transition cursor-pointer';
        row.setAttribute('role', 'option');

        var left = document.createElement('div');
        left.className = 'min-w-0 flex-1';

        var title = document.createElement('p');
        title.className = 'text-sm font-semibold text-slate-900 truncate';
        title.textContent = escapeText(item.brand_name) + (item.strength ? ' ' + escapeText(item.strength) : '');

        var meta = document.createElement('p');
        meta.className = 'text-[11px] text-slate-500 truncate mt-0.5';
        var parts = [];
        if (item.form_type) parts.push(item.form_type);
        if (item.generic_name) parts.push(item.generic_name);
        if (item.manufacturer) parts.push(item.manufacturer);
        meta.textContent = parts.join(' · ');

        left.appendChild(title);
        left.appendChild(meta);
        row.appendChild(left);

        if (item.unit_mrp !== null && !isNaN(item.unit_mrp)) {
          var right = document.createElement('div');
          right.className = 'text-right shrink-0';
          var price = document.createElement('p');
          price.className = 'text-xs font-bold text-teal-800 tabular-nums';
          price.textContent = 'MRP ' + Number(item.unit_mrp).toFixed(2);
          right.appendChild(price);
          if (item.pack_info) {
            var pack = document.createElement('p');
            pack.className = 'text-[10px] text-slate-400';
            pack.textContent = escapeText(item.pack_info);
            right.appendChild(pack);
          }
          row.appendChild(right);
        }

        row.addEventListener('mousedown', function (e) {
          e.preventDefault();
          input.value = item.brand_name;
          input.dispatchEvent(new CustomEvent('catalog:select', { bubbles: true, detail: item }));
          closeDropdown();
        });

        box.appendChild(row);
      });
    } else {
      var empty = document.createElement('div');
      empty.className = 'px-3.5 py-2.5 text-xs text-slate-500 border-b border-slate-100';
      empty.textContent = 'No match in local catalog.';
      box.appendChild(empty);
    }

    // Subtle live lookup link to MedEx Bangladesh
    var medexLink = document.createElement('a');
    medexLink.href = 'https://medex.com.bd/search?search=' + encodeURIComponent(query);
    medexLink.target = '_blank';
    medexLink.rel = 'noopener noreferrer';
    medexLink.className = 'flex items-center justify-between px-3.5 py-2.5 bg-slate-50 text-xs font-semibold text-teal-800 hover:bg-teal-50 transition';
    medexLink.textContent = 'Check "' + query + '" on medex.com.bd ↗';
    medexLink.addEventListener('mousedown', function (e) {
      e.stopPropagation();
    });
    box.appendChild(medexLink);

    positionDropdown(input, box);
    input.parentNode.appendChild(box);
    activeDropdown = box;
  }

  function queryCatalog(input) {
    if (!API_URL) return;
    var q = input.value.trim();
    if (q.length < 2) {
      closeDropdown();
      return;
    }

    fetch(API_URL + '?q=' + encodeURIComponent(q), {
      headers: { 'Accept': 'application/json' }
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (document.activeElement !== input) return;
        if (data && data.ok) {
          renderResults(input, q, data.items || []);
        }
      })
      .catch(function () {
        closeDropdown();
      });
  }

  document.addEventListener('input', function (e) {
    var input = e.target;
    if (!input || !input.hasAttribute || !input.hasAttribute('data-catalog-input')) return;
    window.clearTimeout(activeTimer);
    activeTimer = window.setTimeout(function () {
      queryCatalog(input);
    }, 180);
  });

  document.addEventListener('blur', function (e) {
    if (e.target && e.target.hasAttribute && e.target.hasAttribute('data-catalog-input')) {
      window.setTimeout(closeDropdown, 180);
    }
  }, true);

  document.addEventListener('click', function (e) {
    if (activeDropdown && !activeDropdown.contains(e.target) && !(e.target.hasAttribute && e.target.hasAttribute('data-catalog-input'))) {
      closeDropdown();
    }
  });
})();

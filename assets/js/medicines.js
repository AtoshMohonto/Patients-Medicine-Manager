(function () {
  'use strict';

  var search = document.getElementById('medicine-search');
  var filterButtons = document.querySelectorAll('[data-med-filter]');
  var emptyNotice = document.getElementById('medicine-filter-empty');
  var activeFilter = 'all';

  function applyFilters() {
    var query = search ? search.value.toLowerCase().trim() : '';
    var items = document.querySelectorAll('[data-med-item]');
    var visibleDesktop = 0;
    var visibleMobile = 0;

    items.forEach(function (item) {
      var text = (item.getAttribute('data-med-search') || item.textContent || '').toLowerCase();
      var status = item.getAttribute('data-med-status') || 'in-stock';
      var matchesQuery = query === '' || text.indexOf(query) !== -1;
      var matchesStatus = activeFilter === 'all' || status.split(' ').indexOf(activeFilter) !== -1;
      var show = matchesQuery && matchesStatus;

      item.style.display = show ? '' : 'none';
      if (show) {
        if (item.tagName === 'TR') visibleDesktop++;
        else visibleMobile++;
      }
    });

    if (emptyNotice) {
      var anyVisible = (visibleDesktop + visibleMobile) > 0;
      emptyNotice.classList.toggle('hidden', anyVisible);
    }
  }

  if (search) {
    search.addEventListener('input', applyFilters);
  }

  filterButtons.forEach(function (btn) {
    btn.addEventListener('click', function () {
      activeFilter = btn.getAttribute('data-med-filter') || 'all';
      filterButtons.forEach(function (b) {
        var isSelected = b === btn;
        b.classList.toggle('bg-slate-900', isSelected);
        b.classList.toggle('text-white', isSelected);
        b.classList.toggle('border-slate-900', isSelected);
        b.classList.toggle('bg-white', !isSelected);
        b.classList.toggle('text-slate-600', !isSelected);
        b.classList.toggle('border-slate-200', !isSelected);
      });
      applyFilters();
    });
  });
})();

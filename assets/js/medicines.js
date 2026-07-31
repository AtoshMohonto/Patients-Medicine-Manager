(function () {
  var search = document.getElementById('medicine-search');
  var table = document.getElementById('medicines-table');
  if (!search || !table) return;

  search.addEventListener('input', function () {
    var query = search.value.toLowerCase().trim();
    var rows = table.querySelectorAll('tbody tr');
    for (var i = 0; i < rows.length; i++) {
      rows[i].style.display = rows[i].textContent.toLowerCase().indexOf(query) !== -1 ? '' : 'none';
    }
  });
})();

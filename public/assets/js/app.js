// Pipeline board drag & drop (progressive enhancement; dropdown move works without JS).
(function () {
  var token = document.querySelector('meta[name="csrf-token"]');
  var dragged = null;
  document.querySelectorAll('.deal-card[draggable="true"]').forEach(function (card) {
    card.addEventListener('dragstart', function () { dragged = card; });
  });
  document.querySelectorAll('.col[data-stage]').forEach(function (col) {
    col.addEventListener('dragover', function (e) { e.preventDefault(); col.classList.add('dragover'); });
    col.addEventListener('dragleave', function () { col.classList.remove('dragover'); });
    col.addEventListener('drop', function (e) {
      e.preventDefault(); col.classList.remove('dragover');
      if (!dragged) return;
      var body = new URLSearchParams({ deal_id: dragged.dataset.deal, stage_id: col.dataset.stage });
      fetch('?r=api/move-deal', {
        method: 'POST',
        headers: { 'X-CSRF-Token': token ? token.content : '', 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body
      }).then(function (r) { return r.json(); }).then(function (data) {
        if (data.ok) { window.location.reload(); }
        else { alert(data.message || 'Move failed'); }
      }).catch(function () { alert('Move failed — check your connection and retry.'); });
      dragged = null;
    });
  });
})();

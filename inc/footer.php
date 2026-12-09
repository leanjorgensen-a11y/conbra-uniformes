</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Formularios con confirmación: data-confirm="texto". Con data-motivo pide además un motivo obligatorio.
document.querySelectorAll('form[data-confirm]').forEach(function (f) {
  f.addEventListener('submit', function (ev) {
    if (f.dataset.motivo !== undefined) {
      var m = prompt(f.dataset.confirm);
      if (!m || !m.trim()) { ev.preventDefault(); return; }
      f.querySelector('[name=Motivo]').value = m.trim();
    } else if (!confirm(f.dataset.confirm)) {
      ev.preventDefault();
    }
  });
});
</script>
<?php if (!empty($extraJs)) echo $extraJs; ?>
</body>
</html>

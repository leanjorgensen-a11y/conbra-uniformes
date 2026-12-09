<?php
require __DIR__ . '/inc/bootstrap.php';
require_admin();
$pageTitle = 'Beneficiario';
$pdo = db();

// Alta: ?periodo=ID · Modificación: ?id=IdBeneficiario
$id = (int)($_GET['id'] ?? $_POST['IdBeneficiario'] ?? 0);
$b = null;
if ($id) {
  $st = $pdo->prepare("SELECT b.*, (SELECT COUNT(*) FROM canjes c WHERE c.IdBeneficiario = b.IdBeneficiario) AS NCanjes,
                              (SELECT COUNT(*) FROM canjes c WHERE c.IdBeneficiario = b.IdBeneficiario AND c.Vigente = 1) AS Canjeado
                       FROM beneficiarios b WHERE b.IdBeneficiario = ?");
  $st->execute([$id]);
  $b = $st->fetch();
  if (!$b) { flash('danger', 'El beneficiario no existe.'); redirect('canjes.php'); }
}
$st = $pdo->prepare("SELECT * FROM periodos WHERE IdPeriodo = ?");
$st->execute([$b ? $b['IdPeriodo'] : (int)($_GET['periodo'] ?? $_POST['IdPeriodo'] ?? 0)]);
$periodo = $st->fetch();
if (!$periodo) { flash('danger', 'Elegí un período.'); redirect('periodos.php'); }
$vencido = !empty($periodo['FechaHasta']) && $periodo['FechaHasta'] < date('Y-m-d');
if (!$b && $vencido) { flash('danger', 'El período ' . $periodo['Nombre'] . ' está vencido: no se pueden agregar beneficiarios.'); redirect('canjes.php?periodo=' . $periodo['IdPeriodo']); }
$listado = 'canjes.php?periodo=' . $periodo['IdPeriodo'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $accion = $_POST['accion'] ?? '';

  if ($accion === 'quitar' && $b) {
    if ($b['NCanjes']) { flash('danger', 'No se puede quitar: tiene canjes registrados (aunque estén anulados).'); redirect('beneficiario.php?id=' . $id); }
    $pdo->prepare("DELETE FROM beneficiarios WHERE IdBeneficiario = ?")->execute([$id]);
    flash('success', $b['ApellidoNombre'] . ' (legajo ' . $b['Legajo'] . ') se quitó del período ' . $periodo['Nombre'] . '.');
    redirect($listado);
  }

  if ($accion === 'guardar') {
    $d = [];
    foreach (['Legajo', 'ApellidoNombre', 'Dni', 'Cuil', 'Sector', 'Monto'] as $c) $d[$c] = trim($_POST[$c] ?? '');
    $d['ApellidoNombre'] = mb_strtoupper(preg_replace('/\s*,\s*/', ', ', $d['ApellidoNombre']), 'UTF-8');
    $d['Cuil'] = cuil_limpio($d['Cuil']);
    $_SESSION['form_benef'] = $d;
    $volver = 'beneficiario.php?' . ($b ? 'id=' . $id : 'periodo=' . $periodo['IdPeriodo']);
    $error = null;
    if ($d['Legajo'] === '' || $d['ApellidoNombre'] === '') $error = 'Legajo y apellido y nombre son obligatorios.';
    elseif (mb_strlen($d['Legajo']) > 20 || mb_strlen($d['ApellidoNombre']) > 150 || mb_strlen($d['Dni']) > 20 || mb_strlen($d['Sector']) > 100) $error = 'Algún dato es demasiado largo.';
    elseif ($d['Cuil'] !== '' && !cuil_valido($d['Cuil'])) $error = 'El CUIL no es válido (revisá el dígito verificador).';
    $monto = $d['Monto'] === '' ? (float)$periodo['Monto'] : parse_importe($d['Monto']);
    if (!$error && ($monto === null || $monto < 0)) $error = 'El monto no es válido.';
    if (!$error && $d['Cuil'] !== '') {
      if ($d['Dni'] === '') $d['Dni'] = ltrim(substr($d['Cuil'], 2, 8), '0');
      elseif (ltrim(substr($d['Cuil'], 2, 8), '0') !== ltrim(preg_replace('/\D/', '', $d['Dni']), '0')) $error = 'El CUIL no coincide con el DNI.';
    }
    if (!$error) {
      $st = $pdo->prepare("SELECT ApellidoNombre FROM beneficiarios WHERE IdPeriodo = ? AND Legajo = ? AND IdBeneficiario <> ?");
      $st->execute([$periodo['IdPeriodo'], $d['Legajo'], $id]);
      if ($otro = $st->fetchColumn()) $error = 'El legajo ' . $d['Legajo'] . ' ya está en el período (' . $otro . ').';
    }
    if ($error) { flash('danger', $error); redirect($volver); }

    if ($b) {
      $pdo->prepare("UPDATE beneficiarios SET Legajo = ?, ApellidoNombre = ?, Dni = ?, Cuil = ?, Sector = ?, Monto = ? WHERE IdBeneficiario = ?")
          ->execute([$d['Legajo'], $d['ApellidoNombre'], $d['Dni'], $d['Cuil'], $d['Sector'], $monto, $id]);
      flash('success', 'Se guardaron los datos de ' . $d['ApellidoNombre'] . '.');
    } else {
      $pdo->beginTransaction();
      $st = $pdo->prepare("SELECT Codigo FROM beneficiarios WHERE IdPeriodo = ? FOR UPDATE");
      $st->execute([$periodo['IdPeriodo']]);
      $usados = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
      do { $codigo = generar_codigo(); } while (isset($usados[$codigo]));
      $pdo->prepare("INSERT INTO beneficiarios (IdPeriodo, Legajo, ApellidoNombre, Dni, Cuil, Sector, Monto, Codigo) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
          ->execute([$periodo['IdPeriodo'], $d['Legajo'], $d['ApellidoNombre'], $d['Dni'], $d['Cuil'], $d['Sector'], $monto, $codigo]);
      asegurar_pines($pdo, $periodo['IdPeriodo']);
      $pdo->commit();
      $st = $pdo->prepare("SELECT Pin FROM beneficiarios WHERE IdPeriodo = ? AND Legajo = ?");
      $st->execute([$periodo['IdPeriodo'], $d['Legajo']]);
      flash('success', $d['ApellidoNombre'] . ' se agregó al período ' . $periodo['Nombre'] . '. Su PIN es ' . $st->fetchColumn() . '.');
    }
    unset($_SESSION['form_benef']);
    redirect($listado . '&q=' . urlencode($d['Legajo']));
  }
  redirect($listado);
}

// Si volvió con error, se muestra lo que había escrito
$form = $_SESSION['form_benef'] ?? ($b ?: ['Legajo' => '', 'ApellidoNombre' => '', 'Dni' => '', 'Cuil' => '', 'Sector' => '', 'Monto' => '']);
unset($_SESSION['form_benef']);
$montoTxt = $form['Monto'] === '' ? '' : (is_numeric($form['Monto']) ? number_format((float)$form['Monto'], 2, ',', '.') : $form['Monto']);

require __DIR__ . '/inc/header.php';
?>
<div class="page-header">
  <h4><i class="bi bi-person-<?= $b ? 'gear' : 'plus' ?> me-2"></i><?= $b ? 'Modificar beneficiario' : 'Agregar beneficiario' ?> <span class="text-muted fw-normal">· <?= e($periodo['Nombre']) ?></span></h4>
  <a href="<?= e($listado) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Canjes</a>
</div>

<div class="card shadow-sm mb-3">
  <div class="card-body">
    <form method="post" class="row g-3" autocomplete="off">
      <?= csrf_field() ?><input type="hidden" name="accion" value="guardar">
      <input type="hidden" name="IdPeriodo" value="<?= (int)$periodo['IdPeriodo'] ?>"><input type="hidden" name="IdBeneficiario" value="<?= (int)$id ?>">
      <div class="col-md-3"><label class="form-label">Legajo *</label><input name="Legajo" class="form-control" required maxlength="20" value="<?= e($form['Legajo']) ?>" <?= $b ? '' : 'autofocus' ?>></div>
      <div class="col-md-9"><label class="form-label">Apellido y nombre *</label><input name="ApellidoNombre" class="form-control" required maxlength="150" placeholder="APELLIDO, NOMBRE" value="<?= e($form['ApellidoNombre']) ?>"></div>
      <div class="col-md-3"><label class="form-label">DNI</label><input name="Dni" class="form-control" maxlength="20" inputmode="numeric" value="<?= e($form['Dni']) ?>">
        <div class="form-text">Si lo dejás vacío se toma del CUIL.</div></div>
      <div class="col-md-3"><label class="form-label">CUIL</label><input name="Cuil" class="form-control" maxlength="13" inputmode="numeric" placeholder="20-12345678-9" value="<?= e(cuil_fmt($form['Cuil'])) ?>">
        <div class="form-text">Lo usa la plataforma de recibos.</div></div>
      <div class="col-md-3"><label class="form-label">Sector</label><input name="Sector" class="form-control" maxlength="100" value="<?= e($form['Sector']) ?>"></div>
      <div class="col-md-3"><label class="form-label">Monto del vale</label>
        <div class="input-group"><span class="input-group-text">$</span><input name="Monto" class="form-control" inputmode="decimal" placeholder="<?= e(number_format((float)$periodo['Monto'], 2, ',', '.')) ?>" value="<?= e($montoTxt) ?>"></div>
        <div class="form-text">Vacío: el del período.</div></div>
      <?php if ($b): ?>
        <div class="col-12 small text-muted">PIN <b class="codigo"><?= e($b['Pin']) ?></b> (no cambia)<?= $b['Canjeado'] ? ' · <span class="badge text-bg-success">Ya canjeó</span>' : '' ?></div>
      <?php else: ?>
        <div class="col-12 small text-muted">El PIN de 4 números se genera solo al guardar.</div>
      <?php endif; ?>
      <div class="col-12 d-flex gap-2"><button class="btn btn-brand"><i class="bi bi-check-lg me-1"></i>Guardar</button><a href="<?= e($listado) ?>" class="btn btn-outline-secondary">Cancelar</a></div>
    </form>
  </div>
</div>

<?php if ($b && !$b['NCanjes']): ?>
<form method="post" class="text-end" data-confirm="¿Quitás a <?= e($b['ApellidoNombre']) ?> (legajo <?= e($b['Legajo']) ?>) del período <?= e($periodo['Nombre']) ?>? Su PIN deja de valer.">
  <?= csrf_field() ?><input type="hidden" name="accion" value="quitar"><input type="hidden" name="IdBeneficiario" value="<?= (int)$id ?>">
  <button class="btn btn-sm btn-outline-danger"><i class="bi bi-person-dash me-1"></i>Quitar del período</button>
</form>
<?php endif; ?>
<?php require __DIR__ . '/inc/footer.php'; ?>

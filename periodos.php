<?php
require __DIR__ . '/inc/bootstrap.php';
require_admin();
$pageTitle = 'Períodos';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $accion = $_POST['accion'] ?? '';
  $id     = (int)($_POST['IdPeriodo'] ?? 0);

  if ($accion === 'guardar') {
    $nombre = trim($_POST['Nombre'] ?? '');
    $monto  = parse_importe($_POST['Monto'] ?? '');
    $desde  = trim($_POST['FechaDesde'] ?? '');
    $hasta  = trim($_POST['FechaHasta'] ?? '');
    $volver = 'periodos.php?' . ($id ? 'editar=' . $id : 'nuevo=1');
    if ($nombre === '' || mb_strlen($nombre) > 50) { flash('danger', 'El nombre es obligatorio (hasta 50 caracteres).'); redirect($volver); }
    if ($monto === null || $monto < 0) { flash('danger', 'El monto no es válido.'); redirect($volver); }
    foreach ([$desde, $hasta] as $f) {
      $d = DateTime::createFromFormat('Y-m-d', $f);
      if (!$d || $d->format('Y-m-d') !== $f) { flash('danger', 'Completá la vigencia: fecha desde y fecha hasta.'); redirect($volver); }
    }
    if ($hasta < $desde) { flash('danger', 'La fecha hasta no puede ser anterior a la fecha desde.'); redirect($volver); }

    $st = $pdo->prepare("SELECT 1 FROM periodos WHERE Nombre = ? AND IdPeriodo <> ?");
    $st->execute([$nombre, $id]);
    if ($st->fetchColumn()) { flash('danger', 'Ya existe un período con ese nombre.'); redirect($volver); }

    if ($id) {
      $pdo->prepare("UPDATE periodos SET Nombre = ?, Monto = ?, FechaDesde = ?, FechaHasta = ? WHERE IdPeriodo = ?")->execute([$nombre, $monto, $desde, $hasta, $id]);
      flash('success', 'Período actualizado. El monto nuevo se aplica a los beneficiarios que se importen sin monto.');
    } else {
      $pdo->prepare("INSERT INTO periodos (Nombre, Monto, FechaDesde, FechaHasta, IdUsuarioAlta) VALUES (?, ?, ?, ?, ?)")->execute([$nombre, $monto, $desde, $hasta, $_SESSION['IdUsuario']]);
      flash('success', "Período $nombre creado. Ahora importá el padrón de beneficiarios.");
    }
    redirect('periodos.php');
  }

  // ---------- Vaciar padrón: borra beneficiarios, canjes y anulaciones del período ----------
  if ($accion === 'vaciar' && $id) {
    $st = $pdo->prepare("SELECT Nombre FROM periodos WHERE IdPeriodo = ?");
    $st->execute([$id]);
    $nombre = $st->fetchColumn();
    if ($nombre === false) redirect('periodos.php');
    if (trim((string)($_POST['Confirmacion'] ?? '')) !== $nombre) {
      flash('danger', 'No se borró nada: para confirmar tenés que escribir exactamente el nombre del período.');
      redirect('periodos.php?vaciar=' . $id);
    }
    $pdo->beginTransaction();
    try {
      $st = $pdo->prepare("DELETE c FROM canjes c JOIN beneficiarios b ON b.IdBeneficiario = c.IdBeneficiario WHERE b.IdPeriodo = ?");
      $st->execute([$id]);
      $nCanjes = $st->rowCount();
      $st = $pdo->prepare("DELETE FROM beneficiarios WHERE IdPeriodo = ?");
      $st->execute([$id]);
      $nBenef = $st->rowCount();
      $pdo->commit();
    } catch (Throwable $ex) {
      $pdo->rollBack();
      throw $ex;
    }
    unset($_SESSION['import_padron']);
    flash('success', "Padrón de $nombre vaciado: se borraron $nBenef beneficiarios y $nCanjes registros de canje. Ya podés importar el padrón de nuevo.");
  }
  redirect('periodos.php');
}

// Datos para la pantalla de confirmación de "Vaciar padrón"
$vaciar = null;
if (!empty($_GET['vaciar'])) {
  $st = $pdo->prepare("
    SELECT p.IdPeriodo, p.Nombre,
           (SELECT COUNT(*) FROM beneficiarios b WHERE b.IdPeriodo = p.IdPeriodo) AS Beneficiarios,
           (SELECT COUNT(*) FROM canjes c JOIN beneficiarios b ON b.IdBeneficiario = c.IdBeneficiario WHERE b.IdPeriodo = p.IdPeriodo AND c.Vigente = 1) AS Canjes,
           (SELECT COUNT(*) FROM canjes c JOIN beneficiarios b ON b.IdBeneficiario = c.IdBeneficiario WHERE b.IdPeriodo = p.IdPeriodo AND c.Vigente IS NULL) AS Anulados
    FROM periodos p WHERE p.IdPeriodo = ?");
  $st->execute([(int)$_GET['vaciar']]);
  $vaciar = $st->fetch() ?: null;
}

$form = null;
if (isset($_GET['nuevo'])) {
  // Vale cada 6 meses: por defecto vigente desde hoy por 6 meses
  $form = ['IdPeriodo' => 0, 'Nombre' => date('Y') . '-' . (date('n') <= 6 ? '1' : '2') . 'º semestre', 'Monto' => '',
           'FechaDesde' => date('Y-m-d'), 'FechaHasta' => date('Y-m-d', strtotime('+6 months -1 day'))];
} elseif (!empty($_GET['editar'])) {
  $st = $pdo->prepare("SELECT * FROM periodos WHERE IdPeriodo = ?");
  $st->execute([(int)$_GET['editar']]);
  $form = $st->fetch() ?: null;
}

$periodos = $pdo->query("
  SELECT p.*, COUNT(b.IdBeneficiario) AS Beneficiarios, COUNT(c.IdCanje) AS Canjeados,
         COALESCE(SUM(b.Monto), 0) AS MontoTotal
  FROM periodos p
  LEFT JOIN beneficiarios b ON b.IdPeriodo = p.IdPeriodo
  LEFT JOIN canjes c ON c.IdBeneficiario = b.IdBeneficiario AND c.Vigente = 1
  GROUP BY p.IdPeriodo ORDER BY p.IdPeriodo DESC")->fetchAll();

require __DIR__ . '/inc/header.php';
?>
<div class="page-header">
  <h4><i class="bi bi-calendar3 me-2"></i>Períodos</h4>
  <a href="periodos.php?nuevo=1" class="btn btn-brand"><i class="bi bi-plus-lg me-1"></i>Nuevo período</a>
</div>

<?php if ($vaciar): ?>
<div class="card shadow-sm mb-4 border-danger">
  <div class="card-header fw-semibold text-bg-danger"><i class="bi bi-trash3 me-1"></i>Vaciar padrón · <?= e($vaciar['Nombre']) ?></div>
  <div class="card-body">
    <?php if (!$vaciar['Beneficiarios']): ?>
      <p class="mb-3">El padrón de este período ya está vacío.</p>
      <a href="periodos.php" class="btn btn-outline-secondary">Volver</a>
    <?php else: ?>
      <p class="mb-2">Se van a borrar <b>definitivamente</b>:</p>
      <ul>
        <li><b><?= (int)$vaciar['Beneficiarios'] ?></b> beneficiarios, con sus PIN.</li>
        <li class="<?= $vaciar['Canjes'] ? 'text-danger fw-semibold' : '' ?>"><b><?= (int)$vaciar['Canjes'] ?></b> canjes registrados (fecha, hora, usuario y equipo de cada uno).</li>
        <?php if ($vaciar['Anulados']): ?><li><b><?= (int)$vaciar['Anulados'] ?></b> canjes anulados del historial.</li><?php endif; ?>
      </ul>
      <p class="small text-muted">El período queda creado, con su nombre, monto y vigencia. Al volver a importar se generan PIN nuevos.
        <?php if ($vaciar['Canjes']): ?><br><b>Antes de seguir, conviene bajar el Excel del período</b> desde <a href="canjes.php?periodo=<?= (int)$vaciar['IdPeriodo'] ?>&amp;csv=1">Exportar a Excel</a> para tener el registro de los canjes.<?php endif; ?></p>
      <form method="post" class="row g-2 align-items-end" autocomplete="off">
        <?= csrf_field() ?><input type="hidden" name="accion" value="vaciar"><input type="hidden" name="IdPeriodo" value="<?= (int)$vaciar['IdPeriodo'] ?>">
        <div class="col-md-6"><label class="form-label">Para confirmar, escribí el nombre del período: <b><?= e($vaciar['Nombre']) ?></b></label>
          <input name="Confirmacion" class="form-control" required autofocus></div>
        <div class="col-md-6 d-flex gap-2"><button class="btn btn-danger"><i class="bi bi-trash3 me-1"></i>Vaciar padrón</button><a href="periodos.php" class="btn btn-outline-secondary">Cancelar</a></div>
      </form>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<?php if ($form): ?>
<div class="card shadow-sm mb-4">
  <div class="card-header fw-semibold"><?= $form['IdPeriodo'] ? 'Modificar período' : 'Alta de período' ?></div>
  <div class="card-body">
    <form method="post" class="row g-3" autocomplete="off">
      <?= csrf_field() ?><input type="hidden" name="accion" value="guardar"><input type="hidden" name="IdPeriodo" value="<?= (int)$form['IdPeriodo'] ?>">
      <div class="col-md-5"><label class="form-label">Nombre *</label><input name="Nombre" class="form-control" required maxlength="50" value="<?= e($form['Nombre']) ?>"></div>
      <div class="col-md-4"><label class="form-label">Monto del vale</label>
        <div class="input-group"><span class="input-group-text">$</span><input name="Monto" class="form-control" inputmode="decimal" value="<?= $form['Monto'] !== '' ? e(number_format((float)$form['Monto'], 2, ',', '.')) : '' ?>"></div>
        <div class="form-text">Se usa para los beneficiarios que se importen sin monto.</div></div>
      <div class="col-md-3"></div>
      <div class="col-md-3"><label class="form-label">Vigencia desde *</label><input type="date" name="FechaDesde" class="form-control" required value="<?= e($form['FechaDesde']) ?>"></div>
      <div class="col-md-3"><label class="form-label">Vigencia hasta *</label><input type="date" name="FechaHasta" class="form-control" required value="<?= e($form['FechaHasta']) ?>">
        <div class="form-text">Inclusive. Fuera de estas fechas no se pueden marcar canjes.</div></div>
      <div class="col-12 d-flex gap-2"><button class="btn btn-brand">Guardar</button><a href="periodos.php" class="btn btn-outline-secondary">Cancelar</a></div>
    </form>
  </div>
</div>
<?php endif; ?>

<div class="card shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead class="table-light"><tr><th>Período</th><th>Vigencia</th><th class="text-end">Monto vale</th><th class="text-center">Beneficiarios</th><th class="text-center">Canjeados</th><th class="text-end">Monto total</th><th>Estado</th><th></th></tr></thead>
      <tbody>
      <?php if (!$periodos): ?><tr><td colspan="8" class="text-center text-muted py-4">Todavía no hay períodos.</td></tr><?php endif; ?>
      <?php foreach ($periodos as $p): ?>
        <?php $hoy = date('Y-m-d'); $vigente = periodo_bloqueo($p) === null; ?>
        <tr class="<?= $vigente || ($p['FechaDesde'] && $hoy < $p['FechaDesde']) ? '' : 'text-muted' ?>">
          <td class="fw-semibold"><a href="canjes.php?periodo=<?= (int)$p['IdPeriodo'] ?>"><?= e($p['Nombre']) ?></a></td>
          <td class="small text-nowrap"><?= e(vigencia_txt($p)) ?></td>
          <td class="text-end text-nowrap"><?= pesos($p['Monto']) ?></td>
          <td class="text-center"><?= (int)$p['Beneficiarios'] ?></td>
          <td class="text-center"><?= (int)$p['Canjeados'] ?><?= $p['Beneficiarios'] ? ' <span class="small text-muted">(' . round($p['Canjeados'] * 100 / $p['Beneficiarios']) . '%)</span>' : '' ?></td>
          <td class="text-end text-nowrap"><?= pesos($p['MontoTotal']) ?></td>
          <td><?php
            if ($vigente)                                         echo '<span class="badge text-bg-success">Vigente</span>';
            elseif (!$p['FechaDesde'] || !$p['FechaHasta'])      echo '<span class="badge text-bg-warning">Sin vigencia cargada</span>';
            elseif ($hoy < $p['FechaDesde'])                     echo '<span class="badge text-bg-info">Todavía no vigente</span>';
            else                                                 echo '<span class="badge text-bg-secondary">Vencido</span>';
          ?></td>
          <td class="text-end text-nowrap">
            <a href="importar.php?periodo=<?= (int)$p['IdPeriodo'] ?>" class="btn btn-sm btn-outline-secondary" title="Importar padrón"><i class="bi bi-upload"></i></a>
            <a href="periodos.php?editar=<?= (int)$p['IdPeriodo'] ?>" class="btn btn-sm btn-outline-primary" title="Modificar"><i class="bi bi-pencil"></i></a>
            <?php if ($p['Beneficiarios']): ?>
            <a href="periodos.php?vaciar=<?= (int)$p['IdPeriodo'] ?>" class="btn btn-sm btn-outline-danger" title="Vaciar padrón"><i class="bi bi-trash3"></i></a>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>

<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();
$pageTitle = 'Canjes';
$pdo = db();

$periodos = $pdo->query("SELECT IdPeriodo, Nombre, Monto, FechaDesde, FechaHasta FROM periodos ORDER BY IdPeriodo DESC")->fetchAll();

// Período elegido; por defecto el último vigente hoy
$idPeriodo = (int)($_GET['periodo'] ?? $_POST['IdPeriodo'] ?? 0);
$periodo = null;
foreach ($periodos as $p) if ((int)$p['IdPeriodo'] === $idPeriodo) $periodo = $p;
if (!$periodo) foreach ($periodos as $p) if (!$periodo && periodo_bloqueo($p) === null) $periodo = $p;
if (!$periodo && $periodos) $periodo = $periodos[0];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $accion = $_POST['accion'] ?? '';
  $volver = 'canjes.php?' . http_build_query(['periodo' => $_POST['IdPeriodo'] ?? '', 'q' => $_POST['q'] ?? '', 'estado' => $_POST['estado'] ?? '']);

  // ---------- Marcar canje ----------
  if ($accion === 'marcar') {
    $id = (int)($_POST['IdBeneficiario'] ?? 0);
    $eq = equipo_actual();
    $pdo->beginTransaction();
    try {
      // Bloquea la fila: si dos personas marcan el mismo vale a la vez, la segunda ve el canje de la primera
      $st = $pdo->prepare("SELECT b.ApellidoNombre, b.Legajo, b.Pin, p.Nombre, p.FechaDesde, p.FechaHasta FROM beneficiarios b
                           JOIN periodos p ON p.IdPeriodo = b.IdPeriodo WHERE b.IdBeneficiario = ? FOR UPDATE");
      $st->execute([$id]);
      $b = $st->fetch();
      $st = $pdo->prepare("SELECT c.FechaHora, TRIM(CONCAT_WS(' ', u.Nombre, u.Apellido)) AS Usuario
                           FROM canjes c JOIN usuarios u ON u.IdUsuario = c.IdUsuario
                           WHERE c.IdBeneficiario = ? AND c.Vigente = 1");
      $st->execute([$id]);
      $previo = $st->fetch();

      if (!$b) flash('danger', 'Beneficiario inexistente.');
      // La cajera (rol Usuario) solo puede canjear con el PIN; el admin también desde el listado
      elseif (!is_admin() && (string)($_POST['Pin'] ?? '') !== (string)$b['Pin']) flash('danger', 'El canje se registra con el PIN del empleado.');
      elseif ($bloqueo = periodo_bloqueo($b)) flash('danger', $bloqueo);
      elseif ($previo) flash('warning', "El vale de {$b['ApellidoNombre']} ya fue canjeado el " . fechahora_ar($previo['FechaHora']) . " por {$previo['Usuario']}.");
      else {
        $pdo->prepare("INSERT INTO canjes (IdBeneficiario, FechaHora, IdUsuario, UsuarioWindows, Equipo, IP, UserAgent)
                       VALUES (?, NOW(), ?, ?, ?, ?, ?)")
            ->execute([$id, $_SESSION['IdUsuario'], $eq['wu'], $eq['pc'], $_SERVER['REMOTE_ADDR'] ?? '',
                       substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)]);
        flash('success', "Canje registrado: {$b['ApellidoNombre']} (legajo {$b['Legajo']}).");
      }
      $pdo->commit();
    } catch (Throwable $ex) {
      $pdo->rollBack();
      throw $ex;
    }
    redirect($volver);
  }

  // ---------- Anular canje (solo admin, con motivo, dentro de la vigencia) ----------
  if ($accion === 'anular' && is_admin()) {
    $motivo = mb_substr(trim((string)($_POST['Motivo'] ?? '')), 0, 255);
    if ($motivo === '') { flash('danger', 'Indicá el motivo de la anulación.'); redirect($volver); }
    $st = $pdo->prepare("SELECT p.Nombre, p.FechaDesde, p.FechaHasta FROM canjes c
                         JOIN beneficiarios b ON b.IdBeneficiario = c.IdBeneficiario
                         JOIN periodos p ON p.IdPeriodo = b.IdPeriodo WHERE c.IdCanje = ?");
    $st->execute([(int)($_POST['IdCanje'] ?? 0)]);
    $pc = $st->fetch();
    if ($pc && ($b = periodo_bloqueo($pc))) { flash('danger', $b); redirect($volver); }
    $st = $pdo->prepare("UPDATE canjes SET Vigente = NULL, FechaAnulacion = NOW(), IdUsuarioAnulacion = ?, MotivoAnulacion = ?
                         WHERE IdCanje = ? AND Vigente = 1");
    $st->execute([$_SESSION['IdUsuario'], $motivo, (int)($_POST['IdCanje'] ?? 0)]);
    flash($st->rowCount() ? 'success' : 'danger', $st->rowCount() ? 'Canje anulado. El vale vuelve a quedar pendiente.' : 'El canje no existe o ya estaba anulado.');
    redirect($volver);
  }
  redirect($volver);
}

if (!$periodo) {
  require __DIR__ . '/inc/header.php';
  echo '<div class="page-header"><h4><i class="bi bi-ticket-perforated me-2"></i>Canjes de vales</h4></div>';
  echo '<div class="alert alert-light border">Todavía no hay períodos cargados.';
  if (is_admin()) echo ' <a href="periodos.php">Creá un período</a> y después <a href="importar.php">importá el padrón</a>.';
  echo '</div>';
  require __DIR__ . '/inc/footer.php';
  exit;
}
$idPeriodo = (int)$periodo['IdPeriodo'];
$bloqueo = periodo_bloqueo($periodo);
asegurar_pines($pdo, $idPeriodo);

// ---------- Canjear con PIN: la cajera tipea el PIN que le dice el empleado ----------
$pin = preg_replace('/\D/', '', (string)($_GET['pin'] ?? ''));
$pinRow = null;
if ($pin !== '') {
  $st = $pdo->prepare("
    SELECT b.*, c.IdCanje, c.FechaHora, TRIM(CONCAT_WS(' ', u.Nombre, u.Apellido)) AS Usuario
    FROM beneficiarios b
    LEFT JOIN canjes c ON c.IdBeneficiario = b.IdBeneficiario AND c.Vigente = 1
    LEFT JOIN usuarios u ON u.IdUsuario = c.IdUsuario
    WHERE b.IdPeriodo = ? AND b.Pin = ?");
  $st->execute([$idPeriodo, $pin]);
  $pinRow = $st->fetch() ?: null;
}

$q      = trim($_GET['q'] ?? '');
$estado = $_GET['estado'] ?? 'todos';

$where = ['b.IdPeriodo = ?'];
$args  = [$idPeriodo];
if ($q !== '') {
  $where[] = '(b.Legajo = ? OR b.Dni = ? OR (b.Cuil <> \'\' AND b.Cuil = ?) OR b.Codigo = ? OR b.ApellidoNombre LIKE ?' . (is_admin() ? ' OR b.Pin = ?' : '') . ')';
  array_push($args, $q, $q, cuil_limpio($q), strtoupper($q), "%$q%");
  if (is_admin()) $args[] = $q;
}
switch ($estado) {
  case 'pendientes': $where[] = 'c.IdCanje IS NULL'; break;
  case 'canjeados':  $where[] = 'c.IdCanje IS NOT NULL'; break;
  case 'sincuil':    if (is_admin()) { $where[] = "b.Cuil = ''"; break; } $estado = 'todos'; break;
  default:           $estado = 'todos';
}

$csv = !empty($_GET['csv']) && is_admin();
$st = $pdo->prepare("
  SELECT b.*, c.IdCanje, c.FechaHora, c.UsuarioWindows, c.Equipo, c.IP,
         TRIM(CONCAT_WS(' ', u.Nombre, u.Apellido)) AS Usuario, u.User
  FROM beneficiarios b
  LEFT JOIN canjes c ON c.IdBeneficiario = b.IdBeneficiario AND c.Vigente = 1
  LEFT JOIN usuarios u ON u.IdUsuario = c.IdUsuario
  WHERE " . implode(' AND ', $where) . "
  ORDER BY b.ApellidoNombre" . ($csv ? '' : ' LIMIT 500'));
$st->execute($args);
$rows = $st->fetchAll();

// ---------- Exportar CSV (Excel) ----------
if ($csv) {
  // Las anulaciones van aparte, como historial
  $an = $pdo->prepare("
    SELECT c.IdBeneficiario, c.FechaHora, c.FechaAnulacion, c.MotivoAnulacion,
           TRIM(CONCAT_WS(' ', ua.Nombre, ua.Apellido)) AS Anulo
    FROM canjes c JOIN beneficiarios b ON b.IdBeneficiario = c.IdBeneficiario
    LEFT JOIN usuarios ua ON ua.IdUsuario = c.IdUsuarioAnulacion
    WHERE b.IdPeriodo = ? AND c.Vigente IS NULL ORDER BY c.FechaAnulacion");
  $an->execute([$idPeriodo]);
  $anulados = [];
  foreach ($an as $a) {
    $anulados[$a['IdBeneficiario']][] = 'Anulado ' . fechahora_ar($a['FechaAnulacion']) . ' por ' . $a['Anulo'] . ' (canje del ' . fechahora_ar($a['FechaHora']) . '): ' . $a['MotivoAnulacion'];
  }

  ob_end_clean();
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="vales_uniforme_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $periodo['Nombre']) . '_' . date('Ymd_His') . '.csv"');
  $out = fopen('php://output', 'w');
  fwrite($out, "\xEF\xBB\xBF");
  fputcsv($out, ['Legajo', 'Apellido y nombre', 'DNI', 'CUIL', 'Sector', 'Monto', 'PIN', 'Estado', 'Fecha canje', 'Hora canje',
                 'Registro', 'Usuario sistema', 'Usuario Windows', 'Equipo', 'IP', 'Anulaciones'], ';');
  foreach ($rows as $r) {
    $ts = $r['FechaHora'] ? strtotime($r['FechaHora']) : null;
    fputcsv($out, [$r['Legajo'], $r['ApellidoNombre'], $r['Dni'], cuil_fmt($r['Cuil']), $r['Sector'], number_format($r['Monto'], 2, ',', ''), $r['Pin'],
                   $r['IdCanje'] ? 'Canjeado' : 'Pendiente', $ts ? date('d/m/Y', $ts) : '', $ts ? date('H:i:s', $ts) : '',
                   $r['Usuario'], $r['User'], $r['UsuarioWindows'], $r['Equipo'], $r['IP'],
                   implode(' | ', $anulados[$r['IdBeneficiario']] ?? [])], ';');
  }
  exit;
}

$st = $pdo->prepare("
  SELECT COUNT(*) AS total, COUNT(c.IdCanje) AS canj,
         COALESCE(SUM(CASE WHEN c.IdCanje IS NOT NULL THEN b.Monto END), 0) AS monto_canj,
         SUM(DATE(c.FechaHora) = CURDATE()) AS hoy
  FROM beneficiarios b
  LEFT JOIN canjes c ON c.IdBeneficiario = b.IdBeneficiario AND c.Vigente = 1
  WHERE b.IdPeriodo = ?");
$st->execute([$idPeriodo]);
$stats = $st->fetch();

$eq = equipo_actual();
$qs = ['periodo' => $idPeriodo, 'q' => $q, 'estado' => $estado];
$hidden = '<input type="hidden" name="IdPeriodo" value="' . $idPeriodo . '"><input type="hidden" name="q" value="' . e($q) . '"><input type="hidden" name="estado" value="' . e($estado) . '">';

require __DIR__ . '/inc/header.php';
?>
<div class="page-header">
  <div>
    <h4><i class="bi bi-ticket-perforated me-2"></i>Canjes de vales <span class="text-muted fw-normal">· <?= e($periodo['Nombre']) ?></span></h4>
    <div class="small text-muted"><i class="bi bi-calendar-range me-1"></i>Vigencia: <?= e(vigencia_txt($periodo)) ?></div>
  </div>
  <?php if (is_admin()): ?>
    <div class="d-flex flex-wrap gap-2">
      <?php if (empty($periodo['FechaHasta']) || $periodo['FechaHasta'] >= date('Y-m-d')): ?>
        <a href="beneficiario.php?periodo=<?= (int)$idPeriodo ?>" class="btn btn-outline-secondary"><i class="bi bi-person-plus me-1"></i>Agregar beneficiario</a>
      <?php endif; ?>
      <div class="dropdown">
        <button class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-file-earmark-pdf me-1"></i>Vales PDF</button>
        <ul class="dropdown-menu dropdown-menu-end">
          <li><a class="dropdown-item" href="vale_pdf.php?periodo=<?= (int)$idPeriodo ?>&tipo=muestra"><i class="bi bi-eye me-2"></i>Muestra (4 vales)</a></li>
          <li><a class="dropdown-item" href="vale_pdf.php?periodo=<?= (int)$idPeriodo ?>&tipo=todos"><i class="bi bi-file-zip me-2"></i>Todos los vales (ZIP)</a></li>
          <li><form action="vale_pdf.php" class="px-3 py-1" style="min-width:16rem">
            <input type="hidden" name="periodo" value="<?= (int)$idPeriodo ?>"><input type="hidden" name="tipo" value="muestra">
            <label class="form-label small mb-1">Muestra de estos legajos</label>
            <div class="input-group input-group-sm"><input name="legajos" class="form-control" placeholder="1288, 603, 1424" required><button class="btn btn-outline-secondary"><i class="bi bi-download"></i></button></div>
          </form></li>
          <li><hr class="dropdown-divider"></li>
          <li><span class="dropdown-item-text small text-muted">Un PDF por persona, con el CUIL como nombre.</span></li>
        </ul>
      </div>
      <a href="canjes.php?<?= e(http_build_query($qs + ['csv' => 1])) ?>" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Exportar a Excel</a>
    </div>
  <?php endif; ?>
</div>

<?php if (!$eq['wu']): ?>
  <div class="alert alert-warning py-2"><i class="bi bi-exclamation-triangle-fill me-1"></i>
    Este equipo no está identificado: los canjes se van a grabar sin usuario de Windows. Abrí el sitio desde el acceso directo <b>Uniforme</b> del escritorio.</div>
<?php endif; ?>
<?php if ($bloqueo): ?>
  <div class="alert alert-secondary py-2"><i class="bi bi-lock-fill me-1"></i><?= e($bloqueo) ?></div>
<?php endif; ?>

<?php if (!$bloqueo || $pin !== ''): ?>
<div class="card shadow-sm mb-4 pin-card">
  <div class="card-body">
    <div class="row g-3 align-items-center">
      <form class="col-lg-4" method="get" autocomplete="off">
        <input type="hidden" name="periodo" value="<?= $idPeriodo ?>">
        <label class="form-label fw-semibold mb-1"><i class="bi bi-123 me-1"></i>Canjear con PIN</label>
        <div class="input-group input-group-lg">
          <input name="pin" class="form-control pin-input" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" placeholder="····" value="<?= e($pin) ?>" <?= $pinRow ? '' : 'autofocus' ?> required>
          <button class="btn btn-brand"><i class="bi bi-search"></i></button>
        </div>
        <div class="form-text">El PIN de 4 números que te dice el empleado.</div>
      </form>
      <div class="col-lg-8">
        <?php if ($pin !== '' && !$pinRow): ?>
          <div class="alert alert-danger mb-0"><i class="bi bi-x-octagon-fill me-1"></i>No hay ningún vale con el PIN <b><?= e($pin) ?></b> en el período <?= e($periodo['Nombre']) ?>. Pedile que lo repita.</div>
        <?php elseif ($pinRow): ?>
          <div class="pin-persona p-3 rounded-3 <?= $pinRow['IdCanje'] ? 'bg-light' : 'pin-ok' ?>">
            <div class="d-flex flex-wrap gap-3 align-items-center justify-content-between">
              <div>
                <div class="fs-4 fw-bold"><?= e($pinRow['ApellidoNombre']) ?></div>
                <div class="text-muted">Legajo <b><?= e($pinRow['Legajo']) ?></b><?= $pinRow['Cuil'] !== '' ? ' · CUIL <b>' . e(cuil_fmt($pinRow['Cuil'])) . '</b>' : ($pinRow['Dni'] !== '' ? ' · DNI <b>' . e($pinRow['Dni']) . '</b>' : '') ?><?= $pinRow['Sector'] !== '' ? ' · ' . e($pinRow['Sector']) : '' ?></div>
                <div class="fs-5 mt-1">Vale de <b><?= pesos($pinRow['Monto']) ?></b></div>
              </div>
              <div class="text-end">
                <?php if ($pinRow['IdCanje']): ?>
                  <span class="badge text-bg-success fs-6">Ya canjeado</span>
                  <div class="small text-muted mt-1"><?= fechahora_ar($pinRow['FechaHora']) ?> · <?= e($pinRow['Usuario']) ?></div>
                <?php elseif ($bloqueo): ?>
                  <span class="badge text-bg-secondary fs-6">Fuera de vigencia</span>
                <?php else: ?>
                  <form method="post" data-confirm="¿Confirmás el canje del vale de <?= e($pinRow['ApellidoNombre']) ?> por <?= e(pesos($pinRow['Monto'])) ?>?">
                    <?= csrf_field() ?><input type="hidden" name="IdPeriodo" value="<?= $idPeriodo ?>"><input type="hidden" name="accion" value="marcar"><input type="hidden" name="IdBeneficiario" value="<?= (int)$pinRow['IdBeneficiario'] ?>"><input type="hidden" name="Pin" value="<?= e($pinRow['Pin']) ?>">
                    <button class="btn btn-brand btn-lg" autofocus><i class="bi bi-check2-circle me-1"></i>Confirmar canje</button>
                  </form>
                <?php endif; ?>
              </div>
            </div>
          </div>
        <?php else: ?>
          <div class="text-muted small"><i class="bi bi-info-circle me-1"></i>Al ingresar el PIN vas a ver nombre, legajo y DNI para confirmar que es la persona.</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-6 col-md-3"><a class="stat-link" href="canjes.php?<?= e(http_build_query(['periodo' => $idPeriodo])) ?>">
    <div class="card stat-card shadow-sm" style="--c:#7a4a26"><div class="card-body"><div class="small text-muted">Beneficiarios</div><div class="num"><?= (int)$stats['total'] ?></div></div></div></a></div>
  <div class="col-6 col-md-3"><a class="stat-link" href="canjes.php?<?= e(http_build_query(['periodo' => $idPeriodo, 'estado' => 'pendientes'])) ?>">
    <div class="card stat-card shadow-sm" style="--c:#e0a800"><div class="card-body"><div class="small text-muted">Pendientes</div><div class="num"><?= (int)$stats['total'] - (int)$stats['canj'] ?></div></div></div></a></div>
  <div class="col-6 col-md-3"><a class="stat-link" href="canjes.php?<?= e(http_build_query(['periodo' => $idPeriodo, 'estado' => 'canjeados'])) ?>">
    <div class="card stat-card shadow-sm" style="--c:#198754"><div class="card-body"><div class="small text-muted">Canjeados <span class="text-success">(hoy <?= (int)$stats['hoy'] ?>)</span></div><div class="num text-success"><?= (int)$stats['canj'] ?></div></div></div></a></div>
  <div class="col-6 col-md-3">
    <div class="card stat-card shadow-sm" style="--c:#198754"><div class="card-body"><div class="small text-muted">Monto canjeado</div><div class="num fs-4"><?= pesos($stats['monto_canj']) ?></div></div></div></div>
</div>

<form class="card card-body shadow-sm mb-3" method="get">
  <div class="row g-2 align-items-end">
    <div class="col-6 col-md-3"><label class="form-label small mb-1">Período</label>
      <select name="periodo" class="form-select" onchange="this.form.submit()">
        <?php foreach ($periodos as $p): ?>
          <option value="<?= (int)$p['IdPeriodo'] ?>" <?= (int)$p['IdPeriodo'] === $idPeriodo ? 'selected' : '' ?>><?= e($p['Nombre']) ?><?= periodo_bloqueo($p) ? ' (fuera de vigencia)' : '' ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1">Estado</label>
      <select name="estado" class="form-select" onchange="this.form.submit()">
        <?php foreach (['todos' => 'Todos', 'pendientes' => 'Pendientes', 'canjeados' => 'Canjeados'] + (is_admin() ? ['sincuil' => 'Sin CUIL'] : []) as $k => $v): ?>
          <option value="<?= $k ?>" <?= $estado === $k ? 'selected' : '' ?>><?= $v ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="col-12 col-md-6"><label class="form-label small mb-1">Buscar</label>
      <input name="q" class="form-control" value="<?= e($q) ?>" placeholder="Legajo, DNI, CUIL<?= is_admin() ? ', PIN' : '' ?> o apellido"></div>
    <div class="col-md-1 d-grid"><button class="btn btn-outline-secondary"><i class="bi bi-search"></i></button></div>
  </div>
</form>

<div class="card shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead class="table-light"><tr>
        <th>Legajo</th><th>Apellido y nombre</th><th class="d-none d-md-table-cell">CUIL / DNI</th><th class="d-none d-lg-table-cell">Sector</th><?php if (is_admin()): ?><th class="d-none d-md-table-cell">PIN</th><?php endif; ?><th class="text-end d-none d-sm-table-cell">Monto</th><th>Estado</th><th></th>
      </tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="8" class="text-center text-muted py-4">No hay beneficiarios con esos filtros.</td></tr><?php endif; ?>
      <?php foreach ($rows as $r):
        $exacto = $q !== '' && in_array(strtoupper($q), [strtoupper($r['Legajo']), strtoupper($r['Dni']), $r['Codigo'], is_admin() ? $r['Pin'] : null], true)
          || ($q !== '' && $r['Cuil'] !== '' && cuil_limpio($q) === $r['Cuil']); ?>
        <tr class="<?= $r['IdCanje'] ? 'canjeado' : '' ?> <?= $exacto ? 'encontrado' : '' ?>">
          <td class="fw-semibold"><?= e($r['Legajo']) ?></td>
          <td><?= e($r['ApellidoNombre']) ?></td>
          <td class="d-none d-md-table-cell text-nowrap"><?= $r['Cuil'] !== '' ? e(cuil_fmt($r['Cuil'])) : e($r['Dni']) . (is_admin() ? ' <span class="badge text-bg-warning" title="Falta el CUIL">sin CUIL</span>' : '') ?></td>
          <td class="small d-none d-lg-table-cell"><?= e($r['Sector']) ?></td>
          <?php if (is_admin()): ?><td class="codigo d-none d-md-table-cell"><?= e($r['Pin']) ?></td><?php endif; ?>
          <td class="text-end text-nowrap d-none d-sm-table-cell"><?= pesos($r['Monto']) ?></td>
          <td>
            <?php if ($r['IdCanje']): ?>
              <span class="badge text-bg-success">Canjeado</span>
              <div class="small text-muted"><?= fechahora_ar($r['FechaHora']) ?> · <?= e($r['Usuario']) ?></div>
              <?php if ($r['UsuarioWindows'] || $r['Equipo']): ?>
                <div class="small text-muted"><i class="bi bi-pc-display me-1"></i><?= e(trim($r['UsuarioWindows'] . ' · ' . $r['Equipo'], ' ·')) ?></div>
              <?php endif; ?>
            <?php else: ?>
              <span class="badge text-bg-warning">Pendiente</span>
            <?php endif; ?>
          </td>
          <td class="text-end text-nowrap">
            <?php if (!$r['IdCanje'] && !$bloqueo && is_admin()): ?>
              <form method="post" class="d-inline" data-confirm="¿Confirmás el canje del vale de <?= e($r['ApellidoNombre']) ?> (legajo <?= e($r['Legajo']) ?>) por <?= e(pesos($r['Monto'])) ?>?">
                <?= csrf_field() ?><?= $hidden ?><input type="hidden" name="accion" value="marcar"><input type="hidden" name="IdBeneficiario" value="<?= (int)$r['IdBeneficiario'] ?>">
                <button class="btn btn-sm btn-brand"><i class="bi bi-check2-circle me-1"></i>Marcar canje</button>
              </form>
            <?php elseif ($r['IdCanje'] && is_admin() && !$bloqueo): ?>
              <form method="post" class="d-inline" data-motivo data-confirm="Motivo de la anulación del canje de <?= e($r['ApellidoNombre']) ?>:">
                <?= csrf_field() ?><?= $hidden ?><input type="hidden" name="accion" value="anular"><input type="hidden" name="IdCanje" value="<?= (int)$r['IdCanje'] ?>"><input type="hidden" name="Motivo" value="">
                <button class="btn btn-sm btn-outline-danger" title="Anular canje"><i class="bi bi-x-circle"></i></button>
              </form>
            <?php endif; ?>
            <?php if (is_admin()): ?>
              <a href="vale_pdf.php?id=<?= (int)$r['IdBeneficiario'] ?>" target="_blank" class="btn btn-sm btn-outline-secondary" title="Ver vale PDF"><i class="bi bi-file-earmark-pdf"></i></a>
              <a href="beneficiario.php?id=<?= (int)$r['IdBeneficiario'] ?>" class="btn btn-sm btn-outline-secondary" title="Modificar datos"><i class="bi bi-pencil"></i></a>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php if (count($rows) === 500): ?><p class="small text-muted mt-2">Se muestran los primeros 500. Usá el buscador para encontrar a una persona.</p><?php endif; ?>
<?php require __DIR__ . '/inc/footer.php'; ?>

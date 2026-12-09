<?php
// Panel oculto de licencia. Uso exclusivo del dueño del sistema (igual que en RRHH y Muestras).
// No está linkeado desde ningún lado de la app ni depende del login de usuarios.
require __DIR__ . '/inc/bootstrap.php';

$err = ''; $msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $accion = $_POST['accion'] ?? '';
  try {
    if ($accion === 'login') {
      if (!licencia_verificar_clave($_POST['clave'] ?? '')) { sleep(2); throw new Exception('Clave incorrecta.'); }
      session_regenerate_id(true);
      $_SESSION['licencia_ok'] = true;
    } elseif ($accion === 'salir') {
      unset($_SESSION['licencia_ok']);
    } elseif ($accion === 'actualizar') {
      if (empty($_SESSION['licencia_ok'])) throw new Exception('Sesión no autenticada.');
      $nueva = trim((string)($_POST['FechaVencimiento'] ?? ''));
      $f = DateTime::createFromFormat('Y-m-d', $nueva);
      if (!$f || $f->format('Y-m-d') !== $nueva) throw new Exception('Fecha inválida.');
      db()->prepare("INSERT INTO licencia_sistema (Id, FechaVencimiento, FechaUltimoCambio) VALUES (1, ?, NOW())
                     ON DUPLICATE KEY UPDATE FechaVencimiento = VALUES(FechaVencimiento), FechaUltimoCambio = NOW()")
          ->execute([$nueva]);
      $msg = 'Fecha de vencimiento actualizada.';
    }
  } catch (Throwable $e) {
    $err = ($e instanceof PDOException) ? 'Error de base de datos: ¿existe la tabla licencia_sistema? (sql/licencia_schema.sql)' : $e->getMessage();
  }
}

$autenticado = !empty($_SESSION['licencia_ok']);
$lic = null;
if ($autenticado) {
  try { $lic = db()->query("SELECT FechaVencimiento, FechaUltimoCambio FROM licencia_sistema WHERE Id = 1")->fetch(); }
  catch (Throwable $e) { $err = $err ?: 'No se pudo leer licencia_sistema. ¿Corriste sql/licencia_schema.sql?'; }
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Panel</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-dark d-flex align-items-center" style="min-height:100vh">
<div class="container">
  <div class="row justify-content-center">
    <div class="col-md-5">
      <?php if ($msg): ?><div class="alert alert-success"><?= e($msg) ?></div><?php endif; ?>
      <?php if ($err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endif; ?>

      <?php if (!$autenticado): ?>
        <div class="card shadow"><div class="card-body p-4">
          <form method="post">
            <?= csrf_field() ?><input type="hidden" name="accion" value="login">
            <label class="form-label">Clave</label>
            <input type="password" name="clave" class="form-control mb-3" autocomplete="off" autofocus required>
            <button class="btn btn-dark w-100">Entrar</button>
          </form>
        </div></div>
      <?php else: ?>
        <div class="card shadow">
          <div class="card-header d-flex justify-content-between align-items-center">
            <span class="fw-semibold">Licencia — Uniforme</span>
            <form method="post" class="mb-0"><?= csrf_field() ?><input type="hidden" name="accion" value="salir">
              <button class="btn btn-sm btn-outline-secondary">Salir</button></form>
          </div>
          <div class="card-body p-4">
            <?php $venc = $lic['FechaVencimiento'] ?? null; $vencida = $venc && $venc < date('Y-m-d'); ?>
            <p class="mb-1">Vencimiento actual: <strong class="<?= $vencida ? 'text-danger' : '' ?>"><?= $venc ? fecha_ar($venc) : '—' ?></strong>
              <?= $vencida ? '<span class="badge text-bg-danger">Vencida</span>' : '' ?></p>
            <p class="small text-muted mb-3">Último cambio: <?= $lic && $lic['FechaUltimoCambio'] ? fechahora_ar($lic['FechaUltimoCambio']) : '—' ?></p>
            <form method="post" class="row g-2">
              <?= csrf_field() ?><input type="hidden" name="accion" value="actualizar">
              <div class="col-12">
                <label class="form-label small">Nueva fecha de vencimiento</label>
                <input type="date" name="FechaVencimiento" class="form-control" value="<?= e(date('Y-m-d', strtotime('+3 months'))) ?>" required>
              </div>
              <div class="col-12 mt-2"><button class="btn btn-dark w-100">Guardar</button></div>
            </form>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
</body>
</html>

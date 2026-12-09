<?php
// inc/licencia.php
// Control de vigencia del sistema (tabla licencia_sistema, fila única Id=1), igual que en RRHH y Muestras.
// La fecha solo se cambia desde el panel oculto panel_a46bd3.php (no está linkeado en la app).

// Clave maestra del panel: solo sal + hash, nunca la clave en texto plano.
define('LICENCIA_MASTER_SALT', '239acd6f495dfe9bd4d047df152db8a6');
define('LICENCIA_MASTER_HASH', 'd12690ac5fe09f0d6fe4660a5ea09811a358897c8a8f0b96e2d5d523d5146690');
define('LICENCIA_AVISO_DIAS', 15); // a los admins se les avisa estos días antes de vencer

function licencia_verificar_clave($clave) {
  if ((string)$clave === '') return false;
  return hash_equals(LICENCIA_MASTER_HASH, hash('sha256', LICENCIA_MASTER_SALT . $clave));
}

// Fecha de vencimiento, o null si la tabla todavía no existe (antes de correr sql/licencia_schema.sql)
function licencia_vencimiento() {
  static $fv = false;
  if ($fv === false) {
    try { $fv = db()->query("SELECT FechaVencimiento FROM licencia_sistema WHERE Id = 1")->fetchColumn() ?: null; }
    catch (Throwable $e) { $fv = null; }
  }
  return $fv;
}

// Se corre en cada require_login(). Sin tabla no bloquea nada (falla en silencio, como RRHH).
function licencia_verificar() {
  $fv = licencia_vencimiento();
  if ($fv && $fv < date('Y-m-d')) licencia_mostrar_bloqueo();
}

// Días que faltan para vencer si está dentro del período de aviso; si no, null
function licencia_dias_aviso() {
  $fv = licencia_vencimiento();
  if (!$fv) return null;
  $dias = (int)(new DateTime(date('Y-m-d')))->diff(new DateTime($fv))->format('%r%a');
  return ($dias >= 0 && $dias <= LICENCIA_AVISO_DIAS) ? $dias : null;
}

function licencia_mostrar_bloqueo() {
  while (ob_get_level()) ob_end_clean();
  http_response_code(402);
  ?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Licencia vencida</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center" style="min-height:100vh">
  <div class="container">
    <div class="row justify-content-center">
      <div class="col-md-6">
        <div class="card shadow-sm border-danger">
          <div class="card-body text-center p-4">
            <div class="fs-1 text-danger mb-2">&#9888;</div>
            <h4 class="mb-2">Licencia vencida</h4>
            <p class="text-muted mb-3">El uso de este sistema requiere renovar la licencia. Para continuar, contactate con:</p>
            <p class="mb-0 fw-semibold">Leandro Jorgensen</p>
            <p class="mb-0"><a href="mailto:lean.jorgensen@gmail.com">lean.jorgensen@gmail.com</a></p>
          </div>
        </div>
      </div>
    </div>
  </div>
</body>
</html>
  <?php
  exit;
}

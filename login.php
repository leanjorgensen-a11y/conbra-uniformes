<?php
require __DIR__ . '/inc/bootstrap.php';

if (!empty($_SESSION['IdUsuario'])) redirect('canjes.php');

define('LOGIN_MAX_INTENTOS', 5);
define('LOGIN_VENTANA_MINUTOS', 10);

$err = '';
foreach (flash() as $f) $err = $f[1]; // ej.: aviso de la entrada desde RRHH
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $user = trim($_POST['user'] ?? '');
  $pass = (string)($_POST['pass'] ?? '');
  $ip   = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
  $pdo  = db();

  try {
    if ($user === '' || $pass === '') throw new Exception('Ingresá usuario y contraseña.');

    $st = $pdo->prepare("SELECT COUNT(*) FROM login_intentos
                         WHERE IP = ? AND Exitoso = 0 AND Fecha >= NOW() - INTERVAL " . LOGIN_VENTANA_MINUTOS . " MINUTE");
    $st->execute([$ip]);
    if ((int)$st->fetchColumn() >= LOGIN_MAX_INTENTOS) {
      throw new Exception('Demasiados intentos fallidos. Probá de nuevo en unos minutos.');
    }

    $st = $pdo->prepare("SELECT * FROM usuarios WHERE User = ? LIMIT 1");
    $st->execute([$user]);
    $u = $st->fetch();

    // Bcrypt, o texto plano solo para el usuario inicial del schema (se rehashea abajo)
    $ok = false;
    if ($u) {
      $ok = preg_match('/^\$2[ayb]\$/', $u['Pass'])
          ? password_verify($pass, $u['Pass'])
          : hash_equals($u['Pass'], $pass);
    }
    $pdo->prepare("INSERT INTO login_intentos (User, IP, Exitoso) VALUES (?, ?, ?)")->execute([$user, $ip, $ok ? 1 : 0]);
    $pdo->exec("DELETE FROM login_intentos WHERE Fecha < NOW() - INTERVAL 1 DAY");

    if ($ok && strpos($u['User'], RRHH_PREFIJO_USER) === 0) $ok = false; // los de RRHH entran solo desde la tarjeta de RRHH
    if (!$ok) throw new Exception('Usuario o contraseña incorrectos.');
    if (!(int)$u['Activo']) throw new Exception('Usuario inactivo. Contactá al administrador.');

    if (!preg_match('/^\$2[ayb]\$/', $u['Pass'])) {
      $pdo->prepare("UPDATE usuarios SET Pass = ?, DebeCambiarPass = 1 WHERE IdUsuario = ?")
          ->execute([password_hash($pass, PASSWORD_DEFAULT), $u['IdUsuario']]);
      $u['DebeCambiarPass'] = 1;
    }

    session_regenerate_id(true);
    $_SESSION['IdUsuario']       = (int)$u['IdUsuario'];
    $_SESSION['User']            = $u['User'];
    $_SESSION['Nombre']          = $u['Nombre'];
    $_SESSION['Apellido']        = $u['Apellido'];
    $_SESSION['TipoUser']        = $u['TipoUser'];
    $_SESSION['DebeCambiarPass'] = (int)$u['DebeCambiarPass'];
    redirect($_SESSION['DebeCambiarPass'] ? 'cambiar_password.php' : 'canjes.php');
  } catch (Exception $ex) {
    if ($ex instanceof PDOException) throw $ex; // errores de base: los explica inc/bootstrap.php
    $err = $ex->getMessage();
  }
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Ingresar | Vales de uniforme Bragatex</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="assets/app.css?v=1" rel="stylesheet">
<style>
  body { min-height: 100vh; display: flex; align-items: center; justify-content: center; }
  .login-wrap { width: 100%; max-width: 400px; padding: 1rem; }
  .login-card { border: 0; border-radius: 1rem; overflow: hidden; box-shadow: 0 8px 32px rgba(0,0,0,.12); }
  .login-header { background: linear-gradient(135deg, #3b2314, #7a4a26); padding: 2rem; text-align: center; color: #fff; }
  .login-header i { font-size: 2.5rem; color: #f2c79b; }
</style>
</head>
<body>
<div class="login-wrap">
  <div class="card login-card">
    <div class="login-header">
      <i class="bi bi-person-badge-fill"></i>
      <h4 class="fw-bold mt-2 mb-0">Vales de uniforme</h4>
      <small class="opacity-75">Registro de canjes</small>
    </div>
    <div class="card-body p-4">
      <?php if ($err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endif; ?>
      <form method="post" autocomplete="off">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label fw-semibold">Usuario</label>
          <input class="form-control" name="user" required autofocus value="<?= e($_POST['user'] ?? '') ?>">
        </div>
        <div class="mb-4">
          <label class="form-label fw-semibold">Contraseña</label>
          <input class="form-control" type="password" name="pass" required>
        </div>
        <button class="btn btn-brand btn-lg w-100 fw-semibold"><i class="bi bi-box-arrow-in-right me-2"></i>Ingresar</button>
      </form>
      <?php $eq = equipo_actual(); ?>
      <div class="small text-muted mt-3 text-center">
        <?php if ($eq['wu']): ?>
          <i class="bi bi-pc-display me-1"></i>Equipo: <b><?= e($eq['pc']) ?></b> · Windows: <b><?= e($eq['wu']) ?></b>
        <?php else: ?>
          <i class="bi bi-exclamation-triangle-fill text-warning me-1"></i>Equipo sin identificar: abrí el sitio desde el acceso directo <b>Uniforme</b> del escritorio.
        <?php endif; ?>
      </div>
    </div>
  </div>
  <p class="text-center text-muted small mt-3 mb-0">© <?= date('Y') ?> <?= e(EMPRESA) ?></p>
</div>
</body>
</html>

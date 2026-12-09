<?php
// Entrada directa desde RRHH: un Admin de RRHH entra a Uniforme como Admin, sin otra contraseña.
require __DIR__ . '/inc/bootstrap.php';
$pdo = db();

function sso_error($msg) {
  flash('danger', $msg);
  redirect('login.php');
}

$d = rrhh_pase_verificar($_GET['t'] ?? '', 'entrar');
if (!$d || empty($d['u']) || !preg_match('/^[0-9a-f]{32}$/', $d['nonce'] ?? '')) sso_error('El acceso desde RRHH venció o no es válido. Volvé a entrar desde la tarjeta de RRHH.');

// Cada pase sirve una sola vez
$pdo->exec("DELETE FROM rrhh_pases WHERE Fecha < NOW() - INTERVAL 1 DAY");
try {
  $pdo->prepare("INSERT INTO rrhh_pases (Nonce) VALUES (?)")->execute([$d['nonce']]);
} catch (PDOException $ex) {
  if ($ex->getCode() === '23000') sso_error('Ese acceso desde RRHH ya se usó. Volvé a entrar desde la tarjeta de RRHH.');
  throw $ex;
}

// Usuario de Uniforme que corresponde al de RRHH (se crea la primera vez)
$user = mb_substr(RRHH_PREFIJO_USER . $d['u'], 0, 60);
$nombre = mb_substr((string)($d['n'] ?? ''), 0, 80);
$apellido = mb_substr((string)($d['a'] ?? ''), 0, 80);
$st = $pdo->prepare("SELECT * FROM usuarios WHERE User = ?");
$st->execute([$user]);
$u = $st->fetch();
if ($u) {
  if (!(int)$u['Activo']) sso_error('Tu usuario está desactivado en Uniforme. Pedile a un administrador que lo active en Usuarios.');
  $pdo->prepare("UPDATE usuarios SET Nombre = ?, Apellido = ?, TipoUser = 'Admin', DebeCambiarPass = 0 WHERE IdUsuario = ?")
      ->execute([$nombre, $apellido, $u['IdUsuario']]);
  $id = (int)$u['IdUsuario'];
} else {
  // Clave al azar que nadie conoce: este usuario solo entra desde RRHH
  $pdo->prepare("INSERT INTO usuarios (User, Pass, Nombre, Apellido, TipoUser, Activo, DebeCambiarPass) VALUES (?, ?, ?, ?, 'Admin', 1, 0)")
      ->execute([$user, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), $nombre, $apellido]);
  $id = (int)$pdo->lastInsertId();
}

session_regenerate_id(true);
$_SESSION['IdUsuario']       = $id;
$_SESSION['User']            = $user;
$_SESSION['Nombre']          = $nombre;
$_SESSION['Apellido']        = $apellido;
$_SESSION['TipoUser']        = 'Admin';
$_SESSION['DebeCambiarPass'] = 0;
$_SESSION['ViaRRHH']         = 1;
redirect('canjes.php');

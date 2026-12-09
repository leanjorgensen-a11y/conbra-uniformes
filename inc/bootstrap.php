<?php
// inc/bootstrap.php
// Se incluye al principio de cada página: config, sesión, base y helpers.
ob_start();

// Errores de instalación: se explican en pantalla (sin datos sensibles) en vez del "Ocurrió un error" genérico
function error_instalacion($msg) {
  while (ob_get_level()) ob_end_clean();
  if (!headers_sent()) http_response_code(500);
  echo '<!doctype html><meta charset="utf-8"><div style="font-family:sans-serif;max-width:700px;margin:3rem auto;padding:1rem 1.25rem;border:1px solid #e0a800;border-radius:8px">'
     . '<h3 style="color:#7a4a26;margin-top:0">Falta completar la instalación</h3><p>' . $msg . '</p></div>';
  exit;
}
if (!is_file(__DIR__ . '/config.php')) {
  error_instalacion('No existe <b>inc/config.php</b>. Copiá <b>inc/config.example.php</b> como <b>inc/config.php</b> y completá los datos de la base.');
}
try {
  require_once __DIR__ . '/config.php';
} catch (ParseError $ex) {
  error_instalacion('<b>inc/config.php</b> tiene un error de escritura en la línea ' . $ex->getLine() . ' (fijate que cada valor esté entre comillas simples y que cada línea termine en <b>);</b>).');
}
foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS', 'BASE_URL', 'EMPRESA'] as $_c) {
  if (!defined($_c)) error_instalacion('Falta definir <b>' . $_c . '</b> en inc/config.php (copialo de inc/config.example.php).');
}

// Tablas faltantes: el schema no se importó en esta base
set_exception_handler(function ($ex) {
  if ($ex instanceof PDOException && $ex->getCode() === '42S02') {
    error_log('Uniforme: ' . $ex->getMessage());
    error_instalacion('La base <b>' . htmlspecialchars(DB_NAME) . '</b> no tiene las tablas del sistema. En phpMyAdmin elegí esa base → Importar → <b>sql/schema.sql</b>.');
  }
  throw $ex;
});
require_once __DIR__ . '/licencia.php';
require_once __DIR__ . '/rrhh.php';

// Sesión propia (nombre y path distintos a RRHH y Muestras, que viven en el mismo dominio)
$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
       || (($_SERVER['SERVER_PORT'] ?? '') == 443);
session_name('UNIFORMESID');
session_start([
  'cookie_httponly' => true,
  'cookie_secure'   => $secure,
  'cookie_samesite' => 'Lax',
  'cookie_path'     => BASE_URL . '/',
]);

// Si una página revienta con un error fatal, en vez del 500 en blanco se muestra el mensaje
// (completo solo a admins) y queda en el error_log del hosting.
register_shutdown_function(function () {
  $err = error_get_last();
  if (!$err || !in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) return;
  while (ob_get_level()) ob_end_clean();
  if (!headers_sent()) http_response_code(500);
  $detalle = (($_SESSION['TipoUser'] ?? '') === 'Admin')
    ? htmlspecialchars($err['message'] . ' (' . basename($err['file']) . ':' . $err['line'] . ')', ENT_QUOTES, 'UTF-8')
    : 'Avisale al administrador.';
  echo '<!doctype html><meta charset="utf-8"><div style="font-family:sans-serif;max-width:700px;margin:3rem auto;padding:1rem 1.25rem;border:1px solid #dc3545;border-radius:8px">'
     . '<h3 style="color:#dc3545;margin-top:0">Ocurrió un error</h3><p>' . $detalle . '</p><a href="javascript:history.back()">Volver</a></div>';
});

// Reemplazos mínimos por si el hosting no tiene la extensión mbstring activada
if (!function_exists('mb_strlen')) {
  function mb_strlen($s, $enc = null) { return (int)preg_match_all('/./us', (string)$s); }
}
if (!function_exists('mb_substr')) {
  function mb_substr($s, $start, $len = null, $enc = null) {
    preg_match_all('/./us', (string)$s, $m);
    return implode('', array_slice($m[0], $start, $len));
  }
}
if (!function_exists('mb_strtolower')) {
  function mb_strtolower($s, $enc = null) {
    return strtr(strtolower((string)$s), ['Á' => 'á', 'É' => 'é', 'Í' => 'í', 'Ó' => 'ó', 'Ú' => 'ú', 'Ü' => 'ü', 'Ñ' => 'ñ']);
  }
}
if (!function_exists('mb_check_encoding')) {
  function mb_check_encoding($s, $enc = null) { return preg_match('//u', (string)$s) === 1; }
}
if (!function_exists('mb_convert_encoding')) {
  // Solo se usa para pasar de Windows-1252 a UTF-8
  function mb_convert_encoding($s, $to, $from = null) {
    if (function_exists('iconv')) return (string)iconv('WINDOWS-1252', 'UTF-8//IGNORE', (string)$s);
    return utf8_encode((string)$s);
  }
}

function db(): PDO {
  static $pdo;
  if (!$pdo) {
    try {
      $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      ]);
    } catch (PDOException $ex) {
      error_log('Uniforme: ' . $ex->getMessage());
      $cod = (int)($ex->errorInfo[1] ?? 0) ?: (int)$ex->getCode();
      if ($cod === 1045) error_instalacion('MySQL rechazó el usuario o la clave. Revisá <b>DB_USER</b> y <b>DB_PASS</b> en inc/config.php (en towebs el usuario lleva el prefijo, ej. <b>leandr12_uUniforme</b>).');
      if ($cod === 1044 || $cod === 1049) error_instalacion('No existe la base <b>' . htmlspecialchars(DB_NAME) . '</b> o el usuario no tiene permiso sobre ella. En cPanel → Bases de datos MySQL, agregá el usuario a la base con <b>todos los privilegios</b>.');
      error_instalacion('No se pudo conectar a la base de datos (código ' . $cod . '). Revisá DB_HOST en inc/config.php (en towebs es <b>localhost</b>).');
    }
    $pdo->exec("SET time_zone = '" . date('P') . "'");
  }
  return $pdo;
}

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function csrf_token() {
  if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
  return $_SESSION['csrf'];
}
function csrf_field() { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check() {
  $t = (string)($_POST['csrf'] ?? '');
  if (!isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $t)) {
    http_response_code(400);
    exit('Sesión vencida o formulario inválido. Volvé atrás y actualizá la página.');
  }
}

function redirect($url) { header('Location: ' . $url); exit; }

function flash($tipo = null, $msg = null) {
  if ($tipo !== null) { $_SESSION['flash'][] = [$tipo, $msg]; return; }
  $f = $_SESSION['flash'] ?? [];
  unset($_SESSION['flash']);
  return $f;
}

function is_admin() { return ($_SESSION['TipoUser'] ?? '') === 'Admin'; }

function require_login() {
  if (empty($_SESSION['IdUsuario'])) redirect('login.php');
  // Si un admin lo desactivó, se corta la sesión en el próximo request
  $st = db()->prepare("SELECT Activo FROM usuarios WHERE IdUsuario = ?");
  $st->execute([$_SESSION['IdUsuario']]);
  if (!(int)$st->fetchColumn()) { $_SESSION = []; session_destroy(); redirect('login.php'); }
  licencia_verificar();
  // Usuario recién creado o con clave reseteada: no puede hacer nada hasta cambiarla
  if (!empty($_SESSION['DebeCambiarPass']) && basename($_SERVER['PHP_SELF']) !== 'cambiar_password.php') {
    redirect('cambiar_password.php');
  }
}
function require_admin() {
  require_login();
  if (!is_admin()) { http_response_code(403); exit('Acceso solo para administradores.'); }
}

function usuario_nombre() {
  $n = trim(($_SESSION['Nombre'] ?? '') . ' ' . ($_SESSION['Apellido'] ?? ''));
  return $n !== '' ? $n : ($_SESSION['User'] ?? '');
}

function fecha_ar($f)    { return $f ? date('d/m/Y', strtotime($f)) : ''; }
function fechahora_ar($f){ return $f ? date('d/m/Y H:i', strtotime($f)) : ''; }
function pesos($n)       { return '$ ' . number_format((float)$n, 2, ',', '.'); }

// Convierte "12.500,50" / "12.500" / "12500.50" / "12500" a float
function parse_importe($s) {
  $s = trim(str_replace(['$', ' '], '', (string)$s));
  if ($s === '') return 0.0;
  if (strpos($s, ',') !== false || preg_match('/^\d{1,3}(\.\d{3})+$/', $s)) $s = str_replace(['.', ','], ['', '.'], $s);
  return is_numeric($s) ? (float)$s : null;
}


// ¿Se pueden marcar o anular canjes en el período hoy? La única regla es que hoy esté dentro de la vigencia
// (desde / hasta, inclusive). Devuelve null si se puede, o el motivo si no.
// CUIL: se guarda con 11 dígitos y se muestra 20-12345678-9
function cuil_limpio($s) { return preg_replace('/\D/', '', (string)$s); }
function cuil_valido($c) {
  if (!preg_match('/^(20|23|24|27|30|33|34)\d{9}$/', $c)) return false;
  $pesos = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];
  $suma = 0;
  for ($i = 0; $i < 10; $i++) $suma += $c[$i] * $pesos[$i];
  $dv = 11 - $suma % 11;
  if ($dv === 11) $dv = 0;
  return $dv !== 10 && (int)$c[10] === $dv;
}
function cuil_fmt($c) { return strlen((string)$c) === 11 ? substr($c, 0, 2) . '-' . substr($c, 2, 8) . '-' . substr($c, 10) : (string)$c; }

function periodo_bloqueo(array $p) {
  $hoy = date('Y-m-d');
  if (empty($p['FechaDesde']) || empty($p['FechaHasta'])) return 'El período ' . $p['Nombre'] . ' no tiene la vigencia cargada (Períodos → Modificar): mientras tanto no se pueden registrar canjes.';
  if ($hoy < $p['FechaDesde']) return 'El período ' . $p['Nombre'] . ' todavía no está vigente: los canjes se pueden registrar desde el ' . fecha_ar($p['FechaDesde']) . '.';
  if ($hoy > $p['FechaHasta']) return 'La vigencia del período ' . $p['Nombre'] . ' terminó el ' . fecha_ar($p['FechaHasta']) . ': ya no se pueden registrar canjes.';
  return null;
}

function vigencia_txt(array $p) {
  if (empty($p['FechaDesde']) && empty($p['FechaHasta'])) return 'Sin vigencia cargada';
  return (empty($p['FechaDesde']) ? '…' : fecha_ar($p['FechaDesde'])) . ' al ' . (empty($p['FechaHasta']) ? '…' : fecha_ar($p['FechaHasta']));
}

// Código del vale: 8 caracteres sin 0/O ni 1/I para que no se confundan al dictarlo
function generar_codigo() {
  $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
  $c = '';
  for ($i = 0; $i < 8; $i++) $c .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
  return $c;
}

// PIN de 4 dígitos (1000-9999, así Excel no le come un 0 adelante).
// Se descartan los fáciles de adivinar: todos iguales (1111) y escaleras (1234, 4321).
function pin_facil($pin) {
  if (count(array_unique(str_split($pin))) === 1) return true;
  $d = array_map('intval', str_split($pin));
  $sube = $baja = true;
  for ($i = 1; $i < 4; $i++) {
    if ($d[$i] !== $d[$i - 1] + 1) $sube = false;
    if ($d[$i] !== $d[$i - 1] - 1) $baja = false;
  }
  return $sube || $baja;
}

function generar_pin(array $usados) {
  do { $pin = (string)random_int(1000, 9999); } while (isset($usados[$pin]) || pin_facil($pin));
  return $pin;
}

// Asigna PIN a los beneficiarios del período que todavía no tienen (ej. importados antes de existir el PIN)
function asegurar_pines(PDO $pdo, $idPeriodo) {
  $st = $pdo->prepare("SELECT IdBeneficiario, Pin FROM beneficiarios WHERE IdPeriodo = ?");
  $st->execute([$idPeriodo]);
  $usados = [];
  $faltan = [];
  foreach ($st as $b) {
    if ($b['Pin'] === null || $b['Pin'] === '') $faltan[] = (int)$b['IdBeneficiario'];
    else $usados[$b['Pin']] = true;
  }
  if (!$faltan) return;
  $upd = $pdo->prepare("UPDATE beneficiarios SET Pin = ? WHERE IdBeneficiario = ? AND Pin IS NULL");
  foreach ($faltan as $id) {
    $pin = generar_pin($usados);
    $usados[$pin] = true;
    $upd->execute([$pin, $id]);
  }
}

// ---------- Equipo / usuario de Windows ----------
// Un sitio web no puede leer el usuario de Windows. El acceso directo lanzador/Uniforme.bat abre el
// sitio con ?wu=DOMINIO\usuario&pc=EQUIPO; se guarda en una cookie y se graba con cada canje.
// Es un dato de apoyo: quien marca el canje queda identificado por su usuario del sistema.
function limpiar_id_windows($s) {
  return substr(preg_replace('/[^A-Za-z0-9._\-\\\\$ ]/', '', (string)$s), 0, 100);
}

function equipo_actual() {
  return [
    'wu' => limpiar_id_windows($_COOKIE['UNIFORME_WU'] ?? ''),
    'pc' => limpiar_id_windows($_COOKIE['UNIFORME_PC'] ?? ''),
  ];
}

if (isset($_GET['wu']) || isset($_GET['pc'])) {
  $opts = ['expires' => time() + 400 * 86400, 'path' => BASE_URL . '/', 'httponly' => true, 'secure' => $secure, 'samesite' => 'Lax'];
  setcookie('UNIFORME_WU', limpiar_id_windows($_GET['wu'] ?? ''), $opts);
  setcookie('UNIFORME_PC', limpiar_id_windows($_GET['pc'] ?? ''), $opts);
  redirect(strtok($_SERVER['REQUEST_URI'], '?')); // saca los parámetros de la URL
}

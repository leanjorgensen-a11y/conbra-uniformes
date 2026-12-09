<?php
// Enlace con RRHH (bragatex.com.ar/RRHH): los Admin de RRHH entran a Uniforme sin otra contraseña y ven el resumen en su panel.
// RRHH firma un pase con esta clave y Uniforme lo valida. Tiene que ser IGUAL a la de RRHH/uniforme_enlace.php.
define('RRHH_CLAVE_ENLACE', '7379727dbe60a084baa6bb4bef6ed2553346c3b68c2fa2321e89911026ffa08e');
define('RRHH_URL', '/RRHH/dashboard.php');
define('RRHH_PREFIJO_USER', 'rrhh.'); // los usuarios de Uniforme creados desde RRHH se llaman rrhh.<usuario de RRHH>

function b64url_dec($s) { return base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4)); }

// Devuelve los datos del pase si la firma es buena, es del tipo pedido y no venció; si no, null
function rrhh_pase_verificar($token, $tipo) {
  $partes = explode('.', (string)$token);
  if (count($partes) !== 2) return null;
  $firma = rtrim(strtr(base64_encode(hash_hmac('sha256', $partes[0], RRHH_CLAVE_ENLACE, true)), '+/', '-_'), '=');
  if (!hash_equals($firma, $partes[1])) return null;
  $d = json_decode(b64url_dec($partes[0]), true);
  if (!is_array($d) || ($d['tipo'] ?? '') !== $tipo || (int)($d['exp'] ?? 0) < time()) return null;
  return $d;
}

function via_rrhh() { return !empty($_SESSION['ViaRRHH']); }

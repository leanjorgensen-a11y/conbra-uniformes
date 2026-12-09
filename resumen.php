<?php
// Resumen del período para la tarjeta de Uniforme en el panel de RRHH (JSON). Se pide con un pase firmado por RRHH.
require __DIR__ . '/inc/bootstrap.php';
ob_end_clean();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!rrhh_pase_verificar($_GET['t'] ?? '', 'resumen')) {
  http_response_code(403);
  echo json_encode(['ok' => false]);
  exit;
}
$pdo = db();
// Mismo período que muestra Canjes al entrar: el último vigente hoy, o si no hay, el último creado
$periodo = null;
$periodos = $pdo->query("SELECT IdPeriodo, Nombre, Monto, FechaDesde, FechaHasta FROM periodos ORDER BY IdPeriodo DESC")->fetchAll();
foreach ($periodos as $p) if (!$periodo && periodo_bloqueo($p) === null) $periodo = $p;
if (!$periodo && $periodos) $periodo = $periodos[0];
if (!$periodo) { echo json_encode(['ok' => true, 'periodo' => null]); exit; }

$st = $pdo->prepare("
  SELECT COUNT(*) AS total, COUNT(c.IdCanje) AS canjeados,
         COALESCE(SUM(CASE WHEN c.IdCanje IS NOT NULL THEN b.Monto END), 0) AS monto,
         COALESCE(SUM(DATE(c.FechaHora) = CURDATE()), 0) AS hoy
  FROM beneficiarios b
  LEFT JOIN canjes c ON c.IdBeneficiario = b.IdBeneficiario AND c.Vigente = 1
  WHERE b.IdPeriodo = ?");
$st->execute([$periodo['IdPeriodo']]);
$s = $st->fetch();
echo json_encode([
  'ok' => true,
  'periodo' => $periodo['Nombre'],
  'vigente' => periodo_bloqueo($periodo) === null,
  'vigencia' => vigencia_txt($periodo),
  'total' => (int)$s['total'],
  'canjeados' => (int)$s['canjeados'],
  'hoy' => (int)$s['hoy'],
  'monto' => pesos($s['monto']),
], JSON_UNESCAPED_UNICODE);

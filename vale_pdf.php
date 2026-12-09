<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/vale.php';
require_admin();
$pdo = db();

// ?id=IdBeneficiario → un vale · ?periodo=ID&tipo=muestra|todos → ZIP con un PDF por CUIL
$id = (int)($_GET['id'] ?? 0);
if ($id) {
  $st = $pdo->prepare("SELECT * FROM beneficiarios WHERE IdBeneficiario = ?");
  $st->execute([$id]);
  $b = $st->fetch();
  if (!$b) { flash('danger', 'El beneficiario no existe.'); redirect('canjes.php'); }
  $idPeriodo = (int)$b['IdPeriodo'];
} else {
  $idPeriodo = (int)($_GET['periodo'] ?? 0);
}
$st = $pdo->prepare("SELECT * FROM periodos WHERE IdPeriodo = ?");
$st->execute([$idPeriodo]);
$periodo = $st->fetch();
if (!$periodo) { flash('danger', 'Elegí un período.'); redirect('canjes.php'); }
$volver = 'canjes.php?periodo=' . $idPeriodo;
if (empty($periodo['FechaDesde']) || empty($periodo['FechaHasta'])) { flash('danger', 'Cargá la vigencia del período antes de generar los vales.'); redirect($volver); }

function nombre_pdf(array $b) {
  return $b['Cuil'] !== '' ? $b['Cuil'] . '.pdf' : 'sin_cuil/legajo_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $b['Legajo']) . '.pdf';
}

if ($id) {
  if (!$b['Pin']) asegurar_pines($pdo, $idPeriodo);
  $st = $pdo->prepare("SELECT * FROM beneficiarios WHERE IdBeneficiario = ?");
  $st->execute([$id]);
  $b = $st->fetch();
  $pdf = vale_pdf($b, $periodo);
  ob_end_clean();
  header('Content-Type: application/pdf');
  header('Content-Disposition: inline; filename="' . basename(nombre_pdf($b)) . '"');
  header('Content-Length: ' . strlen($pdf));
  echo $pdf;
  exit;
}

if (!class_exists('ZipArchive')) { flash('danger', 'El servidor no tiene habilitada la extensión zip de PHP: pedile a towebs que la active.'); redirect($volver); }
asegurar_pines($pdo, $idPeriodo);
$muestra = ($_GET['tipo'] ?? '') === 'muestra';
// La muestra puede ser de legajos elegidos (ej. 1288, 603, 1424); si no, los 4 primeros con CUIL
$legajos = array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', $_GET['legajos'] ?? ''))));
if ($muestra && $legajos) {
  $st = $pdo->prepare("SELECT * FROM beneficiarios WHERE IdPeriodo = ? AND Legajo IN (" . implode(',', array_fill(0, count($legajos), '?')) . ") ORDER BY ApellidoNombre");
  $st->execute(array_merge([$idPeriodo], $legajos));
  $rows = $st->fetchAll();
  $faltan = array_diff($legajos, array_column($rows, 'Legajo'));
  if ($faltan) { flash('danger', 'Estos legajos no están en el período: ' . implode(', ', $faltan) . '.'); redirect($volver); }
} else {
  $st = $pdo->prepare("SELECT * FROM beneficiarios WHERE IdPeriodo = ?" . ($muestra ? " AND Cuil <> '' ORDER BY ApellidoNombre LIMIT 4" : " ORDER BY ApellidoNombre"));
  $st->execute([$idPeriodo]);
  $rows = $st->fetchAll();
}
if (!$rows) { flash('danger', 'No hay beneficiarios' . ($muestra ? ' con CUIL' : '') . ' en el período.'); redirect($volver); }

@set_time_limit(600);
@ini_set('memory_limit', '512M');
$tmp = tempnam(sys_get_temp_dir(), 'vales');
$zip = new ZipArchive();
if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) { flash('danger', 'No se pudo armar el ZIP.'); redirect($volver); }
$sinCuil = [];
foreach ($rows as $b) {
  $zip->addFromString(nombre_pdf($b), vale_pdf($b, $periodo));
  if ($b['Cuil'] === '') $sinCuil[] = $b['Legajo'] . ' - ' . $b['ApellidoNombre'];
}
if ($sinCuil) {
  $zip->addFromString('sin_cuil/LEEME.txt', "Estas personas no tienen CUIL cargado: no se pueden subir a la plataforma de recibos.\r\n"
    . "Su vale está en esta carpeta con el legajo como nombre, para entregarlo por otro medio.\r\n\r\n" . implode("\r\n", $sinCuil) . "\r\n");
}
$zip->close();

$nombre = 'vales_uniforme_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $periodo['Nombre']) . ($muestra ? '_muestra' : '') . '.zip';
ob_end_clean();
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $nombre . '"');
header('Content-Length: ' . filesize($tmp));
readfile($tmp);
unlink($tmp);
exit;

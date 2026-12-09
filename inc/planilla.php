<?php
// inc/planilla.php
// Lectura de planillas simples sin librerías externas: TXT/CSV (coma, punto y coma o tab) y XLSX (primera hoja).
// Devuelve un array de filas, cada fila un array de strings.

function planilla_leer($path, $nombreOriginal) {
  $ext = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
  if ($ext === 'xlsx') return planilla_leer_xlsx($path);
  if (in_array($ext, ['txt', 'csv'], true)) return planilla_leer_texto($path);
  throw new Exception('Formato no soportado. Usá .txt, .csv o .xlsx (si es .xls viejo, guardalo como .xlsx).');
}

function planilla_leer_texto($path) {
  $txt = (string)file_get_contents($path);
  $txt = preg_replace('/^\xEF\xBB\xBF/', '', $txt);
  // Excel/Bloc de notas en Windows suelen guardar en ANSI (Windows-1252)
  if (!mb_check_encoding($txt, 'UTF-8')) $txt = mb_convert_encoding($txt, 'UTF-8', 'Windows-1252');
  $txt = str_replace(["\r\n", "\r"], "\n", $txt);

  // Separador: el que más aparece en la primera línea
  $primera = strtok($txt, "\n");
  $sep = ',';
  $max = 0;
  foreach ([',', ';', "\t"] as $c) {
    $n = substr_count((string)$primera, $c);
    if ($n > $max) { $max = $n; $sep = $c; }
  }

  $fh = fopen('php://temp', 'r+');
  fwrite($fh, $txt);
  rewind($fh);
  $filas = [];
  while (($row = fgetcsv($fh, 0, $sep, '"', '\\')) !== false) {
    if ($row === [null]) continue; // línea vacía
    $filas[] = array_map(function ($v) { return trim((string)$v); }, $row);
  }
  fclose($fh);
  return $filas;
}

function planilla_leer_xlsx($path) {
  if (!function_exists('simplexml_load_string')) throw new Exception('El servidor no tiene la extensión SimpleXML de PHP: guardá la planilla como .csv.');
  if (!class_exists('ZipArchive')) throw new Exception('El servidor no tiene la extensión zip de PHP: guardá la planilla como .csv.');
  $zip = new ZipArchive();
  if ($zip->open($path) !== true) throw new Exception('No se pudo abrir el archivo .xlsx (¿está dañado?).');

  // Textos compartidos
  $shared = [];
  $xml = $zip->getFromName('xl/sharedStrings.xml');
  if ($xml !== false) {
    $sx = simplexml_load_string($xml);
    foreach ($sx->si as $si) {
      if (isset($si->t)) { $shared[] = (string)$si->t; continue; }
      $s = '';
      foreach ($si->r as $r) $s .= (string)$r->t; // texto con formato mixto
      $shared[] = $s;
    }
  }

  // Primera hoja según workbook.xml + rels (no siempre es sheet1.xml)
  $hoja = 'xl/worksheets/sheet1.xml';
  $wb   = $zip->getFromName('xl/workbook.xml');
  $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
  if ($wb !== false && $rels !== false) {
    $wbx = simplexml_load_string($wb);
    $wbx->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $sheets = $wbx->xpath('//m:sheets/m:sheet');
    if ($sheets) {
      $rid = (string)$sheets[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
      foreach (simplexml_load_string($rels)->Relationship as $rel) {
        if ((string)$rel['Id'] === $rid) {
          $t = ltrim((string)$rel['Target'], '/');
          $hoja = strpos($t, 'xl/') === 0 ? $t : 'xl/' . $t;
        }
      }
    }
  }
  $xml = $zip->getFromName($hoja);
  $zip->close();
  if ($xml === false) throw new Exception('No se encontró la primera hoja dentro del .xlsx.');

  $filas = [];
  foreach (simplexml_load_string($xml)->sheetData->row as $row) {
    $fila = [];
    foreach ($row->c as $c) {
      // "C12" → índice de columna 2 (respeta celdas vacías salteadas)
      $col = 0;
      foreach (str_split(preg_replace('/\d+/', '', (string)$c['r'])) as $ch) $col = $col * 26 + (ord($ch) - 64);
      $tipo = (string)$c['t'];
      if ($tipo === 's')             $v = $shared[(int)$c->v] ?? '';
      elseif ($tipo === 'inlineStr') $v = (string)$c->is->t;
      else                           $v = (string)$c->v;
      // Números enteros largos (teléfonos) vienen como 1123456789 o 1.123456789E9
      if ($tipo === '' && is_numeric($v) && floor((float)$v) == (float)$v && abs((float)$v) < 1e15) $v = number_format((float)$v, 0, '', '');
      $fila[$col - 1] = trim($v);
    }
    if (!$fila) continue;
    $completa = array_fill(0, max(array_keys($fila)) + 1, '');
    foreach ($fila as $i => $v) $completa[$i] = $v;
    $filas[] = $completa;
  }
  return $filas;
}

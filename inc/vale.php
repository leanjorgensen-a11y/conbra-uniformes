<?php
// Vale de uniforme en PDF (uno por beneficiario). Se envía por la plataforma de recibos, con el CUIL como nombre de archivo.
require_once __DIR__ . '/fpdf/fpdf.php';

// Texto que se repite en el vale: dónde se canjea
if (!defined('VALE_LOCAL')) define('VALE_LOCAL', 'local de Bragado Primera');

function numero_letras($n) {
  $n = (int)$n;
  if ($n === 0) return 'cero';
  $u = ['', 'uno', 'dos', 'tres', 'cuatro', 'cinco', 'seis', 'siete', 'ocho', 'nueve', 'diez', 'once', 'doce', 'trece', 'catorce',
        'quince', 'dieciséis', 'diecisiete', 'dieciocho', 'diecinueve', 'veinte', 'veintiuno', 'veintidós', 'veintitrés',
        'veinticuatro', 'veinticinco', 'veintiséis', 'veintisiete', 'veintiocho', 'veintinueve'];
  $d = ['', '', '', 'treinta', 'cuarenta', 'cincuenta', 'sesenta', 'setenta', 'ochenta', 'noventa'];
  $c = ['', 'ciento', 'doscientos', 'trescientos', 'cuatrocientos', 'quinientos', 'seiscientos', 'setecientos', 'ochocientos', 'novecientos'];
  $menor1000 = function ($x) use ($u, $d, $c) {
    if ($x === 100) return 'cien';
    $t = $c[intdiv($x, 100)];
    $r = $x % 100;
    if ($r) $t .= ($t ? ' ' : '') . ($r < 30 ? $u[$r] : $d[intdiv($r, 10)] . ($r % 10 ? ' y ' . $u[$r % 10] : ''));
    return $t;
  };
  $partes = [];
  $mill = intdiv($n, 1000000);
  $miles = intdiv($n % 1000000, 1000);
  $resto = $n % 1000;
  if ($mill) $partes[] = $mill === 1 ? 'un millón' : str_replace(['veintiuno', 'uno'], ['veintiún', 'un'], $menor1000($mill)) . ' millones';
  if ($miles) $partes[] = $miles === 1 ? 'mil' : str_replace(['veintiuno', 'uno'], ['veintiún', 'un'], $menor1000($miles)) . ' mil';
  if ($resto) $partes[] = $menor1000($resto);
  return implode(' ', $partes);
}

function monto_letras($monto) {
  $entero = (int)floor($monto);
  $cent = (int)round(($monto - $entero) * 100);
  $t = numero_letras($entero);
  $t = preg_replace(['/veintiuno$/', '/uno$/', '/(millón|millones)$/'], ['veintiún', 'un', '$1 de'], $t);
  return $t . ($entero === 1 ? ' peso' : ' pesos') . ($cent ? ' con ' . sprintf('%02d', $cent) . '/100' : '');
}

function mes_anio($fecha) {
  $meses = ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
  $ts = strtotime($fecha ?: 'now');
  return $meses[(int)date('n', $ts)] . ' ' . date('Y', $ts);
}

class ValePdf extends FPDF {
  // FPDF trabaja en Windows-1252
  function t($s) { return iconv('UTF-8', 'windows-1252//TRANSLIT', (string)$s); }
}

// $b: fila de beneficiarios · $p: fila de periodos. Devuelve el PDF como texto.
function vale_pdf(array $b, array $p) {
  $monto = pesos($b['Monto']);
  $pin = (string)$b['Pin'];
  $hasta = fecha_ar($p['FechaHasta']);

  $pdf = new ValePdf('P', 'mm', 'A5'); // 148 x 210
  $pdf->SetTitle($pdf->t('Vale de uniforme - ' . $b['ApellidoNombre']));
  $pdf->SetAuthor($pdf->t('CONBRA S.A.'));
  $pdf->SetAutoPageBreak(false);
  $pdf->SetMargins(12, 12, 12);
  $pdf->AddPage();
  $W = 148; $x = 12; $w = $W - 24;

  // Encabezado negro con el logo
  $pdf->SetFillColor(0, 0, 0);
  $pdf->Rect(0, 0, $W, 30, 'F');
  $pdf->Image(__DIR__ . '/vale/logo.png', 10, 9, 52);
  $pdf->SetTextColor(255, 255, 255);
  $pdf->SetFont('Helvetica', 'B', 11);
  $pdf->SetXY($x, 9);   $pdf->Cell($w, 6, 'CONBRA S.A.', 0, 0, 'R');
  $pdf->SetFont('Helvetica', '', 10);
  $pdf->SetXY($x, 15);  $pdf->Cell($w, 6, $pdf->t(mes_anio($p['FechaDesde'])), 0, 0, 'R');

  // Título y monto
  $pdf->SetTextColor(0, 0, 0);
  $pdf->SetFont('Helvetica', 'B', 13);
  $pdf->SetXY($x, 37);  $pdf->Cell($w, 7, 'VALE DE UNIFORME', 0, 0, 'C');
  $pdf->SetFont('Helvetica', 'B', 26);
  $pdf->SetXY($x, 45);  $pdf->Cell($w, 12, $pdf->t($monto), 0, 0, 'C');
  $pdf->SetFont('Helvetica', '', 10);
  $pdf->SetXY($x, 57);  $pdf->Cell($w, 5, $pdf->t('(' . monto_letras($b['Monto']) . ')'), 0, 0, 'C');

  // Para quién
  $pdf->SetDrawColor(200, 200, 200);
  $pdf->Line($x, 66, $x + $w, 66);
  $pdf->SetFont('Helvetica', '', 9);
  $pdf->SetTextColor(90, 90, 90);
  $pdf->SetXY($x, 69);  $pdf->Cell(12, 6, 'Para:');
  $pdf->SetTextColor(0, 0, 0);
  $tam = 12; // los nombres muy largos se achican para que entren en una línea
  do { $pdf->SetFont('Helvetica', 'B', $tam); $tam -= 0.5; } while ($tam > 7 && $pdf->GetStringWidth($pdf->t($b['ApellidoNombre'])) > $w - 12);
  $pdf->SetXY($x + 12, 69); $pdf->Cell($w - 12, 6, $pdf->t($b['ApellidoNombre']));
  $pdf->SetFont('Helvetica', '', 10);
  $pdf->SetXY($x + 12, 75); $pdf->Cell($w - 12, 5, $pdf->t('Legajo ' . $b['Legajo'] . ($b['Cuil'] !== '' ? '  ·  CUIL ' . cuil_fmt($b['Cuil']) : '')));

  // Código destacado
  $pdf->SetFillColor(242, 242, 242);
  $pdf->SetDrawColor(0, 0, 0);
  $pdf->SetLineWidth(0.6);
  $pdf->Rect($x, 85, $w, 30, 'DF');
  $pdf->SetLineWidth(0.2);
  $pdf->SetFont('Helvetica', 'B', 10);
  $pdf->SetXY($x, 88);  $pdf->Cell($w, 5, $pdf->t('TU CÓDIGO PARA CANJEAR'), 0, 0, 'C');
  $pdf->SetFont('Courier', 'B', 40);
  $pdf->SetXY($x, 95);  $pdf->Cell($w, 16, implode(' ', str_split($pin)), 0, 0, 'C');

  // Cómo se usa
  $pdf->SetFont('Helvetica', 'B', 12);
  $pdf->SetXY($x, 122); $pdf->Cell($w, 6, $pdf->t('¿Cómo lo uso?'));
  $pasos = ['Acercate a la caja del ' . VALE_LOCAL . '.',
            'Decile a la cajera tu código: ' . $pin . '.',
            'Ella confirma que sos vos y listo.'];
  $y = 130;
  foreach ($pasos as $i => $paso) {
    $pdf->SetFont('Helvetica', 'B', 11);
    $pdf->SetXY($x, $y);      $pdf->Cell(7, 6, ($i + 1) . '.');
    $pdf->SetFont('Helvetica', '', 11);
    $pdf->SetXY($x + 7, $y);  $pdf->MultiCell($w - 7, 6, $pdf->t($paso));
    $y = $pdf->GetY() + 1;
  }

  // Condiciones
  $y += 3;
  $pdf->SetDrawColor(200, 200, 200);
  $pdf->Line($x, $y, $x + $w, $y);
  $y += 3;
  $cond = ['Se usa una sola vez y por el total (' . $monto . ') en una sola compra.',
           'Solo se canjea en el ' . VALE_LOCAL . '.',
           'Válido hasta el ' . $hasta . ' inclusive, sin excepción.',
           'El código es personal: no lo compartas.'];
  $pdf->SetFont('Helvetica', '', 9.5);
  foreach ($cond as $c) {
    $pdf->SetXY($x, $y);       $pdf->Cell(4, 5, chr(149));
    $pdf->SetXY($x + 4, $y);   $pdf->MultiCell($w - 4, 5, $pdf->t($c), 0, 'L');
    $y = $pdf->GetY() + 0.5;
  }

  // Firma
  $pdf->Image(__DIR__ . '/vale/firma.png', $W - 12 - 42, 178, 42);
  $pdf->SetFont('Helvetica', '', 8);
  $pdf->SetTextColor(90, 90, 90);
  $pdf->SetXY($x, 199); $pdf->Cell($w, 4, 'CONBRA S.A.', 0, 0, 'R');

  return $pdf->Output('S');
}

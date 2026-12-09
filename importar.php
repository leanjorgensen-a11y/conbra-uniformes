<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/planilla.php';
require_admin();
$pageTitle = 'Importar padrón';
$pdo = db();

$campos = ['Legajo', 'ApellidoNombre', 'Dni', 'Cuil', 'Sector', 'Monto', 'Codigo'];
$titulos = ['Legajo' => 'Legajo', 'ApellidoNombre' => 'Apellido y nombre', 'Dni' => 'DNI', 'Cuil' => 'CUIL', 'Sector' => 'Sector', 'Monto' => 'Monto', 'Codigo' => 'Código'];
$largos = ['Legajo' => 20, 'ApellidoNombre' => 150, 'Dni' => 20, 'Sector' => 100, 'Codigo' => 12];
// Nombres de columna aceptados en el encabezado (sin tildes, minúsculas)
$alias = [
  'Legajo'         => ['legajo', 'leg', 'nro legajo', 'n legajo', 'numero legajo', 'numero'],
  'ApellidoNombre' => ['apellido y nombre', 'apellido nombre', 'nombre y apellido', 'nombre', 'empleado', 'apellido'],
  'Dni'            => ['dni', 'documento', 'nro documento', 'nro de documento', 'numero de documento'],
  'Cuil'           => ['cuil', 'nro cuil', 'n cuil', 'cuil/cuit', 'cuit'],
  'Sector'         => ['sector', 'area', 'departamento', 'sucursal', 'local'],
  'Monto'          => ['monto', 'importe', 'valor', 'monto vale'],
  // Codigo no se lee del archivo: es interno y se genera solo, igual que el PIN
];

function normalizar($s) {
  $s = mb_strtolower(trim((string)$s), 'UTF-8');
  $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', '.' => '', '_' => ' ', '°' => '', 'º' => '']);
  return trim(preg_replace('/\s+/', ' ', $s));
}

// ---------- Plantilla de ejemplo ----------
if (isset($_GET['plantilla'])) {
  ob_end_clean();
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="plantilla_padron_uniforme.csv"');
  echo "\xEF\xBB\xBF" . implode(';', array_slice(array_values($titulos), 0, 6)) . "\n";
  echo "1234;PÉREZ, JUAN CARLOS;30123456;20-30123456-3;Depósito;\n";
  echo "1235;GÓMEZ, MARÍA;31987654;27-31987654-0;Local Avellaneda;45000\n";
  exit;
}

// Se puede importar en períodos vigentes o futuros (no en los vencidos)
$periodos = $pdo->query("SELECT IdPeriodo, Nombre, Monto FROM periodos WHERE FechaHasta IS NULL OR FechaHasta >= CURDATE() ORDER BY IdPeriodo DESC")->fetchAll();
$paso = 'subir';
$prev = $_SESSION['import_padron'] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $accion = $_POST['accion'] ?? '';

  // ---------- 1) Subir y analizar ----------
  if ($accion === 'analizar') {
    try {
      $periodo = null;
      foreach ($periodos as $p) if ((int)$p['IdPeriodo'] === (int)($_POST['IdPeriodo'] ?? 0)) $periodo = $p;
      if (!$periodo) throw new Exception('Elegí un período vigente o futuro.');
      $f = $_FILES['archivo'] ?? null;
      if (!$f || $f['error'] !== UPLOAD_ERR_OK) throw new Exception('Elegí un archivo para importar.');
      if ($f['size'] > 5 * 1024 * 1024) throw new Exception('El archivo supera los 5 MB.');
      $filas = planilla_leer($f['tmp_name'], $f['name']);
      $filas = array_values(array_filter($filas, function ($r) { return trim(implode('', $r)) !== ''; }));
      if (!$filas) throw new Exception('El archivo está vacío.');

      // La primera fila tiene que ser el encabezado: se mapea por nombre de columna
      $mapa = [];
      foreach ($filas[0] as $i => $h) {
        foreach ($alias as $campo => $nombres) {
          if (!isset($mapa[$campo]) && in_array(normalizar($h), $nombres, true)) { $mapa[$campo] = $i; break; }
        }
      }
      if (!isset($mapa['Legajo'], $mapa['ApellidoNombre'])) {
        throw new Exception('La primera fila tiene que tener los títulos de columna, al menos Legajo y Apellido y nombre. Descargá la plantilla de ejemplo.');
      }
      array_shift($filas);

      // Beneficiarios que ya están en el período, y si su vale ya se canjeó
      $existentes = [];
      $st = $pdo->prepare("SELECT b.IdBeneficiario, b.Legajo, b.Codigo, c.IdCanje FROM beneficiarios b
                           LEFT JOIN canjes c ON c.IdBeneficiario = b.IdBeneficiario AND c.Vigente = 1
                           WHERE b.IdPeriodo = ?");
      $st->execute([$periodo['IdPeriodo']]);
      foreach ($st as $b) $existentes[(string)$b['Legajo']] = $b;
      $codigosUsados = [];
      foreach ($existentes as $b) $codigosUsados[$b['Codigo']] = (string)$b['Legajo'];

      $items = [];
      $vistos = [];
      foreach ($filas as $n => $r) {
        $d = [];
        foreach ($campos as $c) $d[$c] = isset($mapa[$c]) ? trim((string)($r[$mapa[$c]] ?? '')) : '';
        $d['Legajo'] = preg_replace('/\.0+$/', '', $d['Legajo']); // Excel a veces guarda 1234 como 1234.0
        $d['Codigo'] = strtoupper($d['Codigo']);
        $d['Dni'] = preg_replace('/\.0+$/', '', $d['Dni']);
        $d['Cuil'] = cuil_limpio(preg_replace('/\.0+$/', '', $d['Cuil']));
        $fila = $n + 2;
        $estado = 'nuevo';
        $notas = [];

        if ($d['Legajo'] === '' || $d['ApellidoNombre'] === '') { $estado = 'error'; $notas[] = 'Falta legajo o nombre'; }
        elseif (isset($vistos[$d['Legajo']])) { $estado = 'error'; $notas[] = 'Legajo repetido en el archivo (fila ' . $vistos[$d['Legajo']] . ')'; }
        else {
          $vistos[$d['Legajo']] = $fila;
          $monto = $d['Monto'] === '' ? (float)$periodo['Monto'] : parse_importe($d['Monto']);
          if ($monto === null) { $estado = 'error'; $notas[] = 'Monto inválido'; }
          else $d['Monto'] = $monto;
          if ($d['Cuil'] !== '') {
            if (!cuil_valido($d['Cuil'])) { $notas[] = 'CUIL ' . $d['Cuil'] . ' inválido, no se carga'; $d['Cuil'] = ''; }
            elseif ($d['Dni'] === '') $d['Dni'] = ltrim(substr($d['Cuil'], 2, 8), '0');
            elseif (ltrim(substr($d['Cuil'], 2, 8), '0') !== ltrim(preg_replace('/\D/', '', $d['Dni']), '0')) $notas[] = 'El CUIL no coincide con el DNI';
          } elseif (isset($mapa['Cuil'])) $notas[] = 'Sin CUIL';
          foreach ($largos as $c => $l) {
            if (mb_strlen($d[$c]) > $l) { $d[$c] = mb_substr($d[$c], 0, $l); $notas[] = $titulos[$c] . ' recortado'; }
          }
          if ($estado !== 'error') {
            if (isset($existentes[$d['Legajo']])) {
              $ex = $existentes[$d['Legajo']];
              $estado = 'existe';
              $d['IdBeneficiario'] = (int)$ex['IdBeneficiario'];
              if ($d['Codigo'] !== '' && $d['Codigo'] !== $ex['Codigo']) $notas[] = 'Ya tiene el código ' . $ex['Codigo'] . ', no se cambia';
              $d['Codigo'] = $ex['Codigo'];
              if ($ex['IdCanje']) $notas[] = 'Ya canjeó';
            } else {
              if ($d['Codigo'] !== '' && isset($codigosUsados[$d['Codigo']])) { $notas[] = 'Código repetido, se genera otro'; $d['Codigo'] = ''; }
              if ($d['Codigo'] === '') {
                do { $d['Codigo'] = generar_codigo(); } while (isset($codigosUsados[$d['Codigo']]));
              }
              $codigosUsados[$d['Codigo']] = $d['Legajo'];
            }
          }
        }
        $items[] = ['fila' => $fila, 'estado' => $estado, 'nota' => implode('. ', $notas), 'd' => $d];
      }
      $_SESSION['import_padron'] = ['archivo' => $f['name'], 'IdPeriodo' => (int)$periodo['IdPeriodo'], 'periodo' => $periodo['Nombre'], 'campos' => array_keys($mapa),
                                    'columnas' => array_map(function ($c) use ($titulos) { return $titulos[$c]; }, array_keys($mapa)), 'items' => $items];
      redirect('importar.php?paso=revisar');
    } catch (Throwable $ex) {
      flash('danger', $ex->getMessage());
      redirect('importar.php');
    }
  }

  // ---------- 2) Confirmar ----------
  if ($accion === 'confirmar' && $prev) {
    $ins = $pdo->prepare("INSERT INTO beneficiarios (IdPeriodo, Legajo, ApellidoNombre, Dni, Cuil, Sector, Monto, Codigo) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    // Al actualizar solo se tocan las columnas que trae el archivo (ej.: un archivo con Legajo y CUIL completa el CUIL y nada más)
    $cols = array_values(array_intersect(['ApellidoNombre', 'Dni', 'Cuil', 'Sector', 'Monto'], $prev['campos']));
    $upd = $pdo->prepare("UPDATE beneficiarios SET " . implode(', ', array_map(function ($c) { return $c === 'Cuil' ? "Cuil = IF(? = '', Cuil, ?)" : "$c = ?"; }, $cols)) . " WHERE IdBeneficiario = ?");
    $nAlta = $nAct = $nOmit = 0;
    $pdo->beginTransaction();
    try {
      foreach ($prev['items'] as $it) {
        $d = $it['d'];
        if ($it['estado'] === 'nuevo') {
          $ins->execute([$prev['IdPeriodo'], $d['Legajo'], $d['ApellidoNombre'], $d['Dni'], $d['Cuil'], $d['Sector'], $d['Monto'], $d['Codigo']]);
          $nAlta++;
        } elseif ($it['estado'] === 'existe') {
          $vals = [];
          foreach ($cols as $c) { $vals[] = $d[$c]; if ($c === 'Cuil') $vals[] = $d[$c]; }
          $vals[] = $d['IdBeneficiario'];
          $upd->execute($vals);
          $nAct++;
        } else {
          $nOmit++;
        }
      }
      asegurar_pines($pdo, $prev['IdPeriodo']);
      $pdo->commit();
    } catch (Throwable $ex) {
      $pdo->rollBack();
      flash('danger', 'No se importó nada, hubo un error: ' . $ex->getMessage());
      redirect('importar.php?paso=revisar');
    }
    unset($_SESSION['import_padron']);
    flash('success', "Importación terminada: $nAlta beneficiarios nuevos, $nAct actualizados, $nOmit omitidos por error. Cada beneficiario nuevo ya tiene su PIN: exportá a Excel para tener el listado de PIN.");
    redirect('canjes.php?periodo=' . $prev['IdPeriodo']);
  }

  if ($accion === 'cancelar') unset($_SESSION['import_padron']);
  redirect('importar.php');
}

if (($_GET['paso'] ?? '') === 'revisar' && $prev) $paso = 'revisar';

require __DIR__ . '/inc/header.php';
?>
<div class="page-header">
  <h4><i class="bi bi-upload me-2"></i>Importar padrón de beneficiarios</h4>
  <a href="periodos.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Períodos</a>
</div>

<?php if ($paso === 'subir'): ?>
<div class="row g-4">
  <div class="col-lg-6">
    <?php if (!$periodos): ?>
      <div class="alert alert-light border">No hay períodos vigentes ni futuros. <a href="periodos.php?nuevo=1">Creá uno primero</a>.</div>
    <?php else: ?>
    <form method="post" enctype="multipart/form-data" class="card shadow-sm">
      <div class="card-body">
        <?= csrf_field() ?><input type="hidden" name="accion" value="analizar">
        <label class="form-label fw-semibold">Período</label>
        <select name="IdPeriodo" class="form-select mb-3" required>
          <?php foreach ($periodos as $p): ?>
            <option value="<?= (int)$p['IdPeriodo'] ?>" <?= (int)($_GET['periodo'] ?? 0) === (int)$p['IdPeriodo'] ? 'selected' : '' ?>><?= e($p['Nombre']) ?> — vale de <?= pesos($p['Monto']) ?></option>
          <?php endforeach; ?>
        </select>
        <label class="form-label fw-semibold">Archivo (.xlsx, .csv o .txt)</label>
        <input type="file" name="archivo" class="form-control mb-3" accept=".txt,.csv,.xlsx" required>
        <button class="btn btn-brand"><i class="bi bi-eye me-1"></i>Ver vista previa</button>
        <div class="form-text mt-2">Todavía no se graba nada: primero vas a ver qué se va a importar.</div>
      </div>
    </form>
    <?php endif; ?>
  </div>
  <div class="col-lg-6">
    <div class="card shadow-sm"><div class="card-body small">
      <h6 class="fw-bold">Formato</h6>
      <p class="mb-2">Una fila por empleado. La primera fila tiene que tener los títulos de columna:</p>
      <p><code><?= implode(', ', array_slice(array_values($titulos), 0, 6)) ?></code></p>
      <ul class="mb-2">
        <li><b>Legajo</b> y <b>Apellido y nombre</b> son obligatorias. El orden de las columnas no importa.</li>
        <li>Si falta el <b>monto</b>, se usa el del período.</li>
        <li>El <b>CUIL</b> puede ir con o sin guiones; se controla el dígito verificador. Es el dato que usa la plataforma de recibos.</li>
        <li>El <b>PIN</b> de 4 números se genera solo al importar, único para cada persona del período.</li>
        <li>En .xlsx se lee la primera hoja. En .txt/.csv el separador puede ser coma, punto y coma o tab.</li>
        <li>Volver a importar el mismo período actualiza los datos de cada legajo y agrega los nuevos.
          Solo se actualizan las columnas que trae el archivo: por ejemplo, con <b>Legajo, Apellido y nombre y CUIL</b> se completa el CUIL sin tocar el resto.
          No cambia los PIN ya emitidos ni toca los canjes ya registrados.</li>
      </ul>
      <a href="importar.php?plantilla=1"><i class="bi bi-download me-1"></i>Descargar plantilla de ejemplo</a>
    </div></div>
  </div>
</div>

<?php else:
  $cuenta = ['nuevo' => 0, 'existe' => 0, 'error' => 0];
  foreach ($prev['items'] as $it) $cuenta[$it['estado']]++;
?>
<div class="alert alert-light border">
  <b><?= e($prev['archivo']) ?></b> → período <b><?= e($prev['periodo']) ?></b> — <?= count($prev['items']) ?> filas
  (columnas: <?= e(implode(', ', $prev['columnas'])) ?>).<br>
  <span class="badge text-bg-success"><?= $cuenta['nuevo'] ?> nuevos</span>
  <span class="badge text-bg-info"><?= $cuenta['existe'] ?> ya cargados (se actualizan)</span>
  <span class="badge text-bg-danger"><?= $cuenta['error'] ?> con error (se omiten)</span>
</div>

<form method="post" class="card shadow-sm mb-3">
  <div class="card-body d-flex flex-wrap gap-3 align-items-center">
    <?= csrf_field() ?>
    <div class="ms-auto d-flex gap-2">
      <button name="accion" value="cancelar" class="btn btn-outline-secondary" formnovalidate>Cancelar</button>
      <button name="accion" value="confirmar" class="btn btn-brand" <?= $cuenta['nuevo'] + $cuenta['existe'] ? '' : 'disabled' ?>><i class="bi bi-check-lg me-1"></i>Importar</button>
    </div>
  </div>
</form>

<div class="card shadow-sm">
  <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
      <thead class="table-light"><tr><th>Fila</th><th>Estado</th><?php foreach (array_diff($campos, ['Codigo']) as $c): ?><th class="<?= $c === 'Monto' ? 'text-end' : '' ?>"><?= $titulos[$c] ?></th><?php endforeach; ?></tr></thead>
      <tbody>
      <?php foreach ($prev['items'] as $it): ?>
        <tr class="<?= $it['estado'] === 'error' ? 'table-danger' : '' ?>">
          <td class="text-muted"><?= (int)$it['fila'] ?></td>
          <td class="text-nowrap">
            <?= ['nuevo' => '<span class="badge text-bg-success">Nuevo</span>', 'existe' => '<span class="badge text-bg-info">Existe</span>', 'error' => '<span class="badge text-bg-danger">Error</span>'][$it['estado']] ?>
            <?php if ($it['nota']): ?><div class="small text-muted"><?= e($it['nota']) ?></div><?php endif; ?>
          </td>
          <?php foreach (array_diff($campos, ['Codigo']) as $c): ?>
            <td class="small <?= $c === 'Monto' ? 'text-end text-nowrap' : ($c === 'Codigo' ? 'codigo' : '') ?>"><?= $c === 'Monto' && is_float($it['d'][$c]) ? pesos($it['d'][$c]) : e($c === 'Cuil' ? cuil_fmt($it['d'][$c]) : $it['d'][$c]) ?></td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/inc/footer.php'; ?>

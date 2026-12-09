<?php
// inc/header.php — requiere $pageTitle definido (opcional) y sesión iniciada
$_page = basename($_SERVER['PHP_SELF'] ?? '');
$_eq = equipo_actual();
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($pageTitle ?? 'Uniforme') . ' | Vales de uniforme Bragatex') ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="assets/app.css?v=2" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark app-navbar d-print-none">
  <div class="container-fluid">
    <a class="navbar-brand fw-bold" href="canjes.php"><i class="bi bi-person-badge-fill me-1"></i>Uniforme</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="mainNav">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item"><a class="nav-link <?= $_page === 'canjes.php' ? 'active' : '' ?>" href="canjes.php"><i class="bi bi-ticket-perforated me-1"></i>Canjes</a></li>
        <?php if (is_admin()): ?>
        <li class="nav-item"><a class="nav-link <?= $_page === 'periodos.php' ? 'active' : '' ?>" href="periodos.php"><i class="bi bi-calendar3 me-1"></i>Períodos</a></li>
        <li class="nav-item"><a class="nav-link <?= $_page === 'importar.php' ? 'active' : '' ?>" href="importar.php"><i class="bi bi-upload me-1"></i>Importar padrón</a></li>
        <li class="nav-item"><a class="nav-link <?= $_page === 'usuarios.php' ? 'active' : '' ?>" href="usuarios.php"><i class="bi bi-people-fill me-1"></i>Usuarios</a></li>
        <?php endif; ?>
      </ul>
      <span class="navbar-text small me-3 equipo" title="Usuario de Windows y equipo con los que se graban los canjes">
        <?php if ($_eq['wu']): ?>
          <i class="bi bi-pc-display me-1"></i><?= e($_eq['wu']) ?><?= $_eq['pc'] ? ' · ' . e($_eq['pc']) : '' ?>
        <?php else: ?>
          <i class="bi bi-exclamation-triangle-fill me-1 text-warning"></i>Equipo sin identificar
        <?php endif; ?>
      </span>
      <div class="dropdown">
        <button class="btn btn-outline-light btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
          <i class="bi bi-person-circle me-1"></i><?= e(usuario_nombre()) ?>
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
          <?php if (via_rrhh()): ?>
            <li><a class="dropdown-item" href="<?= e(RRHH_URL) ?>"><i class="bi bi-arrow-left-circle me-2"></i>Volver a RRHH</a></li>
          <?php else: ?>
            <li><a class="dropdown-item" href="cambiar_password.php"><i class="bi bi-key-fill me-2"></i>Cambiar contraseña</a></li>
          <?php endif; ?>
          <li><hr class="dropdown-divider"></li>
          <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i>Salir</a></li>
        </ul>
      </div>
    </div>
  </div>
</nav>
<main class="container py-4">
<?php if (is_admin() && ($_licDias = licencia_dias_aviso()) !== null): ?>
  <div class="alert alert-warning d-print-none py-2">
    <i class="bi bi-exclamation-triangle-fill me-1"></i>
    La licencia del sistema vence <?= $_licDias === 0 ? '<b>hoy</b>' : 'en <b>' . $_licDias . ' día' . ($_licDias == 1 ? '' : 's') . '</b>' ?>
    (<?= fecha_ar(licencia_vencimiento()) ?>). Para renovarla contactate con Leandro Jorgensen.
  </div>
<?php endif; ?>
<?php foreach (flash() as $f): ?>
  <div class="alert alert-<?= e($f[0]) ?> alert-dismissible fade show d-print-none">
    <?= e($f[1]) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endforeach; ?>

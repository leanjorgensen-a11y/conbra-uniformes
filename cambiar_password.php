<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();
if (via_rrhh()) { flash('info', 'Entraste desde RRHH: tu contraseña es la de RRHH.'); redirect('canjes.php'); }
$pageTitle = 'Cambiar contraseña';

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $actual = (string)($_POST['actual'] ?? '');
  $nueva  = (string)($_POST['nueva'] ?? '');
  $rep    = (string)($_POST['repetir'] ?? '');

  $st = db()->prepare("SELECT Pass FROM usuarios WHERE IdUsuario = ?");
  $st->execute([$_SESSION['IdUsuario']]);
  $hash = (string)$st->fetchColumn();

  if (!password_verify($actual, $hash))  $err = 'La contraseña actual no es correcta.';
  elseif (strlen($nueva) < 8)            $err = 'La nueva contraseña debe tener al menos 8 caracteres.';
  elseif ($nueva !== $rep)               $err = 'Las contraseñas nuevas no coinciden.';
  elseif ($nueva === $actual)            $err = 'La nueva contraseña tiene que ser distinta a la actual.';
  else {
    db()->prepare("UPDATE usuarios SET Pass = ?, DebeCambiarPass = 0 WHERE IdUsuario = ?")
        ->execute([password_hash($nueva, PASSWORD_DEFAULT), $_SESSION['IdUsuario']]);
    $_SESSION['DebeCambiarPass'] = 0;
    flash('success', 'Contraseña actualizada.');
    redirect('canjes.php');
  }
}
require __DIR__ . '/inc/header.php';
?>
<div class="row justify-content-center">
  <div class="col-md-6 col-lg-5">
    <div class="card shadow-sm">
      <div class="card-body p-4">
        <h5 class="fw-bold mb-3"><i class="bi bi-key-fill me-2"></i>Cambiar contraseña</h5>
        <?php if (!empty($_SESSION['DebeCambiarPass'])): ?>
          <div class="alert alert-warning py-2">Antes de seguir tenés que elegir una contraseña propia.</div>
        <?php endif; ?>
        <?php if ($err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endif; ?>
        <form method="post">
          <?= csrf_field() ?>
          <div class="mb-3"><label class="form-label">Contraseña actual</label><input type="password" name="actual" class="form-control" required></div>
          <div class="mb-3"><label class="form-label">Nueva contraseña</label><input type="password" name="nueva" class="form-control" minlength="8" required></div>
          <div class="mb-4"><label class="form-label">Repetir nueva</label><input type="password" name="repetir" class="form-control" minlength="8" required></div>
          <button class="btn btn-brand w-100">Guardar</button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>

<?php
require __DIR__ . '/inc/bootstrap.php';
require_admin();
$pageTitle = 'Usuarios';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $accion = $_POST['accion'] ?? '';
  $id     = (int)($_POST['IdUsuario'] ?? 0);

  if ($accion === 'guardar') {
    $user = trim($_POST['User'] ?? '');
    $nom  = trim($_POST['Nombre'] ?? '');
    $ape  = trim($_POST['Apellido'] ?? '');
    $tipo = ($_POST['TipoUser'] ?? '') === 'Admin' ? 'Admin' : 'Usuario';
    $pass = (string)($_POST['Pass'] ?? '');
    $volver = 'usuarios.php?' . ($id ? 'editar=' . $id : 'nuevo=1');

    if (!preg_match('/^[A-Za-z0-9._-]{3,60}$/', $user)) { flash('danger', 'Usuario: 3 a 60 caracteres, solo letras, números, punto, guion.'); redirect($volver); }
    if ($nom === '') { flash('danger', 'El nombre es obligatorio.'); redirect($volver); }
    // Los usuarios rrhh.* los maneja la entrada desde RRHH: no se editan ni se crean a mano
    $st = $pdo->prepare("SELECT User FROM usuarios WHERE IdUsuario = ?");
    $st->execute([$id]);
    if (strpos($user, RRHH_PREFIJO_USER) === 0 || strpos((string)$st->fetchColumn(), RRHH_PREFIJO_USER) === 0) {
      flash('danger', 'Los usuarios que empiezan con "' . RRHH_PREFIJO_USER . '" entran desde RRHH: no se editan acá (solo se pueden activar o desactivar).'); redirect('usuarios.php');
    }
    if ((!$id || $pass !== '') && strlen($pass) < 8) { flash('danger', 'La contraseña inicial debe tener al menos 8 caracteres.'); redirect($volver); }
    if ($id === (int)$_SESSION['IdUsuario'] && $tipo !== 'Admin') { flash('danger', 'No podés quitarte el rol de administrador a vos mismo.'); redirect($volver); }

    $st = $pdo->prepare("SELECT 1 FROM usuarios WHERE User = ? AND IdUsuario <> ?");
    $st->execute([$user, $id]);
    if ($st->fetchColumn()) { flash('danger', 'Ese nombre de usuario ya existe.'); redirect($volver); }

    if ($id) {
      $pdo->prepare("UPDATE usuarios SET User = ?, Nombre = ?, Apellido = ?, TipoUser = ? WHERE IdUsuario = ?")
          ->execute([$user, $nom, $ape, $tipo, $id]);
      if ($pass !== '') {
        $pdo->prepare("UPDATE usuarios SET Pass = ?, DebeCambiarPass = 1 WHERE IdUsuario = ?")
            ->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
      }
      flash('success', 'Usuario actualizado.' . ($pass !== '' ? ' Deberá cambiar la contraseña al ingresar.' : ''));
    } else {
      $pdo->prepare("INSERT INTO usuarios (User, Pass, Nombre, Apellido, TipoUser, DebeCambiarPass) VALUES (?,?,?,?,?,1)")
          ->execute([$user, password_hash($pass, PASSWORD_DEFAULT), $nom, $ape, $tipo]);
      flash('success', "Usuario $user creado. Deberá cambiar la contraseña al ingresar.");
    }
    redirect('usuarios.php');
  }

  if ($accion === 'activo' && $id && $id !== (int)$_SESSION['IdUsuario']) {
    $pdo->prepare("UPDATE usuarios SET Activo = 1 - Activo WHERE IdUsuario = ?")->execute([$id]);
    flash('success', 'Estado del usuario actualizado.');
  }
  redirect('usuarios.php');
}

$form = null;
if (isset($_GET['nuevo'])) {
  $form = ['IdUsuario' => 0, 'User' => '', 'Nombre' => '', 'Apellido' => '', 'TipoUser' => 'Usuario'];
} elseif (!empty($_GET['editar'])) {
  $st = $pdo->prepare("SELECT * FROM usuarios WHERE IdUsuario = ?");
  $st->execute([(int)$_GET['editar']]);
  $form = $st->fetch() ?: null;
}

$usuarios = $pdo->query("
  SELECT u.*, (SELECT COUNT(*) FROM canjes c WHERE c.IdUsuario = u.IdUsuario AND c.Vigente = 1) AS Canjes
  FROM usuarios u ORDER BY u.Activo DESC, u.Nombre")->fetchAll();

require __DIR__ . '/inc/header.php';
?>
<div class="page-header">
  <h4><i class="bi bi-people-fill me-2"></i>Usuarios</h4>
  <span class="small text-muted me-auto">Cada persona que marca canjes tiene que tener su propio usuario: es lo que queda grabado en cada canje. <b>Usuario</b> solo marca canjes; <b>Admin</b> además importa, anula y exporta.</span>
  <a href="usuarios.php?nuevo=1" class="btn btn-brand"><i class="bi bi-person-plus me-1"></i>Nuevo usuario</a>
</div>

<?php if ($form): ?>
<div class="card shadow-sm mb-4">
  <div class="card-header fw-semibold"><?= $form['IdUsuario'] ? 'Modificar usuario' : 'Alta de usuario' ?></div>
  <div class="card-body">
    <form method="post" class="row g-3" autocomplete="off">
      <?= csrf_field() ?><input type="hidden" name="accion" value="guardar"><input type="hidden" name="IdUsuario" value="<?= (int)$form['IdUsuario'] ?>">
      <div class="col-md-4"><label class="form-label">Usuario *</label><input name="User" class="form-control" required value="<?= e($form['User']) ?>"></div>
      <div class="col-md-4"><label class="form-label">Nombre *</label><input name="Nombre" class="form-control" required value="<?= e($form['Nombre']) ?>"></div>
      <div class="col-md-4"><label class="form-label">Apellido</label><input name="Apellido" class="form-control" value="<?= e($form['Apellido']) ?>"></div>
      <div class="col-md-4"><label class="form-label">Rol</label>
        <select name="TipoUser" class="form-select">
          <option value="Usuario" <?= $form['TipoUser'] === 'Usuario' ? 'selected' : '' ?>>Usuario</option>
          <option value="Admin" <?= $form['TipoUser'] === 'Admin' ? 'selected' : '' ?>>Admin</option>
        </select></div>
      <div class="col-md-4"><label class="form-label"><?= $form['IdUsuario'] ? 'Resetear contraseña' : 'Contraseña inicial *' ?></label>
        <input name="Pass" type="text" class="form-control" minlength="8" <?= $form['IdUsuario'] ? 'placeholder="Dejar vacío para no cambiar"' : 'required' ?>>
        <div class="form-text">El usuario la tendrá que cambiar en su primer ingreso.</div></div>
      <div class="col-12 d-flex gap-2"><button class="btn btn-brand">Guardar</button><a href="usuarios.php" class="btn btn-outline-secondary">Cancelar</a></div>
    </form>
  </div>
</div>
<?php endif; ?>

<div class="card shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead class="table-light"><tr><th>Usuario</th><th>Nombre</th><th>Rol</th><th class="text-center">Canjes registrados</th><th>Estado</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($usuarios as $u): ?>
        <tr class="<?= $u['Activo'] ? '' : 'text-muted' ?>">
          <?php $deRrhh = strpos($u['User'], RRHH_PREFIJO_USER) === 0; ?>
          <td class="fw-semibold"><?= e($u['User']) ?><?= $deRrhh ? ' <span class="badge text-bg-info" title="Entra desde la tarjeta de RRHH, con su contraseña de RRHH">RRHH</span>' : '' ?></td>
          <td><?= e(trim($u['Nombre'] . ' ' . $u['Apellido'])) ?></td>
          <td><?= $u['TipoUser'] === 'Admin' ? '<span class="badge text-bg-dark">Admin</span>' : 'Usuario' ?></td>
          <td class="text-center"><?= (int)$u['Canjes'] ?></td>
          <td><?= $u['Activo'] ? '<span class="badge text-bg-success">Activo</span>' : '<span class="badge text-bg-secondary">Inactivo</span>' ?></td>
          <td class="text-end text-nowrap">
            <?php if (!$deRrhh): ?><a href="usuarios.php?editar=<?= (int)$u['IdUsuario'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a><?php endif; ?>
            <?php if ((int)$u['IdUsuario'] !== (int)$_SESSION['IdUsuario']): ?>
            <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="accion" value="activo"><input type="hidden" name="IdUsuario" value="<?= (int)$u['IdUsuario'] ?>">
              <button class="btn btn-sm <?= $u['Activo'] ? 'btn-outline-danger' : 'btn-outline-success' ?>" title="<?= $u['Activo'] ? 'Desactivar' : 'Activar' ?>">
                <i class="bi <?= $u['Activo'] ? 'bi-person-x' : 'bi-person-check' ?>"></i></button></form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>

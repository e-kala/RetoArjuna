<?php
require_once __DIR__ . '/../../backend/auth.php';
require_role('admin'); requerir_csrf_form();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'eliminar') {
    grupo_eliminar($conn, (int) $_POST['id']);
    if (es_peticion_ajax()) { echo json_encode(['success' => true, 'redirect' => 'grupos.php']); exit; }
    header('Location: grupos.php'); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'quitar_miembro') {
    grupo_quitar_miembro($conn, (int) $_POST['grupo_id'], (int) $_POST['usuario_id']);
    if (es_peticion_ajax()) { echo json_encode(['success' => true, 'redirect' => 'grupo_form.php?id=' . (int) $_POST['grupo_id']]); exit; }
    header('Location: grupo_form.php?id=' . (int) $_POST['grupo_id']); exit;
}

$grupos = grupos_listar($conn);
$pageTitle = 'Grupos'; include __DIR__ . '/_header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 mb-0">Grupos</h1>
  <a href="grupo_form.php" class="btn btn-success btn-sm">+ Nuevo grupo</a>
</div>
<p class="text-muted">Un grupo concede acceso automático a los cursos/eventos que elijas a todos sus miembros. Se invita a alguien compartiendo el enlace de invitación del grupo.</p>
<div class="table-responsive">
  <table class="table align-middle">
    <thead><tr><th>Grupo</th><th>Estado</th><th>Miembros</th><th>Contenidos con acceso</th><th>Acciones</th></tr></thead>
    <tbody>
      <?php foreach ($grupos as $g): ?>
        <tr>
          <td><strong><?= htmlspecialchars($g['nombre']) ?></strong><?php if ($g['descripcion']): ?><div class="small text-muted"><?= htmlspecialchars(mb_strimwidth($g['descripcion'], 0, 80, '…')) ?></div><?php endif; ?></td>
          <td><span class="badge <?= (int) $g['activo'] === 1 ? 'bg-success' : 'bg-secondary' ?>"><?= (int) $g['activo'] === 1 ? 'Activo' : 'Inactivo' ?></span></td>
          <td><?= (int) $g['total_miembros'] ?></td>
          <td><?= (int) $g['total_contenidos'] ?></td>
          <td>
            <div class="d-flex gap-1">
              <a class="btn btn-sm btn-outline-primary" href="grupo_form.php?id=<?= (int) $g['id'] ?>">Editar</a>
              <form method="post" data-ajax-form data-confirm="¿Eliminar este grupo? Sus miembros perderán el acceso que daba.">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="eliminar">
                <input type="hidden" name="id" value="<?= (int) $g['id'] ?>">
                <button class="btn btn-sm btn-outline-danger">Eliminar</button>
              </form>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$grupos): ?><tr><td colspan="5" class="text-muted text-center">Aún no hay grupos.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php include __DIR__ . '/_footer.php'; ?>

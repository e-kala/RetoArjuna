<?php
require_once __DIR__ . '/../../backend/auth.php';
require_role('admin'); requerir_csrf_form();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$grupo = $id ? grupo_obtener($conn, $id) : null;
if ($id && !$grupo) { header('Location: grupos.php'); exit; }
$grupo = $grupo ?: ['nombre' => '', 'descripcion' => '', 'activo' => 1, 'token_invitacion' => ''];

$cursos = $conn->query("SELECT id, titulo FROM cursos WHERE activo = 1 ORDER BY titulo")->fetch_all(MYSQLI_ASSOC);
$eventos = $conn->query("SELECT id, titulo FROM eventos WHERE activo = 1 ORDER BY titulo")->fetch_all(MYSQLI_ASSOC);
$contenidosVinculados = $id ? grupo_contenidos($conn, $id) : [];

$error = '';
$mensajeMiembro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'agregar_miembro' && $id) {
    $email = trim((string) ($_POST['email_miembro'] ?? ''));
    if ($email === '') {
        $mensajeMiembro = 'Escribe un correo.';
    } elseif (!grupo_agregar_miembro_por_email($conn, $id, $email)) {
        $mensajeMiembro = 'No existe ninguna cuenta con ese correo.';
    } else {
        $mensajeMiembro = 'Añadido.';
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'regenerar_token' && $id) {
    grupo_regenerar_token($conn, $id);
    header('Location: grupo_form.php?id=' . $id); exit;
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'quitar_miembro' && $id) {
    grupo_quitar_miembro($conn, $id, (int) ($_POST['usuario_id'] ?? 0));
    if (es_peticion_ajax()) { echo json_encode(['success' => true, 'redirect' => 'grupo_form.php?id=' . $id]); exit; }
    header('Location: grupo_form.php?id=' . $id); exit;
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['accion'])) {
    $nombre = trim((string) ($_POST['nombre'] ?? ''));
    $descripcion = trim((string) ($_POST['descripcion'] ?? ''));
    $activo = isset($_POST['activo']);
    $contenidos = [];
    foreach (($_POST['curso_ids'] ?? []) as $cid) { $contenidos[] = ['tipo' => 'curso', 'id' => (int) $cid]; }
    foreach (($_POST['evento_ids'] ?? []) as $cid) { $contenidos[] = ['tipo' => 'evento', 'id' => (int) $cid]; }

    if ($nombre === '') {
        $error = 'El nombre es obligatorio.';
    } else {
        try {
            $id = grupo_guardar($conn, $id, $nombre, $descripcion, $activo, $contenidos);
            if (es_peticion_ajax()) { echo json_encode(['success' => true, 'redirect' => 'grupo_form.php?id=' . $id]); exit; }
            header('Location: grupo_form.php?id=' . $id); exit;
        } catch (Throwable $e) {
            $error = 'No se pudo guardar el grupo.';
        }
    }
}

if ($id && !$grupo['token_invitacion']) { $grupo = grupo_obtener($conn, $id); }
$miembros = $id ? grupo_miembros($conn, $id) : [];
$urlInvitacion = $id ? rtrim((string) BASE_URL, '/') . '/index.php?action=grupo_unirse&token=' . urlencode((string) $grupo['token_invitacion']) : '';

$pageTitle = $id ? 'Editar grupo' : 'Nuevo grupo';
include __DIR__ . '/_header.php';
?>
<h1 class="h4 mb-3"><?= htmlspecialchars($pageTitle) ?></h1>
<?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<form method="post" data-ajax-form class="row g-3">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= $id ?>">
  <div class="col-md-8"><label class="form-label">Nombre</label><input class="form-control" name="nombre" required value="<?= htmlspecialchars($grupo['nombre']) ?>"></div>
  <div class="col-md-4 form-check form-switch mt-4">
    <input class="form-check-input" type="checkbox" name="activo" id="activo" <?= (int) $grupo['activo'] === 1 ? 'checked' : '' ?>>
    <label class="form-check-label" for="activo">Activo</label>
  </div>
  <div class="col-12"><label class="form-label">Descripción (opcional)</label><textarea class="form-control" rows="2" name="descripcion"><?= htmlspecialchars((string) $grupo['descripcion']) ?></textarea></div>

  <div class="col-12">
    <label class="form-label">Cursos y eventos a los que este grupo da acceso</label>
    <div class="row">
      <div class="col-md-6">
        <strong class="small d-block mb-1">Cursos</strong>
        <?php foreach ($cursos as $c): ?>
          <?php $marcado = in_array((string) $c['id'], array_column(array_filter($contenidosVinculados, fn($x) => $x['tipo_contenido'] === 'curso'), 'contenido_id'), false); ?>
          <label class="form-check d-block"><input class="form-check-input" type="checkbox" name="curso_ids[]" value="<?= (int) $c['id'] ?>" <?= $marcado ? 'checked' : '' ?>> <?= htmlspecialchars($c['titulo']) ?></label>
        <?php endforeach; ?>
        <?php if (!$cursos): ?><p class="text-muted small">No hay cursos publicados.</p><?php endif; ?>
      </div>
      <div class="col-md-6">
        <strong class="small d-block mb-1">Eventos</strong>
        <?php foreach ($eventos as $e): ?>
          <?php $marcado = in_array((string) $e['id'], array_column(array_filter($contenidosVinculados, fn($x) => $x['tipo_contenido'] === 'evento'), 'contenido_id'), false); ?>
          <label class="form-check d-block"><input class="form-check-input" type="checkbox" name="evento_ids[]" value="<?= (int) $e['id'] ?>" <?= $marcado ? 'checked' : '' ?>> <?= htmlspecialchars($e['titulo']) ?></label>
        <?php endforeach; ?>
        <?php if (!$eventos): ?><p class="text-muted small">No hay eventos publicados.</p><?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-12"><button class="btn btn-success">Guardar grupo</button></div>
</form>

<?php if ($id): ?>
  <hr class="my-4">
  <h2 class="h5">Invitación</h2>
  <div class="input-group mb-2" style="max-width:640px;">
    <input type="text" class="form-control" readonly value="<?= htmlspecialchars($urlInvitacion) ?>" id="urlInvitacion">
    <button type="button" class="btn btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById('urlInvitacion').value)">Copiar</button>
  </div>
  <form method="post" data-ajax-form data-confirm="¿Regenerar el enlace? El anterior dejará de funcionar.">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $id ?>">
    <input type="hidden" name="accion" value="regenerar_token">
    <button class="btn btn-sm btn-outline-danger">Regenerar enlace</button>
  </form>

  <h2 class="h5 mt-4">Miembros (<?= count($miembros) ?>)</h2>
  <form method="post" data-ajax-form class="row g-2 mb-3" style="max-width:520px;">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $id ?>">
    <input type="hidden" name="accion" value="agregar_miembro">
    <div class="col-8"><input type="email" class="form-control" name="email_miembro" placeholder="correo@ejemplo.com" required></div>
    <div class="col-4"><button class="btn btn-outline-primary w-100">Añadir por correo</button></div>
    <?php if ($mensajeMiembro): ?><div class="col-12"><p class="small mb-0"><?= htmlspecialchars($mensajeMiembro) ?></p></div><?php endif; ?>
  </form>
  <div class="table-responsive">
    <table class="table table-sm align-middle">
      <thead><tr><th>Usuario</th><th>Correo</th><th>Desde</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($miembros as $m): ?>
          <tr>
            <td><?= htmlspecialchars((string) $m['username']) ?></td>
            <td><?= htmlspecialchars((string) $m['email']) ?></td>
            <td><?= htmlspecialchars(date('d/m/Y', strtotime($m['agregado_at']))) ?></td>
            <td>
              <form method="post" data-ajax-form data-confirm="¿Quitar a este usuario del grupo?">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="quitar_miembro">
                <input type="hidden" name="grupo_id" value="<?= $id ?>">
                <input type="hidden" name="usuario_id" value="<?= (int) $m['id'] ?>">
                <button class="btn btn-sm btn-outline-danger">Quitar</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$miembros): ?><tr><td colspan="4" class="text-muted text-center">Nadie se ha unido todavía.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
<?php else: ?>
  <p class="text-muted mt-4">Guarda el grupo primero para obtener su enlace de invitación.</p>
<?php endif; ?>

<?php include __DIR__ . '/_footer.php'; ?>

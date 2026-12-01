<?php
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/eventos_recurrentes.php';
require_once __DIR__ . '/../../backend/sesiones_evento.php';
require_role('admin');
requerir_csrf_form();
lecciones_grabaciones_asegurar_esquema($conn);
sesiones_evento_asegurar_esquema($conn);

// Una lección pertenece a un curso O a un evento, nunca ambos (ver
// schema_lecciones_compartidas.sql) — esta pantalla gestiona lecciones para
// cualquiera de los dos, según qué parámetro venga en la URL.
$cursoId = (int) ($_GET['curso_id'] ?? $_POST['curso_id'] ?? 0);
$eventoId = (int) ($_GET['evento_id'] ?? $_POST['evento_id'] ?? 0);
$esEvento = $eventoId > 0;
$esGrabaciones = false;

if ($esEvento) {
    $stmt = $conn->prepare('SELECT id, titulo, recurrencia_activa FROM eventos WHERE id = ?');
    $stmt->bind_param('i', $eventoId);
    $stmt->execute();
    $padre = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $padreId = $eventoId;
    $volverUrl = 'eventos.php';
    $nuevaLeccionUrl = 'leccion_form.php?evento_id=' . $padreId;
    // Un evento recurrente reutiliza la misma fila para cada ocurrencia —
    // "lección" aquí es, en realidad, la grabación de una sesión pasada.
    // Se llama distinto y se ordena por fecha (más nueva primero) en vez
    // de por el orden manual de un temario de curso.
    $esGrabaciones = (int) ($padre['recurrencia_activa'] ?? 0) === 1;
} else {
    $stmt = $conn->prepare('SELECT id, titulo FROM cursos WHERE id = ?');
    $stmt->bind_param('i', $cursoId);
    $stmt->execute();
    $padre = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $padreId = $cursoId;
    $volverUrl = 'cursos.php';
    $nuevaLeccionUrl = 'leccion_form.php?curso_id=' . $padreId;
}

if (!$padre) {
    header('Location: ' . $volverUrl);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'eliminar_leccion') {
    $esAjax = es_peticion_ajax();
    $id = (int) $_POST['id'];
    if ($esEvento) {
        $stmt = $conn->prepare('DELETE FROM lecciones WHERE id = ? AND evento_id = ?');
    } else {
        $stmt = $conn->prepare('DELETE FROM lecciones WHERE id = ? AND curso_id = ?');
    }
    $stmt->bind_param('ii', $id, $padreId);
    $stmt->execute();
    $stmt->close();
    if ($esAjax) {
        echo json_encode(['success' => true, 'eliminado' => true, 'mensaje' => 'Lección eliminada.']);
        exit;
    }
    header('Location: lecciones.php?' . ($esEvento ? 'evento_id=' : 'curso_id=') . $padreId);
    exit;
}

if ($esGrabaciones) {
    $stmt = $conn->prepare('SELECT * FROM lecciones WHERE evento_id = ? ORDER BY COALESCE(fecha_sesion, DATE(created_at)) DESC, orden DESC');
} else {
    $stmt = $esEvento
        ? $conn->prepare('SELECT * FROM lecciones WHERE evento_id = ? ORDER BY orden')
        : $conn->prepare('SELECT * FROM lecciones WHERE curso_id = ? ORDER BY orden');
}
$stmt->bind_param('i', $padreId);
$stmt->execute();
$lecciones = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$esSesiones = $esEvento && !$esGrabaciones;
$plural = $esGrabaciones ? 'Grabaciones' : ($esSesiones ? 'Sesiones' : 'Lecciones');
$singular = $esGrabaciones ? 'grabación' : ($esSesiones ? 'sesión' : 'lección');
$pageTitle = $plural . ' · ' . $padre['titulo'];
include __DIR__ . '/_header.php';
?>
<div class="d-flex justify-content-between mb-3">
  <h1 class="h4"><?= $plural ?> de "<?= htmlspecialchars($padre['titulo']) ?>"</h1>
  <a href="<?= htmlspecialchars($nuevaLeccionUrl) ?>" class="btn btn-success btn-sm">+ Nueva <?= $singular ?></a>
</div>
<?php if ($esGrabaciones): ?><p class="text-muted">Más nueva primero. Cada grabación queda disponible para quien tenga acceso al evento, sin importar cuándo se une.</p><?php endif; ?>
<div class="table-responsive">
<table class="table table-bordered bg-white">
  <thead><tr><?= $esGrabaciones ? '<th>Fecha</th>' : '<th>Orden</th>' ?><th>Título</th><?= $esSesiones ? '<th>Fecha y hora</th>' : '' ?><th>Tipo</th><th>Estado</th><th>Demo</th><th>Creado</th><th>Acciones</th></tr></thead>
  <tbody>
    <?php foreach ($lecciones as $l): ?>
      <tr>
        <?php if ($esGrabaciones): ?>
          <td><?= htmlspecialchars(date('d/m/Y', strtotime($l['fecha_sesion'] ?: $l['created_at']))) ?></td>
        <?php else: ?>
          <td><?= (int) $l['orden'] ?></td>
        <?php endif; ?>
        <td><a href="../../index.php?action=leccion&id=<?= (int) $l['id'] ?>&preview=1" target="_blank"><?= htmlspecialchars($l['titulo']) ?></a></td>
        <?php if ($esSesiones): ?>
          <td class="small"><?php if (!empty($l['sesion_inicio'])): ?><?= htmlspecialchars(date('d/m/Y H:i', strtotime($l['sesion_inicio']))) ?><?= !empty($l['sesion_fin']) ? '–' . htmlspecialchars(date('H:i', strtotime($l['sesion_fin']))) : '' ?> <span class="text-muted">CDMX</span><?php if (!empty($l['grabacion_url'])): ?> <span class="badge bg-success-subtle text-success-emphasis">Con grabación</span><?php endif; ?><?php else: ?><span class="text-muted">Sin fecha</span><?php endif; ?></td>
        <?php endif; ?>
        <td><?= $l['tipo_contenido'] === 'quiz' ? 'Quiz' : 'Contenido' ?></td>
        <td><?= $l['estado_publicacion'] === 'publicado' ? '<span class="badge bg-success">Publicado</span>' : '<span class="badge bg-secondary">Borrador</span>' ?></td>
        <td><?= (int) $l['vista_previa'] === 1 ? 'Sí' : 'No' ?></td>
        <td><?= htmlspecialchars(date('d/m/Y', strtotime($l['created_at']))) ?></td>
        <td class="d-flex gap-2">
          <a href="leccion_form.php?<?= $esEvento ? 'evento_id=' : 'curso_id=' ?><?= $padreId ?>&id=<?= (int) $l['id'] ?>" class="btn btn-sm btn-outline-primary">Editar</a>
          <?php if ($l['tipo_contenido'] === 'quiz'): ?>
            <a href="quiz_form.php?leccion_id=<?= (int) $l['id'] ?>" class="btn btn-sm btn-outline-info">Preguntas</a>
          <?php endif; ?>
          <a href="../../index.php?action=leccion&id=<?= (int) $l['id'] ?>&preview=1" target="_blank" class="btn btn-sm btn-outline-secondary">Ver</a>
          <form method="post" data-ajax="eliminar" data-confirm="¿Eliminar esta <?= $singular ?>?">
            <?= csrf_field() ?>
            <input type="hidden" name="<?= $esEvento ? 'evento_id' : 'curso_id' ?>" value="<?= $padreId ?>">
            <input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
            <input type="hidden" name="accion" value="eliminar_leccion">
            <button class="btn btn-sm btn-outline-danger">Eliminar</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php include __DIR__ . '/_footer.php'; ?>

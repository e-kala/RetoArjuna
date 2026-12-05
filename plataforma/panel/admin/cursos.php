<?php
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/_listado_acciones.php';
require_once __DIR__ . '/../../backend/slug.php';
require_role('admin');
requerir_csrf_form();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_listado_acciones_basicas($conn, 'cursos', [
        'eliminar' => 'eliminar_curso',
        'eliminado' => 'Curso eliminado.',
        'mensajes' => ['Curso publicado.', 'Curso oculto.'],
        'botones' => ['Ocultar', 'Publicar'],
        'estados' => ['Publicado', 'Oculto'],
    ]);
    $id = (int) ($_POST['id'] ?? 0);
    if (($_POST['accion'] ?? '') === 'convertir_a_evento') {
        $stmt = $conn->prepare('SELECT * FROM cursos WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $c = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($c) {
            // Se copian los campos en común; el resto queda con valores por
            // defecto razonables — fecha_inicio se pone en el pasado (la
            // fecha de creación del curso) para que aparezca de una vez en
            // "eventos pasados/grabados", y el admin la ajusta si hace falta.
            // Mismo slug si está libre en eventos; si no, slug-2… (antes el
            // INSERT chocaba con el índice único y la conversión no hacía nada).
            $slugEvento = ra_slug_unico($conn, 'eventos', (string) $c['slug']);
            $stmt = $conn->prepare(
                "INSERT INTO eventos (titulo, slug, descripcion, tipo, fecha_inicio, precio, imagen_portada, gratuito, activo)
                 VALUES (?, ?, ?, 'online', ?, ?, ?, ?, ?)"
            );
            $stmt->bind_param('ssssdsii', $c['titulo'], $slugEvento, $c['descripcion'], $c['created_at'], $c['precio'], $c['imagen_portada'], $c['gratuito'], $c['activo']);
            if ($stmt->execute()) {
                $nuevoEventoId = $stmt->insert_id;
                $stmt->close();
                // El curso original se oculta, NO se borra — conserva su
                // historial (progreso/pagos/certificados). Las lecciones sí se
                // REASIGNAN al evento nuevo para que el contenido siga siendo
                // accesible (ver schema_lecciones_compartidas.sql).
                $stmtLec = $conn->prepare('UPDATE lecciones SET curso_id = NULL, evento_id = ? WHERE curso_id = ?');
                $stmtLec->bind_param('ii', $nuevoEventoId, $id);
                $stmtLec->execute();
                $stmtLec->close();

                $stmtOff = $conn->prepare('UPDATE cursos SET activo = 0 WHERE id = ?');
                $stmtOff->bind_param('i', $id);
                $stmtOff->execute();
                $stmtOff->close();
                header('Location: contenido_form.php?tipo=evento&id=' . $nuevoEventoId);
                exit;
            }
            $stmt->close();
        }
    }
    header('Location: cursos.php');
    exit;
}

require __DIR__ . '/_cursos_query.php';

$pageTitle = 'Cursos';
include __DIR__ . '/_header.php';
?>
<div class="d-flex justify-content-between mb-3">
  <h1 class="h4">Cursos</h1>
  <a href="contenido_form.php?tipo=curso" class="btn btn-success btn-sm">+ Nuevo curso</a>
</div>
<form method="get" class="mb-3 d-flex gap-2 flex-wrap" style="max-width:400px;">
  <input type="search" name="q" class="form-control" placeholder="Buscar por título" value="<?= htmlspecialchars($busqueda) ?>" autocomplete="off">
</form>
<div data-filtro-region>
<div class="table-responsive">
<table class="table table-bordered bg-white">
  <thead><tr><th>Título</th><th>Precio</th><th>Lecciones</th><th>Creado</th><th>Estado</th><th>Acciones</th></tr></thead>
  <tbody>
    <?php include __DIR__ . '/_cursos_filas.php'; ?>
  </tbody>
</table>
</div>
</div>
<?php include __DIR__ . '/_footer.php'; ?>

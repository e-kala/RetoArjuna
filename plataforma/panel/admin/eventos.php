<?php
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/_listado_acciones.php';
require_once __DIR__ . '/../../backend/slug.php';
require_once __DIR__ . '/../../backend/eventos_recurrentes.php';
require_role('admin');
requerir_csrf_form();
eventos_recurrentes_asegurar_esquema($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_listado_acciones_basicas($conn, 'eventos', [
        'eliminar' => 'eliminar_evento',
        'eliminado' => 'Evento eliminado.',
        'mensajes' => ['Evento publicado.', 'Evento oculto.'],
        'botones' => ['Ocultar', 'Publicar'],
        'estados' => ['Publicado', 'Oculto'],
    ]);
    $id = (int) ($_POST['id'] ?? 0);
    if (($_POST['accion'] ?? '') === 'convertir_a_curso') {
        $stmt = $conn->prepare('SELECT * FROM eventos WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $ev = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($ev) {
            // Mismo slug si está libre en cursos; si no, slug-2… (antes el
            // INSERT chocaba con el índice único y la conversión no hacía nada).
            $slugCurso = ra_slug_unico($conn, 'cursos', (string) $ev['slug']);
            $stmt = $conn->prepare(
                "INSERT INTO cursos (titulo, slug, descripcion, nivel, precio, imagen_portada, gratuito, activo)
                 VALUES (?, ?, ?, 'principiante', ?, ?, ?, ?)"
            );
            $stmt->bind_param('sssdsii', $ev['titulo'], $slugCurso, $ev['descripcion'], $ev['precio'], $ev['imagen_portada'], $ev['gratuito'], $ev['activo']);
            if ($stmt->execute()) {
                $nuevoCursoId = $stmt->insert_id;
                $stmt->close();
                // El evento original se oculta, NO se borra — conserva su
                // historial (inscripciones/certificados/pagos). Las lecciones
                // sí se REASIGNAN al curso nuevo para que el contenido siga
                // siendo accesible (ver schema_lecciones_compartidas.sql).
                $stmtLec = $conn->prepare('UPDATE lecciones SET evento_id = NULL, curso_id = ? WHERE evento_id = ?');
                $stmtLec->bind_param('ii', $nuevoCursoId, $id);
                $stmtLec->execute();
                $stmtLec->close();

                $stmtOff = $conn->prepare('UPDATE eventos SET activo = 0 WHERE id = ?');
                $stmtOff->bind_param('i', $id);
                $stmtOff->execute();
                $stmtOff->close();
                header('Location: contenido_form.php?tipo=curso&id=' . $nuevoCursoId);
                exit;
            }
            $stmt->close();
        }
    }
    header('Location: eventos.php');
    exit;
}

require __DIR__ . '/_eventos_query.php';

$pageTitle = 'Eventos';
include __DIR__ . '/_header.php';
?>
<div class="d-flex justify-content-between mb-3">
  <h1 class="h4">Eventos</h1>
  <a href="contenido_form.php?tipo=evento" class="btn btn-success btn-sm">+ Nuevo evento</a>
</div>
<form method="get" class="mb-3 d-flex gap-2 flex-wrap" style="max-width:400px;">
  <input type="search" name="q" class="form-control" placeholder="Buscar por título" value="<?= htmlspecialchars($busqueda) ?>" autocomplete="off">
</form>
<div data-filtro-region>
<div class="table-responsive">
<table class="table table-bordered bg-white">
  <thead><tr><th>Título</th><th>Tipo</th><th>Fecha del evento</th><th>Creado</th><th>Precio</th><th>Inscritos</th><th>Lecciones</th><th>Estado</th><th>Acciones</th></tr></thead>
  <tbody>
    <?php include __DIR__ . '/_eventos_filas.php'; ?>
  </tbody>
</table>
</div>
</div>
<?php include __DIR__ . '/_footer.php'; ?>

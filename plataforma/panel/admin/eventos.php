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
    if (($_POST['accion'] ?? '') === 'clonar_evento') {
        require_once __DIR__ . '/../../backend/evento_clonar.php';
        try {
            $r = evento_clonar($conn, $id, [
                'titulo' => (string) ($_POST['titulo'] ?? ''),
                'fecha_inicio' => (string) ($_POST['fecha_inicio'] ?? ''),
                'con_landing' => !empty($_POST['con_landing']),
                'admin_id' => (int) ($_SESSION['usuario_perfil_id'] ?? 0),
            ]);
            $_SESSION['evento_clonado_aviso'] = 'Evento clonado (oculto): ' . $r['lecciones'] . ' lección(es)'
                . ($r['wizards'] ? ', ' . $r['wizards'] . ' Wizard(s) clonado(s)' : '')
                . ($r['landing_id'] ? ' y su landing (también oculta, <a href="landing_form.php?id=' . (int) $r['landing_id'] . '">editarla</a>)' : '')
                . '. Revisa los datos y publícalo cuando esté listo.';
            header('Location: contenido_form.php?tipo=evento&id=' . $r['evento_id']);
        } catch (Throwable $e) {
            ra_registrar_error('Clonar evento ' . $id . ': ' . $e->getMessage());
            $_SESSION['evento_clonado_error'] = 'No se pudo clonar el evento: ' . $e->getMessage();
            header('Location: eventos.php');
        }
        exit;
    }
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
<?php if (!empty($_SESSION['evento_clonado_error'])): ?>
  <div class="alert alert-danger"><?= htmlspecialchars($_SESSION['evento_clonado_error']) ?></div>
<?php unset($_SESSION['evento_clonado_error']); endif; ?>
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
<div class="modal fade" id="modalClonarEvento" tabindex="-1" aria-labelledby="modalClonarEventoTitulo" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" class="modal-content" onsubmit="this.querySelector('[type=submit]').disabled=true">
      <?= csrf_field() ?>
      <input type="hidden" name="accion" value="clonar_evento">
      <input type="hidden" name="id" id="clonarEventoId">
      <div class="modal-header">
        <h2 class="modal-title h5" id="modalClonarEventoTitulo">Clonar evento</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body">
        <p class="small text-muted" id="clonarEventoOrigen"></p>
        <div class="mb-3">
          <label class="form-label" for="clonarEventoTitulo">Título del evento nuevo</label>
          <input type="text" class="form-control" name="titulo" id="clonarEventoTitulo" maxlength="255" required>
        </div>
        <div class="mb-3">
          <label class="form-label" for="clonarEventoFecha">Nueva fecha de inicio <span class="text-muted small">(opcional)</span></label>
          <input type="datetime-local" class="form-control" name="fecha_inicio" id="clonarEventoFecha">
          <div class="form-text">Si la cambias, las fechas de todas las sesiones se recorren los mismos días. Vacío = mismas fechas que el original.</div>
        </div>
        <div class="form-check mb-3" id="clonarEventoLandingCaja">
          <input class="form-check-input" type="checkbox" name="con_landing" value="1" id="clonarEventoLanding" checked>
          <label class="form-check-label" for="clonarEventoLanding">Clonar también su landing page <span class="text-muted small" id="clonarEventoLandingNombre"></span></label>
        </div>
        <div class="alert alert-light border small mb-0">
          <strong>Se copia:</strong> datos del evento, lecciones (textos, audios, materiales, videos, instrumentos, quizzes y Wizards), kit promotor y regalo.<br>
          <strong>No se copia:</strong> inscritos, pagos, progreso, foro, cupones, promociones, comisiones ni grabaciones.<br>
          El evento y la landing nuevos quedan <strong>ocultos</strong> hasta que los publiques.
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" class="btn btn-primary">Clonar</button>
      </div>
    </form>
  </div>
</div>
<script>
document.addEventListener('click', function (e) {
  const b = e.target.closest('.btn-clonar-evento');
  if (!b) return;
  document.getElementById('clonarEventoId').value = b.dataset.id;
  document.getElementById('clonarEventoTitulo').value = b.dataset.titulo + ' (copia)';
  document.getElementById('clonarEventoOrigen').textContent = 'Original: ' + b.dataset.titulo;
  document.getElementById('clonarEventoFecha').value = '';
  const conLanding = b.dataset.landing !== '';
  document.getElementById('clonarEventoLandingCaja').hidden = !conLanding;
  document.getElementById('clonarEventoLanding').checked = conLanding;
  document.getElementById('clonarEventoLandingNombre').textContent = conLanding ? '(' + b.dataset.landing + ')' : '';
  bootstrap.Modal.getOrCreateInstance(document.getElementById('modalClonarEvento')).show();
});
</script>
<?php include __DIR__ . '/_footer.php'; ?>

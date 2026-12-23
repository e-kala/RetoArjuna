<?php
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/_listado_acciones.php';
require_once __DIR__ . '/../../backend/slug.php';
require_once __DIR__ . '/../../backend/eventos_recurrentes.php';
require_role('admin');
requerir_csrf_form();
eventos_recurrentes_asegurar_esquema($conn);

// Ventana «Clonar»: qué tiene el evento (lecciones y partes) para elegir qué copiar.
if (isset($_GET['clonar_info'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $eid = (int) $_GET['clonar_info'];
    $hay = static function (mysqli $conn, string $tabla): bool {
        $r = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($tabla) . "'");
        return $r && $r->num_rows > 0;
    };
    $stmt = $conn->prepare("SELECT l.id, l.titulo, l.orden, l.estado_publicacion,
            (SELECT COUNT(*) FROM leccion_audios a WHERE a.leccion_id = l.id) AS audios,
            (SELECT COUNT(*) FROM leccion_materiales m WHERE m.leccion_id = l.id) + (SELECT COUNT(*) FROM leccion_videos v WHERE v.leccion_id = l.id) AS materiales,
            (SELECT COUNT(*) FROM leccion_instrumentos i WHERE i.leccion_id = l.id) AS instrumentos,
            (SELECT COUNT(*) FROM quizzes q WHERE q.leccion_id = l.id) AS quizzes,
            (SELECT COUNT(*) FROM quiz_dinamico_contenidos qc WHERE qc.tipo_contenido = 'leccion' AND qc.contenido_id = l.id) AS wizards
        FROM lecciones l WHERE l.evento_id = ? ORDER BY l.orden, l.id");
    $stmt->bind_param('i', $eid);
    $stmt->execute();
    $lecs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $kit = 0;
    foreach (['kit_promotor_archivos', 'kit_promotor_mensajes', 'kit_promotor_docs', 'kit_promotor_volantes'] as $t) {
        if ($hay($conn, $t)) $kit += (int) $conn->query("SELECT COUNT(*) n FROM {$t} WHERE tipo = 'evento' AND item_id = {$eid}")->fetch_assoc()['n'];
    }
    $regalo = $hay($conn, 'regalo_configuracion') ? (int) $conn->query("SELECT COUNT(*) n FROM regalo_configuracion WHERE evento_id = {$eid}")->fetch_assoc()['n'] : 0;
    $land = $conn->query("SELECT COALESCE(NULLIF(lp.titulo_interno, ''), lp.titulo, lp.slug) n FROM eventos e JOIN landing_pages lp ON lp.id = e.landing_page_id WHERE e.id = {$eid}")->fetch_assoc();
    echo json_encode(['lecciones' => $lecs, 'kit' => $kit, 'regalo' => $regalo, 'landing' => $land['n'] ?? null], JSON_UNESCAPED_UNICODE);
    exit;
}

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
                'lecciones' => isset($_POST['lecciones_enviadas']) ? array_map('intval', (array) ($_POST['lecciones'] ?? [])) : null,
                'partes' => isset($_POST['partes_enviadas']) ? array_map('strval', (array) ($_POST['partes'] ?? [])) : null,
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
  <div class="modal-dialog modal-dialog-scrollable">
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
        <input type="hidden" name="lecciones_enviadas" value="1">
        <input type="hidden" name="partes_enviadas" value="1">
        <h3 class="h6 mt-3">¿Qué quieres copiar?</h3>
        <div id="clonarEventoCargando" class="text-muted small">Cargando contenido del evento…</div>
        <div id="clonarEventoContenido" hidden>
          <div class="border rounded p-2 mb-2">
            <div class="d-flex justify-content-between align-items-center">
              <div class="form-check mb-0">
                <input class="form-check-input" type="checkbox" id="clonarLeccionesTodas" checked>
                <label class="form-check-label fw-semibold" for="clonarLeccionesTodas">Lecciones <span class="text-muted small" id="clonarLeccionesCuenta"></span></label>
              </div>
            </div>
            <div id="clonarLeccionesLista" class="ms-3 mt-1 small" style="max-height:220px;overflow:auto"></div>
            <div class="form-text ms-3">🎧 audio · 📎 materiales · 📝 instrumento · ❓ quiz · 🧭 Wizard. Los audios siempre se copian con su lección.</div>
          </div>
          <div class="border rounded p-2 mb-2" id="clonarPartesLeccion">
            <div class="fw-semibold small mb-1">Dentro de las lecciones elegidas</div>
            <div class="row row-cols-2 g-1 small" id="clonarPartesLeccionLista"></div>
          </div>
          <div class="border rounded p-2 mb-3">
            <div class="fw-semibold small mb-1">Del evento</div>
            <div class="small" id="clonarPartesEventoLista"></div>
          </div>
        </div>
        <div class="alert alert-light border small mb-0">
          <strong>Nunca se copia:</strong> inscritos, pagos, progreso, foro, cupones, promociones, comisiones ni grabaciones.<br>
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
(function () {
  const $ = id => document.getElementById(id);
  const esc = t => String(t ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const casilla = (name, value, etiqueta, extra, desactivada) =>
    '<div class="form-check"><input class="form-check-input" type="checkbox" name="' + name + '" value="' + esc(value) + '" id="cl_' + name.replace(/\W/g, '') + '_' + esc(value) + '"' + (desactivada ? ' disabled' : ' checked') + '>'
    + '<label class="form-check-label' + (desactivada ? ' text-muted' : '') + '" for="cl_' + name.replace(/\W/g, '') + '_' + esc(value) + '">' + etiqueta + (extra ? ' <span class="text-muted">' + extra + '</span>' : '') + '</label></div>';
  function sincronizarTodas() {
    const cs = [...document.querySelectorAll('#clonarLeccionesLista input')];
    const marcadas = cs.filter(c => c.checked).length;
    $('clonarLeccionesTodas').checked = cs.length > 0 && marcadas === cs.length;
    $('clonarLeccionesTodas').indeterminate = marcadas > 0 && marcadas < cs.length;
    $('clonarLeccionesCuenta').textContent = '(' + marcadas + ' de ' + cs.length + ')';
    $('clonarPartesLeccion').style.opacity = marcadas ? 1 : .5;
  }
  $('clonarLeccionesTodas').addEventListener('change', e => {
    document.querySelectorAll('#clonarLeccionesLista input').forEach(c => c.checked = e.target.checked);
    sincronizarTodas();
  });
  $('clonarLeccionesLista').addEventListener('change', sincronizarTodas);
  document.addEventListener('click', function (e) {
    const b = e.target.closest('.btn-clonar-evento');
    if (!b) return;
    $('clonarEventoId').value = b.dataset.id;
    $('clonarEventoTitulo').value = b.dataset.titulo + ' (copia)';
    $('clonarEventoOrigen').textContent = 'Original: ' + b.dataset.titulo;
    $('clonarEventoFecha').value = '';
    $('clonarEventoCargando').hidden = false;
    $('clonarEventoCargando').textContent = 'Cargando contenido del evento…';
    $('clonarEventoContenido').hidden = true;
    const enviar = document.querySelector('#modalClonarEvento [type=submit]');
    enviar.disabled = true;
    bootstrap.Modal.getOrCreateInstance($('modalClonarEvento')).show();
    fetch('eventos.php?clonar_info=' + encodeURIComponent(b.dataset.id), {credentials: 'same-origin'})
      .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
      .then(d => {
        const L = d.lecciones || [];
        $('clonarLeccionesLista').innerHTML = L.length ? L.map(l => {
          const tiene = [];
          if (+l.audios) tiene.push('🎧');
          if (+l.materiales) tiene.push('📎');
          if (+l.instrumentos) tiene.push('📝');
          if (+l.quizzes) tiene.push('❓');
          if (+l.wizards) tiene.push('🧭');
          return casilla('lecciones[]', l.id, esc(l.titulo || ('Lección ' + l.id)), (l.estado_publicacion !== 'publicado' ? '· borrador ' : '') + tiene.join(' '), false);
        }).join('') : '<span class="text-muted">Este evento no tiene lecciones.</span>';
        const suma = k => L.reduce((n, l) => n + (+l[k] || 0), 0);
        $('clonarPartesLeccionLista').innerHTML = [
          ['materiales', '📎 Materiales y videos', suma('materiales')],
          ['instrumentos', '📝 Instrumentos', suma('instrumentos')],
          ['quizzes', '❓ Quizzes', suma('quizzes')],
          ['wizards', '🧭 Wizards (se clonan)', suma('wizards')],
        ].map(([v, t, n]) => '<div class="col">' + casilla('partes[]', v, t, '(' + n + ')', n === 0) + '</div>').join('');
        $('clonarPartesEventoLista').innerHTML =
          casilla('partes[]', 'kit', '📣 Kit promotor', '(' + (+d.kit) + ' elementos)', !+d.kit)
          + casilla('partes[]', 'regalo', '🎁 Configuración de regalo', '', !+d.regalo)
          + casilla('partes[]', 'landing', '🌐 Landing page', d.landing ? '(' + esc(d.landing) + ')' : '(no tiene)', !d.landing);
        sincronizarTodas();
        $('clonarEventoCargando').hidden = true;
        $('clonarEventoContenido').hidden = false;
        enviar.disabled = false;
      })
      .catch(err => {
        $('clonarEventoCargando').textContent = 'No se pudo cargar el contenido del evento (' + err.message + '). Cierra la ventana e inténtalo de nuevo.';
      });
  });
})();
</script>
<?php include __DIR__ . '/_footer.php'; ?>

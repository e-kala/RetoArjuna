<?php
require_once __DIR__ . '/_compartir.php';
require_once __DIR__ . '/../backend/ofertas.php';
require_once __DIR__ . '/../backend/contenido_likes.php';
$usuarioCatalogo = current_user();
$usuarioIdCatalogo = (int) ($usuarioCatalogo['id'] ?? 0);

// total_lecciones/completadas por tarjeta — para decidir "Comenzar a
// estudiar" (0% o sin acceso todavía) vs "Seguir estudiando" (ya avanzó
// algo), mismo patrón de subquery correlacionada que ya usa
// eventos_catalogo.php/mis_cursos.php. usuario_id=0 (sin sesión) no
// matchea ninguna fila de `progreso`, así que $porcentaje sale null.
$stmtCursosCatalogo = $conn->prepare(
    "SELECT id, titulo, slug, descripcion, precio, imagen_portada, gratuito, incluido_membresia, descuento_miembro_pct, created_at, 'curso' AS origen,
            (SELECT COUNT(*) FROM lecciones WHERE curso_id = cursos.id AND estado_publicacion = 'publicado') AS total_lecciones,
            (SELECT COUNT(*) FROM progreso WHERE curso_id = cursos.id AND usuario_id = ? AND completado = 1) AS lecciones_completadas,
            (SELECT COUNT(*) FROM progreso WHERE curso_id = cursos.id AND usuario_id = ?) AS registros_progreso
     FROM cursos WHERE activo = 1"
);
$stmtCursosCatalogo->bind_param('ii', $usuarioIdCatalogo, $usuarioIdCatalogo);
$stmtCursosCatalogo->execute();
$cursos = $stmtCursosCatalogo->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtCursosCatalogo->close();

// Un evento ya pasado con grabación puede marcarse "también mostrar en el
// catálogo de Cursos" (panel/admin/contenido_form.php) — se consume igual
// que un curso, bajo demanda. Sigue viviendo en `eventos`: no se copia nada,
// solo se lista aquí y el botón "Ver curso" enlaza a su propia página de
// evento (?action=evento, no ?action=curso). solo_miembros se excluye —
// mismo criterio que el resto del sitio (H02): contenido exclusivo de
// membresía nunca es el anzuelo público de un catálogo.
$stmtEventosComoCursos = $conn->prepare(
    "SELECT id, titulo, slug, descripcion, precio, imagen_portada, gratuito, incluido_membresia, descuento_miembro_pct, created_at, 'evento' AS origen,
            (SELECT COUNT(*) FROM lecciones WHERE evento_id = eventos.id AND estado_publicacion = 'publicado') AS total_lecciones,
            (SELECT COUNT(*) FROM progreso WHERE evento_id = eventos.id AND usuario_id = ? AND completado = 1) AS lecciones_completadas,
            (SELECT COUNT(*) FROM progreso WHERE evento_id = eventos.id AND usuario_id = ?) AS registros_progreso
     FROM eventos WHERE activo = 1 AND mostrar_en_cursos = 1 AND solo_miembros = 0
       AND video_grabado_url IS NOT NULL AND video_grabado_url <> '' AND fecha_inicio < NOW()"
);
$stmtEventosComoCursos->bind_param('ii', $usuarioIdCatalogo, $usuarioIdCatalogo);
$stmtEventosComoCursos->execute();
$eventosComoCursos = $stmtEventosComoCursos->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtEventosComoCursos->close();

$cursos = array_merge($cursos, $eventosComoCursos);
usort($cursos, fn($a, $b) => [(int) $b['gratuito'], $b['created_at']] <=> [(int) $a['gratuito'], $a['created_at']]);

// Me gusta agregados por producto: cuenta usuarios distintos que dieron like
// al curso/evento en sí O a cualquiera de sus lecciones (ver
// contenido_likes_totales_catalogo) — un mismo usuario con like al producto
// Y a una de sus lecciones cuenta una sola vez. Una sola query por origen
// (curso/evento) para todo el catálogo, no una por tarjeta.
$idsCursosLikes = array_column(array_filter($cursos, fn($c) => $c['origen'] === 'curso'), 'id');
$idsEventosLikes = array_column(array_filter($cursos, fn($c) => $c['origen'] === 'evento'), 'id');
$likesCursos = contenido_likes_totales_catalogo($conn, 'curso', $idsCursosLikes);
$likesEventos = contenido_likes_totales_catalogo($conn, 'evento', $idsEventosLikes);

$esMiembroCatalogo = $usuarioCatalogo && usuario_tiene_membresia_activa($usuarioCatalogo['id']);
?>
<section class="pf-course-catalog">
  <header class="pf-course-catalog-hero">
    <div class="pf-container">
      <span class="pf-eyebrow">Aprendizaje a tu ritmo</span>
      <h1>Cursos para llevar la práctica a tu vida</h1>
      <p>Explora contenidos claros y aplicables. Comienza desde donde estás y avanza a tu propio ritmo.</p>
    </div>
  </header>
  <div class="pf-container pf-course-catalog-content">
    <div class="pf-course-catalog-toolbar">
      <div>
        <h2>Explora los cursos</h2>
        <p><?= count($cursos) ?> <?= count($cursos) === 1 ? 'contenido disponible' : 'contenidos disponibles' ?></p>
      </div>
      <div class="pf-course-search">
        <?php $buscadorId='buscarCursos'; $buscadorPlaceholder='Buscar por título o descripción…'; include __DIR__.'/_catalogo_buscador.php'; ?>
      </div>
    </div>
    <div class="pf-course-grid">
      <?php foreach ($cursos as $curso): ?>
        <?php
        $tieneAccesoDirectoCurso = $usuarioCatalogo && ($curso['origen'] === 'curso'
            ? usuario_tiene_acceso_curso($usuarioCatalogo['id'], (int) $curso['id'])
            : usuario_esta_inscrito_evento($usuarioCatalogo['id'], (int) $curso['id']));
        // Acceso por membresía: el producto en sí está incluido Y el usuario
        // es miembro ahora — igual criterio que curso_detalle.php
        // ($incluidoPorMembresia). Se evalúa aparte de la inscripción/compra
        // real porque evento_inscripciones no guarda de dónde vino el
        // acceso (compra vs. gratis-por-membresía) — la pregunta correcta
        // no es "cómo llegó esta fila" sino "¿este producto es de los que
        // la membresía incluye, para un miembro actual?".
        $ofertaCurso = resolver_oferta($conn, $curso['origen'], [
            'id' => (int) $curso['id'], 'precio' => (float) $curso['precio'],
            'gratuito' => (bool) $curso['gratuito'], 'incluido_membresia' => (bool) $curso['incluido_membresia'],
            'solo_miembros' => false, 'descuento_miembro_pct' => $curso['descuento_miembro_pct'],
            'ya_tiene_acceso' => (bool) $tieneAccesoDirectoCurso,
        ], $usuarioCatalogo);
        $accesoPorMembresiaCurso = $ofertaCurso['estado'] === 'incluido_membresia';
        $tieneAccesoCurso = $tieneAccesoDirectoCurso || $accesoPorMembresiaCurso;
        $totalLeccionesCurso = (int) ($curso['total_lecciones'] ?? 0);
        $tieneProgresoCurso = (int) ($curso['registros_progreso'] ?? 0) > 0;
        // ?ver=1 salta la landing comercial (si el curso/evento tiene una
        // vinculada) — quien ya tiene acceso va directo al contenido, mismo
        // criterio que el botón "Enlace directo" del admin.
        $hrefCurso = '?action=' . ($curso['origen'] === 'curso' ? 'curso' : 'evento') . '&amp;slug=' . urlencode($curso['slug']) . ($tieneAccesoCurso ? '&amp;ver=1' : '');
        $labelCtaCurso = $tieneAccesoCurso
            ? ($curso['origen'] === 'evento'
                ? ($tieneProgresoCurso ? 'Seguir viendo' : 'Comenzar a ver')
                : ($tieneProgresoCurso ? 'Seguir estudiando' : 'Comenzar a estudiar'))
            : ($curso['origen'] === 'evento' ? 'Saber más de las grabaciones y los materiales' : 'Saber más del curso');
        $esPromoCurso = $ofertaCurso['estado'] === 'oferta' && in_array($ofertaCurso['oferta_modalidad'], ['promocion', 'preventa'], true);
        $esDescuentoMiembroCurso = $ofertaCurso['estado'] === 'oferta'
            && in_array($ofertaCurso['oferta_tipo'], ['descuento_miembro', 'combinado'], true);
        $descripcionCursoTexto = trim(html_entity_decode(
            strip_tags((string) $curso['descripcion']),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        ));
        $totalLikesCurso = ($curso['origen'] === 'curso' ? $likesCursos : $likesEventos)[(int) $curso['id']] ?? 0;
        ?>
        <article class="pf-course-card-wrap pf-item-buscable" data-busqueda="<?=htmlspecialchars($curso['titulo'].' '.$descripcionCursoTexto,ENT_QUOTES)?>">
          <div class="pf-course-card pf-card-clicable" data-href="<?= $hrefCurso ?>">
            <div class="pf-course-card-media position-relative">
              <img src="<?= htmlspecialchars($curso['imagen_portada'] ?: BASE_URL . '/../banner.png') ?>" alt="Portada de <?= htmlspecialchars($curso['titulo']) ?>">
              <?php pf_compartir_boton(pf_compartir_ruta($conn, $curso['origen'], (string) $curso['slug'], (int) $curso['id']), (string) $curso['titulo'], (string) $curso['slug'], 'icono', 'position-absolute top-0 end-0 m-2 pf-compartir-tarjeta'); ?>
              <span class="pf-course-card-kind"><i class="bi <?= $curso['origen'] === 'evento' ? 'bi-play-circle' : 'bi-journal-bookmark' ?>"></i> <?= $curso['origen'] === 'evento' ? 'Grabación' : 'Curso' ?></span>
            </div>
            <div class="pf-course-card-body">
              <div class="pf-course-card-badges">
                <?php if ($tieneAccesoDirectoCurso): ?>
                  <span class="badge rounded-pill pf-badge-acceso">✔ Ya tienes acceso</span>
                <?php elseif ($accesoPorMembresiaCurso): ?>
                  <span class="badge rounded-pill pf-badge-incluido d-inline-flex align-items-center gap-1"><img src="<?= htmlspecialchars(BASE_URL) ?>/img/logo-membresia-camino-arjuna-icono.png" class="pf-icono-membresia" alt=""> Incluido con tu membresía</span>
                <?php elseif ((int) $curso['gratuito'] === 1): ?>
                  <span class="badge rounded-pill pf-badge-gratis">Gratuito</span>
                <?php elseif ($esPromoCurso): ?>
                  <span class="badge rounded-pill <?= $ofertaCurso['oferta_modalidad'] === 'preventa' ? 'pf-badge-preventa' : 'pf-badge-promocion' ?>"><?= $ofertaCurso['oferta_modalidad'] === 'preventa' ? 'Preventa' : '🏷️ Promoción' ?> · <?= htmlspecialchars((string) $ofertaCurso['oferta_nombre']) ?></span>
                <?php elseif ($esDescuentoMiembroCurso): ?>
                  <span class="badge rounded-pill pf-badge-precio-miembro d-inline-flex align-items-center gap-1"><img src="<?= htmlspecialchars(BASE_URL) ?>/img/logo-membresia-camino-arjuna-icono.png" class="pf-icono-membresia" alt=""> Precio especial con membresía</span>
                <?php elseif ((int) $curso['incluido_membresia'] === 1): ?>
                  <span class="badge rounded-pill pf-badge-incluido d-inline-flex align-items-center gap-1"><img src="<?= htmlspecialchars(BASE_URL) ?>/img/logo-membresia-camino-arjuna-icono.png" class="pf-icono-membresia" alt=""> Incluido con Membresía</span>
                <?php endif; ?>
                <?php if ($usuarioCatalogo && !$esMiembroCatalogo && (float) ($curso['descuento_miembro_pct'] ?? 0) > 0): ?>
                  <span class="badge rounded-pill pf-badge-descuento-miembro d-inline-flex align-items-center gap-1"><img src="<?= htmlspecialchars(BASE_URL) ?>/img/logo-membresia-camino-arjuna-icono.png" class="pf-icono-membresia" alt=""> Descuento con membresía <?= number_format((float) $curso['descuento_miembro_pct'], 0) ?>%</span>
                <?php endif; ?>
              </div>
              <h3><?= htmlspecialchars($curso['titulo']) ?></h3>
              <p class="pf-course-card-description"><?= htmlspecialchars(mb_strimwidth($descripcionCursoTexto, 0, 155, '…')) ?></p>
              <div class="pf-course-card-footer">
                <span class="pf-course-card-lessons d-inline-flex align-items-center gap-2">
                  <?= $totalLeccionesCurso > 0 ? '<i class="bi bi-collection-play"></i> ' . $totalLeccionesCurso . ' ' . ($totalLeccionesCurso === 1 ? 'lección' : 'lecciones') : '' ?>
                  <span class="pf-catalog-likes" aria-label="<?= $totalLikesCurso ?> <?= $totalLikesCurso === 1 ? 'persona indicó' : 'personas indicaron' ?> que les gusta">
                    <i class="bi bi-heart-fill" aria-hidden="true"></i> <?= $totalLikesCurso ?>
                  </span>
                </span>
                <a href="<?= $hrefCurso ?>"><?= htmlspecialchars($labelCtaCurso) ?> <span aria-hidden="true">→</span></a>
              </div>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
      <?php if (!$cursos): ?>
        <p class="text-muted text-center">Aún no hay cursos publicados.</p>
      <?php endif; ?>
    </div>
  </div>
</section>

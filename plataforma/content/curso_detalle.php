<?php
require_once __DIR__ . '/../backend/ofertas.php';
require_once __DIR__ . '/../backend/certificados.php';
require_once __DIR__ . '/_contenido_like.php';
require_once __DIR__ . '/_compartir.php';
certificados_asegurar_configuracion($conn);
$slug = $_GET['slug'] ?? '';
// Sin filtrar por activo aquí — un admin necesita poder ver un curso oculto
// (ver el guard de abajo, justo después de saber si es admin). Filtrar
// activo=1 directo en el SELECT nunca deja llegar la fila para nadie, ni
// siquiera para decidir si el usuario actual es admin.
$stmt = $conn->prepare('SELECT * FROM cursos WHERE slug = ? LIMIT 1');
$stmt->bind_param('s', $slug);
$stmt->execute();
$curso = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$curso) {
    echo '<div class="container" style="margin-top:143px;"><p>Curso no encontrado.</p></div>';
    return;
}

$cursoId = (int) $curso['id'];
$usuario = current_user();
// Un borrador nunca se muestra a un alumno (todavía se está editando) —
// un admin sí los ve, marcados aparte, para poder encontrarlos y terminarlos.
$esAdminCurso = $usuario && $usuario['rol'] === 'admin';

// Un curso oculto (activo=0) es igual de invisible que "no existe" para
// cualquiera que no sea admin — un admin sí lo ve, con un aviso, para poder
// revisarlo/editarlo sin tener que reactivarlo primero.
if ((int) $curso['activo'] !== 1 && !$esAdminCurso) {
    echo '<div class="container" style="margin-top:143px;"><p>Curso no encontrado.</p></div>';
    return;
}
$stmt = $conn->prepare($esAdminCurso
    ? 'SELECT * FROM lecciones WHERE curso_id = ? ORDER BY orden'
    : 'SELECT * FROM lecciones WHERE curso_id = ? AND estado_publicacion = "publicado" ORDER BY orden');
$stmt->bind_param('i', $cursoId);
$stmt->execute();
$lecciones = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$tieneAcceso = $usuario ? usuario_tiene_acceso_curso($usuario['id'], $cursoId) : false;
$esMiembro = $usuario ? usuario_tiene_membresia_activa($usuario['id']) : false;
$incluidoPorMembresia = $esMiembro && (int) $curso['incluido_membresia'] === 1;

// Motor de ofertas (checklist.txt OF01-OF10) — única fuente de verdad de
// precio/badge/CTA, la misma que usa checkout.php.
$codigoCupon = $_GET['cupon'] ?? ($_SESSION['cupon_pendiente'] ?? null);
$ofertaItem = [
    'id' => $cursoId,
    'precio' => (float) $curso['precio'],
    'gratuito' => (bool) $curso['gratuito'],
    'incluido_membresia' => (bool) $curso['incluido_membresia'],
    'solo_miembros' => false,
    'descuento_miembro_pct' => $curso['descuento_miembro_pct'] !== null ? (float) $curso['descuento_miembro_pct'] : null,
    'ya_tiene_acceso' => $tieneAcceso,
];
$oferta = resolver_oferta($conn, 'curso', $ofertaItem, $usuario, $codigoCupon);

// Flujo de venta (landing comercial enlazada, ver panel/admin/
// contenido_form.php): quien NO tiene acceso todavía se manda a la landing
// en vez de ver esta página de venta genérica — quien ya tiene acceso
// (comprado o incluido por membresía) sigue entrando aquí normal, nunca a
// la landing. Un admin tampoco se redirige, para poder revisar/editar el
// curso sin estorbos. Tampoco se redirige si ?auto=1 (ver más abajo,
// "Auto-inscripción al volver de crear cuenta/login"): ese parámetro es la
// señal explícita de "vengo de dar clic en Inscribirme/Comprar y ya me
// autentiqué, completa la acción" — sin esta excepción, cualquier curso con
// landing vinculada rebotaba de vuelta a la landing en ese momento exacto y
// el auto-checkout nunca se alcanzaba a ejecutar. Tampoco con ?ver=1 —
// enlace directo deliberado para ver el contenido/dispositivo de consumo
// sin pasar por la landing de venta (ej. el cliente revisando cómo se ve
// antes de aprobar la landing, o compartiendo el detalle real en vez del
// discurso de ventas) — ver panel/admin/cursos.php, botón "Enlace directo".
// Tampoco si un cupón/promoción ya lo deja en $0 (ver evento_detalle.php).
if (!$esAdminCurso && $curso['landing_page_id'] && !in_array($oferta['estado'], ['acceso', 'incluido_membresia'], true)
    && empty($oferta['acceso_gratis_automatico'])
    && !($usuario && ($_GET['auto'] ?? '') === '1') && ($_GET['ver'] ?? '') !== '1') {
    $stmtLanding = $conn->prepare('SELECT slug FROM landing_pages WHERE id = ? AND activo = 1');
    $stmtLanding->bind_param('i', $curso['landing_page_id']);
    $stmtLanding->execute();
    $landingVinculada = $stmtLanding->get_result()->fetch_assoc();
    $stmtLanding->close();
    if ($landingVinculada) {
        header('Location: ' . BASE_URL . '/index.php?action=landing&slug=' . urlencode($landingVinculada['slug']) . pf_utm_actuales());
        exit;
    }
}

$volverActual = urlencode((string) ($_SERVER['REQUEST_URI'] ?? ''));
// Mismo valor que $volverActual, pero con &auto=1 — ahorra el clic extra en
// "Comprar"/"Inscribirme" al regresar de crear cuenta o iniciar sesión (ver
// más abajo, "Auto-inscripción al volver de crear cuenta/login").
$volverActualConAuto = urlencode((string) ($_SERVER['REQUEST_URI'] ?? '') . (str_contains((string) ($_SERVER['REQUEST_URI'] ?? ''), '?') ? '&' : '?') . 'auto=1');

// Auto-inscripción al volver de crear cuenta/login: si el clic que trajo
// aquí era explícitamente para inscribirse (?auto=1, ver el link de abajo),
// ya no hace falta un segundo clic en "Comprar"/"Inscribirme" — si es de
// pago, se manda directo a checkout.php antes de imprimir nada; si es
// gratis/incluido en membresía, el botón se auto-dispara más abajo por JS
// (necesita la petición AJAX con CSRF, no puede ser un header() plano).
$quiereAutoInscribirse = $usuario && $oferta['estado'] !== 'acceso' && ($_GET['auto'] ?? '') === '1';
$puedeAccederGratisCurso = $oferta['estado'] === 'gratuito' || $oferta['estado'] === 'incluido_membresia' || $oferta['acceso_gratis_automatico'];
if ($quiereAutoInscribirse && !$puedeAccederGratisCurso) {
    header('Location: backend/pagos/checkout.php?curso_id=' . $cursoId . ($codigoCupon ? '&cupon=' . urlencode($codigoCupon) : ''));
    exit;
}

$completadas = [];
$ultimoAvanceCurso = null;
if ($usuario) {
    verificar_y_emitir_certificado((int) $usuario['id'], $cursoId);
    $stmt = $conn->prepare('SELECT leccion_id FROM progreso WHERE usuario_id = ? AND curso_id = ? AND completado = 1');
    $stmt->bind_param('ii', $usuario['id'], $cursoId);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $completadas[(int) $row['leccion_id']] = true;
    }
    $stmt->close();
    $stmt = $conn->prepare(
        'SELECT p.leccion_id, p.completado
         FROM progreso p
         JOIN lecciones l ON l.id = p.leccion_id
         WHERE p.usuario_id = ? AND p.curso_id = ? AND l.estado_publicacion = "publicado"
         ORDER BY p.ultimo_acceso DESC LIMIT 1'
    );
    $stmt->bind_param('ii', $usuario['id'], $cursoId);
    $stmt->execute();
    $ultimoAvanceCurso = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
}
$cursoTieneAvance = $ultimoAvanceCurso !== null;
$totalLeccionesCurso = count($lecciones);
$leccionesCompletadasCantidad = count(array_filter(
    $lecciones,
    static fn(array $leccionCurso): bool => isset($completadas[(int) $leccionCurso['id']])
));
$porcentaje = $totalLeccionesCurso > 0
    ? min(100, (int) round($leccionesCompletadasCantidad / $totalLeccionesCurso * 100))
    : 0;
$tipoBienvenidaCurso = (string) ($_GET['bienvenida'] ?? '');
$mostrarBienvenida = $tieneAcceso && in_array($tipoBienvenidaCurso, ['1', 'gratis'], true);
$bienvenidaCursoGratis = $tipoBienvenidaCurso === 'gratis';
$primeraLeccion = $lecciones[0] ?? null;
// "Continuar curso": la primera lección aún no marcada como completada — si
// ya se completaron todas, no hay a dónde "continuar" más que repasar desde
// el principio, así que cae de vuelta a $primeraLeccion.
$siguienteLeccionCurso = $primeraLeccion;
foreach ($lecciones as $leccionCurso) {
    if (!isset($completadas[(int) $leccionCurso['id']])) {
        $siguienteLeccionCurso = $leccionCurso;
        break;
    }
}
// Si la última lección visitada sigue incompleta (por ejemplo, dejó un
// audio a la mitad), se retoma esa misma lección. Si ya la completó, se
// conserva la primera pendiente calculada arriba.
if ($ultimoAvanceCurso && (int) $ultimoAvanceCurso['completado'] !== 1) {
    foreach ($lecciones as $leccionCurso) {
        if ((int) $leccionCurso['id'] === (int) $ultimoAvanceCurso['leccion_id']) {
            $siguienteLeccionCurso = $leccionCurso;
            break;
        }
    }
}
$siguienteLeccionNumero = null;
if ($siguienteLeccionCurso) {
    foreach ($lecciones as $indiceLeccion => $leccionCurso) {
        if ((int) $leccionCurso['id'] === (int) $siguienteLeccionCurso['id']) {
            $siguienteLeccionNumero = $indiceLeccion + 1;
            break;
        }
    }
}

$resumenCalificacion = calificacion_resumen($cursoId, null);
$puedeCalificar = $usuario && usuario_puede_calificar_curso($usuario['id'], $cursoId);
$miCalificacion = $usuario ? obtener_calificacion_usuario($usuario['id'], $cursoId, null) : null;

// Prestaciones y regalos (checklist "Representar posibilidad de regalar") —
// solo quien ya tiene acceso puede regalarlo, y solo si el admin configuró
// el permiso para este curso (regalo_configuracion). "Regalar descuento" y
// "Regalar acceso" son independientes: $regaloOpciones trae una entrada por
// cada tipo de descuento activo, más "acceso" si aplica, para que el
// estudiante elija cuál usar al generar su enlace. El estado de cada opción
// siempre se lee fresco de `regalos`, nunca se recalcula aparte.
$regaloConfig = $tieneAcceso ? regalo_configuracion_publica($cursoId, null) : null;
$regaloOpciones = $regaloConfig && $usuario ? regalo_opciones_usuario($regaloConfig, $usuario['id']) : [];
$regaloMisEnlaces = $regaloConfig && $usuario ? regalos_generados_por($usuario['id'], $regaloConfig['id']) : [];

// Pestaña "Preguntas y respuestas": muestra las respuestas del tema "ancla"
// propio de este curso (ver foro_crear_tema_ancla()/foro_tema_ancla_de() en
// foro_helpers.php — un solo tema aislado, nunca la mezcla de todos los
// temas históricos que comparten curso_id). Sin lección específica aquí (ver
// leccion.php para la variante acotada a una lección).
require_once __DIR__ . '/../foro/backend/foro_helpers.php';
$temaExistenteId = foro_tema_ancla_de($cursoId, null, null, $curso['foro_url']);
$respuestasCurso = $temaExistenteId ? foro_respuestas_de($temaExistenteId) : [];
?>
<main class="pf-course-lobby">
<div class="container">
  <?php $pfTipoRuta='curso'; $pfContenidoRutaId=$cursoId; $pfUsuarioRuta=$usuario; include __DIR__.'/_ruta_contexto.php'; ?>
  <a href="?action=cursos" class="pf-course-lobby-back"><i class="bi bi-arrow-left"></i> Todos los cursos</a>

  <?php if ((int) $curso['activo'] !== 1): ?>
    <div class="alert alert-warning">Estás viendo este curso como oculto — no aparece en el catálogo ni pueden verlo los alumnos.</div>
  <?php endif; ?>

  <?php if ($mostrarBienvenida): ?>
    <div class="pf-course-welcome" role="status">
      <i class="bi bi-check-circle-fill"></i>
      <div><strong>¡Ya tienes acceso!</strong><span><?= $bienvenidaCursoGratis ? 'Tu inscripción fue completada.' : 'Tu compra fue confirmada.' ?> Puedes comenzar desde el siguiente paso.</span></div>
    </div>
    <script>
      $(function () {
        $.notify(<?= json_encode($bienvenidaCursoGratis
          ? '¡Listo! Tu inscripción fue completada y ya tienes acceso a este curso.'
          : '¡Listo! Tu pago fue confirmado y ya tienes acceso a este curso.', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>, { className: 'success', position: 'top right', autoHideDelay: 4000 });
      });
    </script>
  <?php endif; ?>

  <section class="pf-course-lobby-hero">
    <div class="pf-course-lobby-cover">
      <img src="<?= htmlspecialchars($curso['imagen_portada'] ?: BASE_URL . '/../banner.png') ?>" alt="Portada de <?= htmlspecialchars($curso['titulo']) ?>">
      <span class="pf-course-cover-label"><i class="bi bi-mortarboard"></i> Curso</span>
    </div>
    <div class="pf-course-lobby-summary">
      <div class="pf-course-lobby-heading">
        <div>
          <p class="pf-course-eyebrow"><?= $tieneAcceso ? 'Tu espacio de aprendizaje' : 'Academia Arjuna' ?></p>
          <h1><?= htmlspecialchars($curso['titulo']) ?></h1>
        </div>
        <div class="pf-course-heading-actions">
          <?php pf_contenido_like_boton($conn, 'curso', $cursoId, $usuario); ?>
          <?php pf_compartir_boton(pf_compartir_ruta($conn, 'curso', (string) $curso['slug'], $cursoId), (string) $curso['titulo'], (string) $curso['slug']); ?>
          <?php if ($esAdminCurso): ?>
            <a href="panel/admin/contenido_form.php?tipo=curso&id=<?= $cursoId ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-pencil-square"></i> Editar</a>
          <?php endif; ?>
        </div>
      </div>

      <div class="pf-course-badges">
        <span class="badge pf-course-badge-neutral"><?= htmlspecialchars(ucfirst($curso['nivel'])) ?></span>
    <?php if ($oferta['estado'] === 'acceso'): ?>
        <span class="badge bg-success">Ya tienes acceso</span>
    <?php elseif ($oferta['estado'] === 'incluido_membresia'): ?>
      <span class="badge pf-badge-incluido"><img src="<?= htmlspecialchars(BASE_URL) ?>/img/logo-membresia-camino-arjuna-icono.png" class="pf-icono-membresia" alt=""> Incluido en tu membresía</span>
    <?php elseif ($oferta['estado'] === 'gratuito'): ?>
      <span class="badge" style="background:#f7931e;">Gratuito</span>
    <?php elseif ($oferta['estado'] === 'oferta'): ?>
      <span class="badge text-decoration-line-through bg-secondary">$<?= number_format($oferta['precio_regular'], 2) ?></span>
      <span class="badge" style="background:#f7931e;"><?= $oferta['precio_final'] > 0 ? '$' . number_format($oferta['precio_final'], 2) . ' MXN' : 'Gratis' ?></span>
      <?php if (in_array($oferta['oferta_tipo'], ['descuento_miembro', 'combinado'], true)): ?>
        <span class="badge pf-badge-precio-miembro"><img src="<?= htmlspecialchars(BASE_URL) ?>/img/logo-membresia-camino-arjuna-icono.png" class="pf-icono-membresia" alt=""> Precio especial con membresía</span>
      <?php else: ?>
        <span class="badge bg-secondary"><?= htmlspecialchars((string) $oferta['oferta_nombre']) ?></span>
      <?php endif; ?>
    <?php else: ?>
      <span class="badge" style="background:#f7931e;">$<?= number_format((float) $curso['precio'], 2) ?> MXN</span>
      <?php if ($usuario && (int) $curso['incluido_membresia'] === 1): ?>
        <span class="badge pf-badge-incluido"><img src="<?= htmlspecialchars(BASE_URL) ?>/img/logo-membresia-camino-arjuna-icono.png" class="pf-icono-membresia" alt=""> Incluido con membresía</span>
      <?php endif; ?>
    <?php endif; ?>
    <?php if ($usuario && !$esMiembro && (float) ($curso['descuento_miembro_pct'] ?? 0) > 0): ?>
      <span class="badge pf-badge-descuento-miembro"><img src="<?= htmlspecialchars(BASE_URL) ?>/img/logo-membresia-camino-arjuna-icono.png" class="pf-icono-membresia" alt=""> Descuento con membresía <?= number_format((float) $curso['descuento_miembro_pct'], 0) ?>%</span>
    <?php endif; ?>
      </div>

      <div class="pf-course-facts" aria-label="Información del curso">
        <span><i class="bi bi-collection-play"></i><strong><?= $totalLeccionesCurso ?></strong> lección<?= $totalLeccionesCurso === 1 ? '' : 'es' ?></span>
        <?php if ((float) ($curso['duracion_horas'] ?? 0) > 0): ?>
          <span><i class="bi bi-clock"></i><strong><?= number_format((float) $curso['duracion_horas'], 1) ?></strong> h estimadas</span>
        <?php endif; ?>
        <?php if ($resumenCalificacion['total'] > 0): ?>
          <span><i class="bi bi-star-fill"></i><strong><?= $resumenCalificacion['promedio'] ?></strong> · <?= $resumenCalificacion['total'] ?> opinión<?= $resumenCalificacion['total'] === 1 ? '' : 'es' ?></span>
        <?php endif; ?>
      </div>

      <?php if ($tieneAcceso): ?>
        <div class="pf-course-progress-card">
          <div class="pf-course-progress-top">
            <div>
              <span>Tu avance</span>
              <strong><?= $leccionesCompletadasCantidad ?> de <?= $totalLeccionesCurso ?> lecciones</strong>
            </div>
            <strong class="pf-course-progress-percent"><?= $porcentaje ?>%</strong>
          </div>
          <div class="progress" role="progressbar" aria-label="Avance del curso" aria-valuenow="<?= $porcentaje ?>" aria-valuemin="0" aria-valuemax="100">
            <div class="progress-bar" style="width:<?= $porcentaje ?>%"></div>
          </div>
          <?php if ($siguienteLeccionCurso): ?>
            <div class="pf-course-next-step">
              <div>
                <span><?= $porcentaje >= 100 ? 'Puedes volver a repasar' : ($cursoTieneAvance ? 'Continúa donde te quedaste' : 'Tu primer paso') ?></span>
                <strong><?= $siguienteLeccionNumero ? 'Lección ' . $siguienteLeccionNumero . ': ' : '' ?><?= htmlspecialchars($siguienteLeccionCurso['titulo']) ?></strong>
              </div>
              <a href="?action=leccion&id=<?= (int) $siguienteLeccionCurso['id'] ?>" class="btn pf-course-primary-cta"><?= $porcentaje >= 100 ? 'Repasar curso' : ($cursoTieneAvance ? 'Continuar' : 'Comenzar') ?> <i class="bi bi-arrow-right"></i></a>
            </div>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <div class="pf-course-access-card">
          <?php if (!$usuario): ?>
            <p>Crea tu Cuenta Arjuna para guardar tu avance y acceder al contenido completo.</p>
            <a href="?action=registro&volver=<?= $volverActualConAuto ?><?= $codigoCupon ? '&cupon=' . urlencode($codigoCupon) : '' ?>" class="btn pf-course-primary-cta">Obtener acceso completo <i class="bi bi-arrow-right"></i></a>
          <?php elseif ($oferta['estado'] === 'gratuito' || $oferta['acceso_gratis_automatico']): ?>
            <p>Este curso está disponible sin costo. Inscríbete para guardar tu progreso.</p>
            <button id="btnInscribirseCurso" class="btn pf-course-primary-cta">Inscribirme gratis</button>
            <div id="inscribirCursoMsg" class="form-text mt-2"></div>
          <?php elseif ($oferta['estado'] === 'incluido_membresia'): ?>
            <p>Tu membresía incluye acceso completo a este curso.</p>
            <button id="btnInscribirseCurso" class="btn pf-course-primary-cta">Acceder con mi membresía <i class="bi bi-arrow-right"></i></button>
            <div id="inscribirCursoMsg" class="form-text mt-2"></div>
          <?php else: ?>
            <p>Obtén acceso a todas las lecciones y conserva tu avance.</p>
            <a href="backend/pagos/checkout.php?curso_id=<?= $cursoId ?><?= $codigoCupon ? '&cupon=' . urlencode($codigoCupon) : '' ?>" class="btn pf-course-primary-cta">Obtener acceso completo <i class="bi bi-arrow-right"></i></a>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <?php if ($totalLeccionesCurso > 0): ?>
        <button type="button" class="btn pf-course-outline-cta pf-detalle-toggle-sidebar" id="btnToggleTemario" aria-expanded="true" aria-controls="temarioSidebar">
          <i class="bi bi-list-ol"></i> Ver las <?= $totalLeccionesCurso ?> lecciones
        </button>
      <?php else: ?>
        <span class="pf-course-content-pending"><i class="bi bi-hourglass-split"></i> Contenido en preparación</span>
      <?php endif; ?>
    </div>
  </section>

  <div class="pf-detalle-grid">
    <div class="pf-detalle-main">
      <section class="pf-course-main-card">
      <ul class="nav nav-tabs pf-detalle-tabs">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-descripcion" type="button"><i class="bi bi-info-circle"></i> Acerca del curso</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-preguntas" type="button"><i class="bi bi-chat-dots"></i> Preguntas <?php if ($respuestasCurso): ?><span class="badge bg-secondary"><?= count($respuestasCurso) ?></span><?php endif; ?></button></li>
      </ul>
      <div class="tab-content pf-course-tab-content">
        <div class="tab-pane fade show active" id="tab-descripcion">
          <?php if (trim(strip_tags((string) $curso['descripcion'])) !== ''): ?>
            <div class="pf-contenido-html"><?= (string) $curso['descripcion'] ?></div>
          <?php else: ?>
            <p class="text-muted mb-0">La información introductoria de este curso estará disponible pronto.</p>
          <?php endif; ?>
        </div>
        <div class="tab-pane fade" id="tab-preguntas">
          <?php
          $respuestasPregyresp = $respuestasCurso;
          $temaExistenteIdPregyresp = $temaExistenteId;
          $verForoUrlPregyresp = 'foro/curso.php?curso_id=' . $cursoId;
          require __DIR__ . '/_preguntas_respuestas.php';
          ?>
        </div>
      </div>
      </section>

      <?php if ($tieneAcceso): ?>
        <a href="<?= $curso['foro_url'] ? htmlspecialchars(navbar_href($curso['foro_url'], '../')) : 'foro/curso.php?curso_id=' . $cursoId ?>" class="btn btn-outline-secondary btn-sm mb-3 mt-2"><i class="bi bi-chat-square-text"></i> Discutir este curso en el foro</a>
      <?php endif; ?>

  <?php if ($regaloConfig && $regaloOpciones): ?>
    <div class="card p-3 mb-3" style="max-width:480px;background:#fff8ec;border-color:#f7931e;">
      <h2 class="h6 mb-2">🎁 Regalar este curso</h2>
      <?php $hayOpcionDisponible = false; ?>
      <?php foreach ($regaloOpciones as $op): ?>
        <?php $hayOpcionDisponible = $hayOpcionDisponible || $op['estado']['puede_generar']; ?>
        <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
          <span class="small"><?= $op['tipo'] === 'acceso' ? 'Acceso completo' : ((float) $op['descuento_pct']) . '% de descuento' ?> — <?= (int) $op['estado']['disponibles'] ?> disponible<?= (int) $op['estado']['disponibles'] === 1 ? '' : 's' ?></span>
          <?php if ($op['estado']['puede_generar']): ?>
            <button type="button" class="btn btn-sm pf-btn-generar-regalo" data-tipo-descuento-id="<?= (int) ($op['tipo_descuento_id'] ?? 0) ?>" style="background:#f7931e;color:#fff;">Generar enlace</button>
          <?php else: ?>
            <span class="text-muted small"><?= htmlspecialchars($op['estado']['motivo_bloqueo'] ?? 'Ya generaste el máximo de enlaces.') ?></span>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      <div id="generarRegaloMsg" class="form-text mt-1"></div>
      <?php if ($regaloMisEnlaces): ?>
        <ul class="list-group list-group-flush mt-2" id="listaRegalos">
          <?php foreach ($regaloMisEnlaces as $r): ?>
            <?php
            $regaloBadge = match ($r['estado']) {
                'disponible' => '<span class="badge bg-secondary">Disponible</span>',
                'reclamado' => '<span class="badge" style="background:#f7931e;">Reclamado por ' . htmlspecialchars((string) $r['recibe_username']) . '</span>',
                'aceptado' => '<span class="badge bg-success">Aceptado por ' . htmlspecialchars((string) $r['recibe_username']) . '</span>',
                'revocado' => '<span class="badge bg-dark">Revocado</span>',
                default => '',
            };
            ?>
            <li class="list-group-item px-0 py-2 d-flex justify-content-between align-items-center gap-2">
              <span class="small text-muted"><?= $r['tipo_descuento_id'] === null ? 'Acceso completo' : ((float) $r['tipo_descuento_pct']) . '%' ?></span>
              <?php if ($r['estado'] === 'disponible'): ?>
                <button type="button" class="btn btn-sm btn-outline-secondary pf-btn-copiar-regalo" data-enlace="<?= htmlspecialchars(SITE_URL . '/index.php?action=regalo&codigo=' . $r['codigo'], ENT_QUOTES) ?>"><i class="bi bi-clipboard"></i> Copiar enlace</button>
              <?php else: ?>
                <span class="small text-muted">Código <?= htmlspecialchars($r['codigo']) ?></span>
              <?php endif; ?>
              <?= $regaloBadge ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  <?php endif; ?>

      <?php if ($puedeCalificar): ?>
        <div class="card p-3 mb-4 mt-3" style="max-width:480px;">
          <h2 class="h6 mb-2"><?= $miCalificacion ? 'Tu calificación' : '¿Qué te pareció este curso?' ?></h2>
          <div id="calificarEstrellas" data-valor="<?= (int) ($miCalificacion['puntuacion'] ?? 0) ?>">
            <?php for ($i = 1; $i <= 5; $i++): ?>
              <i class="bi <?= $i <= (int) ($miCalificacion['puntuacion'] ?? 0) ? 'bi-star-fill' : 'bi-star' ?> estrella-calificar" data-estrella="<?= $i ?>" style="color:#f7931e;font-size:1.4rem;cursor:pointer;"></i>
            <?php endfor; ?>
          </div>
          <textarea id="calificarComentario" class="form-control mt-2" rows="2" maxlength="500" placeholder="Comentario opcional"><?= htmlspecialchars((string) ($miCalificacion['comentario'] ?? '')) ?></textarea>
          <button id="btnGuardarCalificacion" class="btn btn-sm mt-2" style="background:#f7931e;color:#fff;">Guardar calificación</button>
          <div id="calificarMsg" class="form-text mt-1"></div>
        </div>
      <?php endif; ?>

      <?php if ($tieneAcceso && !empty($curso['whatsapp_grupo_url'])): ?>
        <?php
        // CHK05 — invitación al grupo de WhatsApp del curso: visible de
        // forma permanente mientras el usuario tenga acceso (no solo justo
        // tras confirmar la compra), mismo criterio que evento_detalle.php.
        // whatsapp_grupo_url vacío = este bloque no aparece en ningún lado.
        ?>
        <div class="card p-3 mt-3" style="max-width:480px;background:#fff3e0;border:1px solid #f7931e;">
          <p class="mb-2"><?= htmlspecialchars($curso['whatsapp_grupo_texto'] ?: 'Únete al grupo de WhatsApp de este curso para no perderte nada.') ?></p>
          <a href="<?= htmlspecialchars($curso['whatsapp_grupo_url']) ?>" target="_blank" rel="noopener" class="btn" style="background:#25D366;color:#fff;"><i class="bi bi-whatsapp"></i> Unirme al grupo de WhatsApp</a>
        </div>
      <?php endif; ?>

    </div>

    <aside class="pf-detalle-sidebar" id="temarioSidebar">
      <div class="pf-course-syllabus-header">
        <div>
          <span>Tu recorrido</span>
          <h2>Contenido del curso</h2>
        </div>
        <button type="button" class="btn-close pf-course-syllabus-close" aria-label="Cerrar contenido"></button>
      </div>
      <?php if ($tieneAcceso): ?>
        <div class="pf-course-syllabus-progress"><span><?= $leccionesCompletadasCantidad ?> completadas</span><strong><?= $porcentaje ?>%</strong></div>
      <?php endif; ?>
      <div class="pf-course-syllabus-list">
        <?php foreach ($lecciones as $indiceLeccion => $leccion): ?>
          <?php $desbloqueada = $tieneAcceso || (int) $leccion['vista_previa'] === 1; ?>
          <?php $completada = !empty($completadas[(int) $leccion['id']]); ?>
          <?php $esSiguiente = $siguienteLeccionCurso && (int) $siguienteLeccionCurso['id'] === (int) $leccion['id'] && !$completada; ?>
          <?php if ($desbloqueada): ?>
            <div class="pf-course-lesson<?= $completada ? ' is-complete' : '' ?><?= $esSiguiente ? ' is-next' : '' ?>">
              <a href="?action=leccion&id=<?= (int) $leccion['id'] ?>" class="pf-course-lesson-main">
                <span class="pf-course-lesson-number"><?= $completada ? '<i class="bi bi-check-lg"></i>' : $indiceLeccion + 1 ?></span>
                <span class="pf-course-lesson-copy">
                  <?php if ($esSiguiente): ?><small>Siguiente lección</small><?php endif; ?>
                  <strong><?= htmlspecialchars($leccion['titulo']) ?></strong>
                  <span>
                    <?= $leccion['tipo_contenido'] === 'quiz' ? 'Evaluación' : 'Lección' ?>
                    <?php if ((int) ($leccion['duracion_min'] ?? 0) > 0): ?> · <?= (int) $leccion['duracion_min'] ?> min<?php endif; ?>
                    <?php if (!$tieneAcceso): ?> · Demo gratuita<?php endif; ?>
                  </span>
                </span>
              </a>
              <?php if ($esAdminCurso && $leccion['estado_publicacion'] === 'borrador'): ?><span class="badge bg-secondary">Borrador</span><?php endif; ?>
              <?php if ($tieneAcceso): ?>
                <a href="<?= $leccion['foro_url'] ? htmlspecialchars(navbar_href($leccion['foro_url'], '../')) : 'foro/curso.php?curso_id=' . $cursoId . '&leccion_id=' . (int) $leccion['id'] ?>" class="pf-course-lesson-chat" title="Discutir esta lección en el foro" aria-label="Discutir <?= htmlspecialchars($leccion['titulo']) ?> en el foro">
                  <i class="bi bi-chat-square-text"></i>
                </a>
              <?php endif; ?>
            </div>
          <?php else: ?>
            <span class="pf-course-lesson is-locked">
              <span class="pf-course-lesson-number"><i class="bi bi-lock-fill"></i></span>
              <span class="pf-course-lesson-copy"><strong><?= htmlspecialchars($leccion['titulo']) ?></strong><span>Disponible con acceso completo</span></span>
            </span>
          <?php endif; ?>
        <?php endforeach; ?>
        <?php if (!$lecciones): ?>
          <p class="text-muted small px-2 py-3 mb-0">Este curso todavía no tiene lecciones publicadas.</p>
        <?php endif; ?>
      </div>
    </aside>
  </div>
</div>
</main>

<?php if ($puedeCalificar): ?>
<script>
  (function () {
    const contenedor = document.getElementById('calificarEstrellas');
    const estrellas = contenedor.querySelectorAll('.estrella-calificar');
    function pintar(valor) {
      estrellas.forEach(function (e) {
        e.className = 'bi ' + (Number(e.dataset.estrella) <= valor ? 'bi-star-fill' : 'bi-star') + ' estrella-calificar';
      });
      contenedor.dataset.valor = valor;
    }
    estrellas.forEach(function (e) {
      e.addEventListener('click', function () { pintar(Number(e.dataset.estrella)); });
    });
    document.getElementById('btnGuardarCalificacion').addEventListener('click', async function () {
      const puntuacion = Number(contenedor.dataset.valor);
      const msg = document.getElementById('calificarMsg');
      if (!puntuacion) {
        msg.textContent = 'Elige una calificación de 1 a 5 estrellas.';
        msg.className = 'form-text text-danger mt-1';
        return;
      }
      this.disabled = true;
      const res = await fetch('backend/calificacion_guardar.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
          curso_id: <?= $cursoId ?>,
          puntuacion: puntuacion,
          comentario: document.getElementById('calificarComentario').value,
          csrf_token: <?= json_encode(csrf_token()) ?>,
        }),
      }).catch(function () { return null; });
      this.disabled = false;
      if (!res) {
        msg.textContent = 'No se pudo guardar, intenta de nuevo.';
        msg.className = 'form-text text-danger mt-1';
        return;
      }
      const data = await res.json();
      msg.textContent = data.success ? 'Gracias por tu calificación.' : (data.message || 'No se pudo guardar.');
      msg.className = 'form-text mt-1 ' + (data.success ? 'text-success' : 'text-danger');
    });
  })();
</script>
<?php endif; ?>

<?php if ($regaloConfig && $regaloOpciones): ?>
<script>
  document.querySelectorAll('.pf-btn-generar-regalo').forEach(function (boton) {
    boton.addEventListener('click', async function () {
      this.disabled = true;
      const msg = document.getElementById('generarRegaloMsg');
      const res = await fetch('backend/regalo_generar.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
          curso_id: <?= $cursoId ?>,
          tipo_descuento_id: this.dataset.tipoDescuentoId,
          csrf_token: <?= json_encode(csrf_token()) ?>,
        }),
      }).catch(function () { return null; });
      if (!res) {
        msg.textContent = 'No se pudo generar el enlace, intenta de nuevo.';
        msg.className = 'form-text text-danger mt-1';
        this.disabled = false;
        return;
      }
      const data = await res.json();
      if (data.success) {
        window.location.reload();
      } else {
        msg.textContent = data.message || 'No se pudo generar el enlace.';
        msg.className = 'form-text text-danger mt-1';
        this.disabled = false;
      }
    });
  });
  document.querySelectorAll('.pf-btn-copiar-regalo').forEach(function (boton) {
    boton.addEventListener('click', async function () {
      try {
        await navigator.clipboard.writeText(this.dataset.enlace);
        $.notify('Enlace copiado al portapapeles.', { className: 'success', position: 'top right', autoHideDelay: 2500 });
      } catch (e) {
        $.notify('No se pudo copiar el enlace.', { className: 'error', position: 'top right', autoHideDelay: 3000 });
      }
    });
  });
</script>
<?php endif; ?>

<?php if ($usuario && $oferta['estado'] !== 'acceso' && ($oferta['estado'] === 'gratuito' || $oferta['estado'] === 'incluido_membresia' || $oferta['acceso_gratis_automatico'])): ?>
<script>
  document.getElementById('btnInscribirseCurso').addEventListener('click', async function () {
    this.disabled = true;
    const res = await fetch('backend/curso_inscribir.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({
        curso_id: <?= $cursoId ?>,
        csrf_token: <?= json_encode(csrf_token()) ?>,
        codigo_cupon: <?= json_encode((string) $codigoCupon) ?>,
      }),
    });
    const data = await res.json();
    const msg = document.getElementById('inscribirCursoMsg');
    if (data.success) {
      window.location.href = '?action=curso&slug=<?= urlencode($curso['slug']) ?>&bienvenida=gratis';
    } else {
      msg.textContent = data.message || 'No se pudo completar la inscripción.';
      msg.className = 'form-text text-danger mt-2';
      this.disabled = false;
    }
  });
  <?php if ($quiereAutoInscribirse): ?>
  document.getElementById('btnInscribirseCurso').click();
  <?php endif; ?>
</script>
<?php endif; ?>

<script>
  // El temario se repliega como columna en escritorio. En móvil se abre
  // dentro del flujo y antes de la descripción: conserva contexto, permite
  // hacer scroll por lecciones largas y no depende de alturas de WebView.
  (function () {
    const btn = document.getElementById('btnToggleTemario');
    const grid = document.querySelector('.pf-detalle-grid');
    const sidebar = document.getElementById('temarioSidebar');
    const cerrar = sidebar && sidebar.querySelector('.pf-course-syllabus-close');
    if (!btn || !grid || !sidebar) return;

    function esMovil() { return window.matchMedia('(max-width: 900px)').matches; }
    if (esMovil()) btn.setAttribute('aria-expanded', 'false');
    function alternar() {
      if (esMovil()) {
        const abierto = grid.classList.toggle('pf-temario-movil-abierto');
        btn.setAttribute('aria-expanded', abierto ? 'true' : 'false');
        if (abierto) sidebar.scrollIntoView({ behavior: 'smooth', block: 'start' });
        return;
      }
      const oculto = grid.classList.toggle('pf-detalle-sin-sidebar');
      btn.setAttribute('aria-expanded', oculto ? 'false' : 'true');
    }
    btn.addEventListener('click', alternar);
    if (cerrar) cerrar.addEventListener('click', function () {
      grid.classList.remove('pf-temario-movil-abierto');
      btn.setAttribute('aria-expanded', 'false');
      btn.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
    window.addEventListener('resize', function () {
      if (!esMovil()) grid.classList.remove('pf-temario-movil-abierto');
    });
  })();

  // Pestaña "Preguntas y respuestas" — publica sin salir de la página,
  // siempre vía crear_tema_leccion.php (nunca responder.php directo): el
  // tema "ancla" de este curso nace OCULTO (ver foro_crear_tema_ancla()), y
  // responder.php rechaza responder a un tema oculto para cualquier
  // no-admin — crear_tema_leccion.php es quien sabe activarlo y guardar el
  // contenido como su primera respuesta.
  (function () {
    const btn = document.getElementById('pfBtnPublicarPregunta');
    if (!btn) return;
    const textarea = document.getElementById('pfNuevaPregunta');
    const msg = document.getElementById('pfPreguntaMsg');

    btn.addEventListener('click', async function () {
      const contenido = textarea.value.trim();
      if (!contenido) {
        msg.textContent = 'Escribe algo antes de publicar.';
        msg.className = 'form-text text-danger mt-1';
        return;
      }
      btn.disabled = true;
      msg.textContent = '';
      try {
        const res = await fetch('foro/backend/crear_tema_leccion.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({ tipo: 'curso', item_id: <?= $cursoId ?>, contenido, csrf_token: <?= json_encode(csrf_token()) ?> }),
        });
        const data = await res.json();
        if (!data.success) {
          msg.textContent = data.message || 'No se pudo publicar, intenta de nuevo.';
          msg.className = 'form-text text-danger mt-1';
          btn.disabled = false;
          return;
        }
        textarea.value = '';
        $.notify('¡Publicado!', { className: 'success', position: 'top right', autoHideDelay: 2500 });
        window.location.reload();
      } catch (e) {
        msg.textContent = 'Error de conexión. Intenta de nuevo.';
        msg.className = 'form-text text-danger mt-1';
        btn.disabled = false;
      }
    });
  })();
</script>

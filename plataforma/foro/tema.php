<?php
require_once __DIR__ . '/../backend/avatar.php';
require_once __DIR__ . '/backend/foro_helpers.php';

$temaId = (int) ($_GET['id'] ?? 0);
$usuarioActual = current_user();
// Ver inc/footer.php: el toast "Tema actualizado correctamente" viaja como
// parámetro en la URL cuando guardar-tema necesita recargar la página
// (reasignación de categoría o, si eres admin, de curso/evento/etiquetas).
$toastMensaje = isset($_GET['guardado']) ? 'Tema actualizado correctamente' : null;
// Acceso/registro desde el tema: regresa al mismo tema con el editor a la vista
// (#responder). Antes «Inicia sesión para responder» no guardaba el regreso.
$volverResponder = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) . '?id=' . $temaId . '#responder';
$urlIngresoResponder = BASE_URL . '/index.php?action=ingreso&volver=' . urlencode($volverResponder);
$urlRegistroResponder = BASE_URL . '/index.php?action=registro&volver=' . urlencode($volverResponder);

$stmt = $conn->prepare(
    "SELECT t.*, u.username_cache, u.avatar_cache,
            cu.titulo AS curso_titulo, ev.titulo AS evento_titulo, l.titulo AS leccion_titulo,
            cl.nombre AS categoria_libre_nombre, cl.slug AS categoria_libre_slug
     FROM foro_temas t
     JOIN usuarios_perfil u ON u.id = t.usuario_id
     LEFT JOIN cursos cu ON cu.id = t.curso_id
     LEFT JOIN eventos ev ON ev.id = t.evento_id
     LEFT JOIN lecciones l ON l.id = t.leccion_id
     LEFT JOIN foro_categorias_libres cl ON cl.id = t.categoria_libre_id
     WHERE t.id = ? LIMIT 1"
);
$stmt->bind_param('i', $temaId);
$stmt->execute();
$tema = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($tema && !$usuarioActual && empty($tema['oculto']) && !foro_tema_es_visible($tema, null)) {
    // Enlace a un tema no público abierto sin sesión: pedir sesión y volver aquí
    // (antes mandaba al índice del foro y se perdía el enlace).
    header('Location: ' . BASE_URL . '/index.php?action=ingreso&volver=' . urlencode((string) ($_SERVER['REQUEST_URI'] ?? '')));
    exit;
}
if (!$tema || !foro_tema_es_visible($tema, $usuarioActual)) {
    header('Location: index.php');
    exit;
}

// 3a Actualización: una persona facilitadora asignada al curso, evento o grupo
// puede proponer una publicación como evidencia; queda pendiente hasta que
// la autora la acepte (backend/evidencias.php).
require_once __DIR__ . '/../backend/evidencias.php';
$puedeProponerEvidencia = static function (int $autorId) use ($conn, $usuarioActual, $tema): bool {
    if (!$usuarioActual) return false;
    try {
        return evidencias_puede_proponer($conn, (int) $usuarioActual['id'], ['usuario_id' => $autorId, 'curso_id' => $tema['curso_id'], 'evento_id' => $tema['evento_id']]);
    } catch (Throwable $e) { return false; }
};
$hayPropuestaEvidencia = false;

// Cuenta la vista una sola vez por sesión de navegador para no inflar el contador.
if (empty($_SESSION['foro_vistas'][$temaId])) {
    $_SESSION['foro_vistas'][$temaId] = true;
    $conn->query('UPDATE foro_temas SET vistas = vistas + 1 WHERE id = ' . $temaId);
    $tema['vistas']++;
}

$stmt = $conn->prepare(
    "SELECT r.*, u.username_cache, u.avatar_cache
     FROM foro_respuestas r
     JOIN usuarios_perfil u ON u.id = r.usuario_id
     WHERE r.tema_id = ? AND r.eliminado_en IS NULL ORDER BY r.created_at ASC"
);
$stmt->bind_param('i', $temaId);
$stmt->execute();
$respuestas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Jerarquía visual padre→hijo (ver respuesta_padre_id en foro_respuestas) —
// mismo patrón de árbol que foro_categorias_arbol() en foro_helpers.php:
// agrupar por padre, aplanar recorriendo en orden cronológico dentro de
// cada nivel (así una respuesta y sus hijas quedan juntas visualmente, en
// vez de solo ordenadas por fecha global). $nivel tope en 2 — límite visual
// para no indentar sin fin en pantallas angostas; la relación real en BD no
// tiene límite de profundidad, esto es solo para el render.
$respuestasPorId = [];
foreach ($respuestas as $r) {
    $respuestasPorId[(int) $r['id']] = $r;
}
$respuestasPorPadre = [];
foreach ($respuestas as $r) {
    $padreId = $r['respuesta_padre_id'] !== null ? (int) $r['respuesta_padre_id'] : 0;
    // Un padre eliminado/inexistente (no debería pasar por el FK ON DELETE
    // SET NULL, pero por si acaso) también cae a nivel 0 en vez de perderse.
    if ($padreId && !isset($respuestasPorId[$padreId])) {
        $padreId = 0;
    }
    $respuestasPorPadre[$padreId][] = $r;
}
$respuestasAplanadas = [];
// 'raiz' = respuesta directa al tema de la que cuelga cada una: el hilo
// plegable («Ver N respuestas», propuesta v8) agrupa por ella.
$hiloTotal = [];
$aplanar = function (int $padreId, int $nivel, int $raiz) use (&$aplanar, &$respuestasAplanadas, &$hiloTotal, $respuestasPorPadre): void {
    foreach ($respuestasPorPadre[$padreId] ?? [] as $r) {
        $r['nivel'] = min($nivel, 2);
        $r['raiz'] = $nivel === 0 ? (int) $r['id'] : $raiz;
        if ($nivel > 0) $hiloTotal[$raiz] = ($hiloTotal[$raiz] ?? 0) + 1;
        $respuestasAplanadas[] = $r;
        $aplanar((int) $r['id'], $nivel + 1, $r['raiz']);
    }
};
$aplanar(0, 0, 0);
$respuestas = $respuestasAplanadas;

$esAdmin = $usuarioActual && $usuarioActual['rol'] === 'admin';
$page_title = $tema['titulo'];
$usaEditorEnriquecido = (bool) $usuarioActual;
// Siempre se traen TODAS las etiquetas del tema (aprobadas o no) en su propia
// página — una etiqueta pendiente se marca con una insignia en vez de
// ocultarse; el filtro aprobada=1 solo aplica a listados agregados
// (sidebar, checkboxes de otros usuarios, etiqueta.php).
$etiquetasTema = foro_tema_etiquetas((int) $tema['id'], false);
$categoriasLibresDisponibles = foro_categorias_libres_todas();

// Propuesta v8: una sola acción para participar. En escritorio va en la
// cabecera (content/navbar.php); en celular y en la app, fija abajo. Sin
// sesión lleva a iniciar sesión (con «Crear cuenta» al lado) y regresa al
// editor de este tema.
$puedeResponderTema = !$tema['cerrado'] || $esAdmin;
$navAccionForo = !$puedeResponderTema ? null : ($usuarioActual
    ? ['texto' => 'Responder', 'href' => '#responder', 'irResponder' => true]
    : ['texto' => 'Entrar para responder', 'href' => $urlIngresoResponder, 'registro' => $urlRegistroResponder]);

require __DIR__ . '/inc/header.php';
?>

<nav aria-label="breadcrumb">
  <ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="index.php"><i class="bi bi-house-door"></i> Foro</a></li>
    <?php if ($tema['curso_titulo']): ?>
      <li class="breadcrumb-item"><a href="curso.php?curso_id=<?= (int) $tema['curso_id'] ?>"><i class="bi bi-mortarboard-fill"></i> <?= htmlspecialchars($tema['curso_titulo']) ?></a></li>
      <?php if ($tema['leccion_titulo']): ?>
        <li class="breadcrumb-item"><a href="curso.php?curso_id=<?= (int) $tema['curso_id'] ?>&leccion_id=<?= (int) $tema['leccion_id'] ?>"><?= htmlspecialchars($tema['leccion_titulo']) ?></a></li>
      <?php endif; ?>
    <?php elseif ($tema['evento_titulo']): ?>
      <li class="breadcrumb-item"><a href="evento.php?evento_id=<?= (int) $tema['evento_id'] ?>"><i class="bi bi-calendar-event-fill"></i> <?= htmlspecialchars($tema['evento_titulo']) ?></a></li>
      <?php if ($tema['leccion_titulo']): ?>
        <li class="breadcrumb-item"><a href="evento.php?evento_id=<?= (int) $tema['evento_id'] ?>&leccion_id=<?= (int) $tema['leccion_id'] ?>"><?= htmlspecialchars($tema['leccion_titulo']) ?></a></li>
      <?php endif; ?>
    <?php endif; ?>
  </ol>
</nav>

<div class="d-flex align-items-start justify-content-between gap-3 mb-4">
<h1 class="h3 fw-bold mb-0">
  <span class="badge rounded-pill me-1 <?= $tema['fijado'] ? '' : 'd-none' ?>" id="badge-fijado" style="background:#fff3e0;color:var(--pf-accent-ink);"><i class="bi bi-pin-angle-fill"></i> Fijado</span>
  <span class="badge rounded-pill text-bg-secondary me-1 <?= $tema['cerrado'] ? '' : 'd-none' ?>" id="badge-cerrado"><i class="bi bi-lock-fill"></i> Cerrado</span>
  <?php if ($esAdmin): ?>
    <span class="badge rounded-pill text-bg-dark me-1 <?= $tema['oculto'] ? '' : 'd-none' ?>" id="badge-oculto"><i class="bi bi-eye-slash-fill"></i> Oculto — solo tú lo ves</span>
  <?php endif; ?>
  <span id="tema-titulo-texto"><?= htmlspecialchars($tema['titulo']) ?></span>
</h1>
<?php if ($navAccionForo && $usuarioActual): // Escritorio con sesión; en celular/app va fija abajo. ?>
  <a href="#responder" class="btn fw-bold flex-shrink-0 pf-foro-accion-cabecera" style="background:var(--pf-accent);color:#fff;" data-ir-responder><i class="bi bi-pencil-square"></i> Responder</a>
<?php endif; ?>
</div>

<?php if ($tema['categoria_libre_nombre'] || $etiquetasTema): ?>
  <div class="mb-3">
    <?php if ($tema['categoria_libre_nombre']): ?>
      <a href="categoria.php?slug=<?= urlencode($tema['categoria_libre_slug']) ?>" class="badge rounded-pill text-decoration-none me-1" style="background:#eaf7ea;color:#1c7a3a;">
        <i class="bi bi-bookmark-fill"></i> <?= htmlspecialchars($tema['categoria_libre_nombre']) ?>
      </a>
    <?php endif; ?>
    <?php foreach ($etiquetasTema as $et): ?>
      <a href="etiqueta.php?slug=<?= urlencode($et['slug']) ?>" class="badge rounded-pill text-decoration-none me-1" style="background:#e6f0fb;color:#1c5fa8;">
        <i class="bi bi-tag-fill"></i> <?= htmlspecialchars($et['nombre']) ?>
      </a>
      <?php if ((int) $et['aprobada'] !== 1): ?>
        <span class="badge rounded-pill text-bg-light text-muted border me-1">pendiente de aprobación</span>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<div class="card shadow-sm mb-3" id="post-tema">
  <div class="card-body">
    <div class="d-flex align-items-center gap-2 mb-3 text-muted small">
      <span class="pf-user-avatar"><?= avatar_contenido((string) $tema['username_cache'], $tema['avatar_cache'] ?? null) ?></span>
      <div>
        <strong class="text-dark"><?= perfil_link((int) $tema['usuario_id'], (string) $tema['username_cache']) ?></strong> · <?= foro_tiempo_relativo($tema['created_at']) ?>
        <button type="button" class="btn btn-link btn-sm p-0 text-muted text-decoration-underline align-baseline <?= $tema['editado_en'] ? '' : 'd-none' ?>" id="btn-historial-tema" data-historial-tipo="tema" data-historial-id="<?= (int) $tema['id'] ?>">(editado)</button>
      </div>
    </div>
    <div class="pf-forum-post-body" id="cuerpo-tema"><?= $tema['contenido'] ?></div>
    <?php $puedeEditarTema = $usuarioActual && ((int) $usuarioActual['id'] === (int) $tema['usuario_id'] || $esAdmin); ?>
    <?php if ($puedeEditarTema): ?>
      <div class="d-flex flex-column gap-2 mt-3 d-none" id="editar-tema">
        <input type="text" class="form-control fw-bold" id="editar-tema-titulo" value="<?= htmlspecialchars($tema['titulo']) ?>" maxlength="200">
        <div class="pf-forum-editor" id="editorEditarTema"></div>
        <div class="d-none" id="fuente-editar-tema"><?= $tema['contenido'] ?></div>
        <div>
          <label class="form-label small">Categoría <span class="text-danger">*</span></label>
          <select class="form-select form-select-sm" id="editar-tema-categoria-libre">
            <option value="">— Elige una —</option>
            <?php foreach ($categoriasLibresDisponibles as $cl): ?>
              <option value="<?= (int) $cl['id'] ?>" <?= (int) $tema['categoria_libre_id'] === (int) $cl['id'] ? 'selected' : '' ?>><?= htmlspecialchars($cl['nombre']) ?></option>
            <?php endforeach; ?>
          </select>
          <input type="text" class="form-control form-control-sm mt-1" id="editar-tema-categoria-libre-nueva" placeholder="¿No está la que buscas? Escribe una nueva">
        </div>
        <?php if ($esAdmin): ?>
          <?php
            $etiquetasDisponiblesEdicion = foro_categorias_arbol_plano(foro_categorias_arbol($usuarioActual, false));
            $etiquetasActualesIds = array_column($etiquetasTema, 'id');
          ?>
          <div class="border rounded p-3">
            <p class="small fw-bold mb-2">Reasignar (solo admin)</p>
            <div class="row g-2 mb-2">
              <div class="col-md-4">
                <label class="form-label small">Curso</label>
                <select class="form-select form-select-sm" id="editar-tema-curso">
                  <option value="">— Ninguno —</option>
                  <?php foreach (foro_lista_cursos_activos() as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= (int) $tema['curso_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['titulo']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-4">
                <label class="form-label small">Evento</label>
                <select class="form-select form-select-sm" id="editar-tema-evento">
                  <option value="">— Ninguno —</option>
                  <?php foreach (foro_lista_eventos_activos() as $e): ?>
                    <option value="<?= (int) $e['id'] ?>" <?= (int) $tema['evento_id'] === (int) $e['id'] ? 'selected' : '' ?>><?= htmlspecialchars($e['titulo']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-4">
                <label class="form-label small">Lección</label>
                <select class="form-select form-select-sm" id="editar-tema-leccion">
                  <option value="">— Ninguna —</option>
                  <?php foreach (foro_lecciones_de(( int) $tema['curso_id'], (int) $tema['evento_id']) as $l): ?>
                    <option value="<?= (int) $l['id'] ?>" <?= (int) $tema['leccion_id'] === (int) $l['id'] ? 'selected' : '' ?>><?= htmlspecialchars($l['titulo']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <label class="form-label small">Etiquetas</label>
            <div class="d-flex flex-wrap gap-2">
              <?php foreach ($etiquetasDisponiblesEdicion as $et): ?>
                <div class="form-check">
                  <input class="form-check-input" type="checkbox" name="editar_etiquetas[]" value="<?= (int) $et['id'] ?>" id="editar-etiqueta-<?= (int) $et['id'] ?>" <?= in_array((int) $et['id'], $etiquetasActualesIds, true) ? 'checked' : '' ?>>
                  <label class="form-check-label small" for="editar-etiqueta-<?= (int) $et['id'] ?>"><?= htmlspecialchars($et['nombre']) ?><?= (int) $et['aprobada'] !== 1 ? ' (pendiente)' : '' ?></label>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
        <div class="d-flex gap-2">
          <button type="button" class="btn btn-sm fw-bold" style="background:var(--pf-accent);color:#fff;" id="guardar-tema">Guardar</button>
          <button type="button" class="btn btn-sm btn-outline-secondary" id="cancelar-tema">Cancelar</button>
        </div>
      </div>
    <?php endif; ?>
    <div class="d-flex align-items-center gap-2 mt-3 pt-3 border-top flex-wrap">
      <?php
        $likesTema = foro_contar_likes($tema['id'], null);
        $meGustaTema = $usuarioActual && foro_usuario_dio_like($usuarioActual['id'], $tema['id'], null);
      ?>
      <button class="btn btn-sm <?= $meGustaTema ? '' : 'btn-outline-secondary' ?> pf-forum-like-btn <?= $meGustaTema ? 'activo' : '' ?>" style="<?= $meGustaTema ? 'background:var(--pf-accent);color:#fff;border-color:var(--pf-accent);' : '' ?>" data-tema-id="<?= (int) $tema['id'] ?>" <?= $usuarioActual ? '' : 'disabled' ?>>
        <i class="bi bi-hand-thumbs-up<?= $meGustaTema ? '-fill' : '' ?>"></i> <span class="likes-count"><?= $likesTema ?></span>
      </button>
      <?php if ($likesTema > 0): ?>
        <button type="button" class="btn btn-link btn-sm p-0 text-muted" data-likes-tipo="tema" data-likes-id="<?= (int) $tema['id'] ?>">ver quién dio like</button>
      <?php endif; ?>
      <button type="button" class="btn btn-sm btn-outline-secondary" data-compartir="" title="Copiar o compartir el enlace de este tema"><i class="bi bi-share"></i> Compartir</button>
      <?php if ($puedeProponerEvidencia((int) $tema['usuario_id'])): $hayPropuestaEvidencia = true; ?>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-proponer-evidencia data-origen-tipo="foro_tema" data-origen-id="<?= (int) $tema['id'] ?>"><i class="bi bi-bookmark-star"></i> Proponer como evidencia</button>
      <?php endif; ?>
      <?php if ($puedeEditarTema): ?>
        <button type="button" class="btn btn-sm btn-outline-secondary" id="btn-editar-tema"><i class="bi bi-pencil"></i> Editar</button>
      <?php endif; ?>
      <?php if ($esAdmin): ?>
        <div class="btn-group btn-group-sm ms-auto pf-forum-mod-actions">
          <button id="btn-fijar" class="btn btn-outline-secondary" data-accion="<?= $tema['fijado'] ? 'desfijar' : 'fijar' ?>"><i class="bi bi-pin-angle"></i> <?= $tema['fijado'] ? 'Quitar fijado' : 'Fijar' ?></button>
          <button id="btn-cerrar" class="btn btn-outline-secondary" data-accion="<?= $tema['cerrado'] ? 'reabrir' : 'cerrar' ?>" title="Impide que otros usuarios respondan a este tema (los admins sí pueden). No lo oculta."><i class="bi bi-lock"></i> <?= $tema['cerrado'] ? 'Reabrir' : 'Cerrar' ?></button>
          <button id="btn-ocultar" class="btn btn-outline-secondary" data-accion="<?= $tema['oculto'] ? 'mostrar' : 'ocultar' ?>" title="Lo quita del foro por completo — nadie más lo ve, ni siquiera su autor."><i class="bi bi-eye-slash"></i> <?= $tema['oculto'] ? 'Mostrar' : 'Ocultar' ?></button>
          <button class="btn btn-outline-danger" data-accion="eliminar"><i class="bi bi-trash"></i> Eliminar</button>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php $directasTema = count(array_filter($respuestas, fn($x) => (int) $x['nivel'] === 0)); ?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-4" id="ctaResponder">
  <?php if ($respuestas): ?>
    <a href="#respuestas" class="btn btn-link px-0 fw-bold text-decoration-none" data-leer-respuestas>Leer las respuestas <i class="bi bi-arrow-down"></i></a>
    <span class="small text-muted">· <?= count($respuestas) ?> respuesta<?= count($respuestas) === 1 ? '' : 's' ?><?= $directasTema !== count($respuestas) ? ' (' . $directasTema . ' directa' . ($directasTema === 1 ? '' : 's') . ')' : '' ?></span>
  <?php else: ?>
    <span class="small text-muted">Aún no hay respuestas<?= $puedeResponderTema ? '. ¡Sé la primera persona en participar!' : '.' ?></span>
  <?php endif; ?>
</div>

<div id="respuestas" style="scroll-margin-top:96px"></div>
<?php $hiloAbierto = false; ?>
<?php foreach ($respuestas as $r): ?>
  <?php
  // Hilos plegables: las respuestas directas al tema siempre se ven; las que
  // cuelgan de cada una se agrupan debajo, plegadas, con «Ver N respuestas».
  if ((int) $r['nivel'] === 0 && $hiloAbierto) { echo '</div></div>'; $hiloAbierto = false; }
  if ((int) $r['nivel'] > 0 && !$hiloAbierto) {
      $hiloN = $hiloTotal[$r['raiz']] ?? 0;
      echo '<div class="pf-hilo" data-hilo><button type="button" class="btn btn-link btn-sm fw-bold text-decoration-none pf-hilo-toggle" data-hilo-toggle aria-expanded="false" aria-controls="hilo-' . (int) $r['raiz'] . '">Ver ' . $hiloN . ' respuesta' . ($hiloN === 1 ? '' : 's') . ' <i class="bi bi-chevron-down"></i></button><div class="pf-hilo-respuestas" id="hilo-' . (int) $r['raiz'] . '" hidden>';
      $hiloAbierto = true;
  }
  $puedeEditarResp = $usuarioActual && ((int) $usuarioActual['id'] === (int) $r['usuario_id'] || $esAdmin);
  $nivel = $r['nivel'];
  $respuestaPadre = $r['respuesta_padre_id'] !== null ? ($respuestasPorId[(int) $r['respuesta_padre_id']] ?? null) : null;
  ?>
  <div class="pf-respuesta-envoltura pf-respuesta-nivel-<?= $nivel ?>">
    <?php if ($nivel > 0): ?><div class="pf-respuesta-conector" aria-hidden="true"></div><?php endif; ?>
    <div class="card shadow-sm mb-3 flex-grow-1" id="respuesta-<?= (int) $r['id'] ?>">
      <div class="card-body">
        <div class="d-flex align-items-center gap-2 mb-3 text-muted small">
          <span class="pf-user-avatar"><?= avatar_contenido((string) $r['username_cache'], $r['avatar_cache'] ?? null) ?></span>
          <div>
            <strong class="text-dark"><?= perfil_link((int) $r['usuario_id'], (string) $r['username_cache']) ?></strong> · <?= foro_tiempo_relativo($r['created_at']) ?>
            <button type="button" class="btn btn-link btn-sm p-0 text-muted text-decoration-underline align-baseline <?= $r['editado_en'] ? '' : 'd-none' ?>" id="btn-historial-respuesta-<?= (int) $r['id'] ?>" data-historial-tipo="respuesta" data-historial-id="<?= (int) $r['id'] ?>">(editado)</button>
          </div>
        </div>
        <?php if ($respuestaPadre): ?>
          <blockquote class="pf-respuesta-cita">
            <p class="pf-respuesta-cita-autor"><?= perfil_link((int) $respuestaPadre['usuario_id'], (string) $respuestaPadre['username_cache']) ?> escribió:</p>
            <p><?= foro_extracto_texto((string) $respuestaPadre['contenido']) ?></p>
          </blockquote>
        <?php endif; ?>
        <div class="pf-forum-post-body" id="cuerpo-respuesta-<?= (int) $r['id'] ?>"><?= $r['contenido'] ?></div>
        <?php if ($puedeEditarResp): ?>
          <div class="d-flex flex-column gap-2 mt-3 d-none" id="editar-respuesta-<?= (int) $r['id'] ?>">
            <div class="pf-forum-editor" id="editorEditarRespuesta-<?= (int) $r['id'] ?>"></div>
            <div class="d-none" id="fuente-editar-respuesta-<?= (int) $r['id'] ?>"><?= $r['contenido'] ?></div>
            <div class="d-flex gap-2">
              <button type="button" class="btn btn-sm fw-bold btn-guardar-respuesta" style="background:var(--pf-accent);color:#fff;" data-respuesta-id="<?= (int) $r['id'] ?>">Guardar</button>
              <button type="button" class="btn btn-sm btn-outline-secondary btn-cancelar-respuesta" data-respuesta-id="<?= (int) $r['id'] ?>">Cancelar</button>
            </div>
          </div>
        <?php endif; ?>
        <div class="d-flex align-items-center gap-2 mt-3 pt-3 border-top flex-wrap">
          <?php
            $likesResp = foro_contar_likes(null, $r['id']);
            $meGustaResp = $usuarioActual && foro_usuario_dio_like($usuarioActual['id'], null, $r['id']);
          ?>
          <button class="btn btn-sm <?= $meGustaResp ? '' : 'btn-outline-secondary' ?> pf-forum-like-btn <?= $meGustaResp ? 'activo' : '' ?>" style="<?= $meGustaResp ? 'background:var(--pf-accent);color:#fff;border-color:var(--pf-accent);' : '' ?>" data-respuesta-id="<?= (int) $r['id'] ?>" <?= $usuarioActual ? '' : 'disabled' ?>>
            <i class="bi bi-hand-thumbs-up<?= $meGustaResp ? '-fill' : '' ?>"></i> <span class="likes-count"><?= $likesResp ?></span>
          </button>
          <?php if ($likesResp > 0): ?>
            <button type="button" class="btn btn-link btn-sm p-0 text-muted" data-likes-tipo="respuesta" data-likes-id="<?= (int) $r['id'] ?>">ver quién dio like</button>
          <?php endif; ?>
          <?php if ($usuarioActual && (!$tema['cerrado'] || $esAdmin)): ?>
            <button type="button" class="btn btn-sm btn-outline-secondary btn-responder-a" data-respuesta-id="<?= (int) $r['id'] ?>" data-username="<?= htmlspecialchars($r['username_cache'], ENT_QUOTES) ?>"><i class="bi bi-reply"></i> Responder</button>
            <button type="button" class="btn btn-sm btn-outline-secondary btn-citar-respuesta" data-respuesta-id="<?= (int) $r['id'] ?>" data-username="<?= htmlspecialchars($r['username_cache'], ENT_QUOTES) ?>"><i class="bi bi-quote"></i> Citar</button>
          <?php endif; ?>
          <button type="button" class="btn btn-sm btn-outline-secondary" data-compartir="#respuesta-<?= (int) $r['id'] ?>" title="Copiar o compartir el enlace de esta respuesta"><i class="bi bi-share"></i> Compartir</button>
          <?php if ($puedeProponerEvidencia((int) $r['usuario_id'])): $hayPropuestaEvidencia = true; ?>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-proponer-evidencia data-origen-tipo="foro_respuesta" data-origen-id="<?= (int) $r['id'] ?>"><i class="bi bi-bookmark-star"></i> Proponer como evidencia</button>
          <?php endif; ?>
          <?php if ($puedeEditarResp): ?>
            <button type="button" class="btn btn-sm btn-outline-secondary btn-editar-respuesta" data-respuesta-id="<?= (int) $r['id'] ?>"><i class="bi bi-pencil"></i> Editar</button>
            <button type="button" class="btn btn-sm btn-outline-danger btn-eliminar-respuesta" data-respuesta-id="<?= (int) $r['id'] ?>"><i class="bi bi-trash"></i> Eliminar</button>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
<?php endforeach; ?>
<?php if ($hiloAbierto) echo '</div></div>'; ?>

<div class="modal fade" id="historialModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h3 class="modal-title h5"><i class="bi bi-clock-history"></i> Historial de ediciones</h3>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body" id="historialContenido"></div>
    </div>
  </div>
</div>

<div class="modal fade" id="likesModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h3 class="modal-title h5"><i class="bi bi-hand-thumbs-up-fill"></i> A quién le gustó</h3>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body" id="likesContenido"></div>
    </div>
  </div>
</div>

<?php if ($tema['cerrado'] && !$esAdmin): ?>
  <div class="text-center text-muted py-4"><i class="bi bi-lock-fill"></i> Este tema está cerrado y ya no acepta respuestas.</div>
<?php elseif ($usuarioActual): ?>
  <div id="responder" style="scroll-margin-top:96px"></div>
  <div class="card shadow-sm mt-4" id="tarjetaResponder">
    <div class="card-body">
      <div id="responderError" class="alert alert-danger d-none"></div>
      <form id="responderForm">
        <div class="mb-3">
          <label for="editorRespuesta" class="form-label fw-bold"><i class="bi bi-reply-fill"></i> Responder</label>
          <div class="pf-respondiendo-a d-none" id="respondiendoAIndicador">
            <span>Respondiendo a <strong id="respondiendoANombre"></strong></span>
            <button type="button" class="btn btn-sm btn-link p-0 ms-auto" id="btnCancelarResponderA">Cancelar</button>
          </div>
          <div class="pf-forum-editor" id="editorRespuesta"></div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
          <button type="submit" class="btn fw-bold" style="background:var(--pf-accent);color:#fff;">Publicar respuesta</button>
          <button type="button" id="btnVistaPreviaRespuesta" class="btn btn-outline-secondary">Vista previa</button>
        </div>
      </form>
    </div>
  </div>
<?php else: ?>
  <?php // Sin sesión: el par de acceso del pie se retiró (propuesta v8); la acción vive en la cabecera o fija abajo. ?>
  <div id="responder" style="scroll-margin-top:96px"></div>
<?php endif; ?>

<?php if ($navAccionForo): ?>
  <?php // Acción fija abajo en celular y en la app (en escritorio está en la cabecera). ?>
  <div class="pf-foro-accion-espacio" aria-hidden="true"></div>
  <div class="pf-foro-accion-flotante<?= $usuarioActual ? ' pf-foro-accion-sola' : '' ?>" id="foroAccionFlotante">
    <a class="btn fw-bold pf-foro-accion-principal" href="<?= htmlspecialchars($navAccionForo['href']) ?>"<?= $usuarioActual ? ' data-ir-responder' : '' ?>><?= $usuarioActual ? '<i class="bi bi-pencil-square"></i> ' : '' ?><?= htmlspecialchars($navAccionForo['texto']) ?></a>
    <?php if (!empty($navAccionForo['registro'])): ?><a class="btn fw-bold pf-foro-accion-registro" href="<?= htmlspecialchars($navAccionForo['registro']) ?>">Crear cuenta</a><?php endif; ?>
  </div>
  <style>
    /* En línea a propósito (caché de CSS del hosting y del WebView). */
    .pf-foro-accion-flotante,.pf-foro-accion-espacio{display:none}
    .pf-app-shell .pf-foro-accion-cabecera{display:none}
    @media (max-width:860px){
      .pf-foro-accion-cabecera{display:none}
      .pf-foro-accion-espacio{display:block;height:84px}
      .pf-foro-accion-flotante{display:flex;position:fixed;left:14px;right:14px;bottom:calc(14px + env(safe-area-inset-bottom,0px));z-index:1035;gap:8px;justify-content:flex-end;align-items:center;pointer-events:none;transition:opacity .15s ease,transform .15s ease}
      .pf-foro-accion-flotante .btn{pointer-events:auto;min-height:48px;border-radius:999px;box-shadow:0 6px 18px rgba(45,35,24,.22);white-space:nowrap;padding:10px 16px}
      .pf-foro-accion-principal{flex:1 1 auto;min-width:0;background:var(--pf-accent);color:#fff;border-color:var(--pf-accent)}
      .pf-foro-accion-principal:hover,.pf-foro-accion-principal:focus{background:var(--pf-accent);color:#fff}
      .pf-foro-accion-sola .pf-foro-accion-principal{flex:0 1 auto}
      .pf-foro-accion-registro{flex:0 0 auto;background:rgba(255,253,250,.97);color:#1767ad;border:1px solid var(--pf-line)}
      .pf-foro-accion-flotante.pf-oculta{opacity:0;transform:translateY(12px);visibility:hidden}
    }
    @media (max-width:360px){
      .pf-foro-accion-flotante{left:10px;right:10px;gap:6px}
      .pf-foro-accion-flotante .btn{padding:10px 11px;font-size:12.5px}
    }
    .pf-hilo{margin:-6px 0 14px 34px}
    .pf-hilo-toggle{padding-left:0;color:var(--pf-accent-ink)}
    .pf-hilo-respuestas{margin-top:6px}
    @media (max-width:600px){.pf-hilo{margin-left:14px}}
  </style>
<?php endif; ?>

<script>
const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
const TEMA_ID = <?= (int) $tema['id'] ?>;

// «Compartir» (pedido 2026-12-11): en la app no hay barra de direcciones para
// copiar la liga. Con Web Share (Chrome móvil) abre el menú nativo; si no
// (WebView de la app, escritorio) copia el enlace y avisa «Enlace copiado».
const TEMA_TITULO = <?= json_encode((string) $tema['titulo'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
function pfCopiarTexto(texto) {
  if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(texto);
  return new Promise(function (ok, mal) {
    const ta = document.createElement('textarea');
    ta.value = texto; ta.setAttribute('readonly', ''); ta.style.cssText = 'position:fixed;top:0;left:0;opacity:0;';
    document.body.appendChild(ta); ta.select();
    let hecho = false; try { hecho = document.execCommand('copy'); } catch (e) {}
    ta.remove(); hecho ? ok() : mal(new Error('copy'));
  });
}
document.addEventListener('click', function (e) {
  const btn = e.target.closest('[data-compartir]');
  if (!btn) return;
  const url = location.origin + location.pathname + '?id=' + TEMA_ID + (btn.dataset.compartir || '');
  const avisar = function (txt) {
    const original = btn.innerHTML;
    btn.innerHTML = '<i class="bi bi-check2"></i> ' + txt; btn.disabled = true;
    setTimeout(function () { btn.innerHTML = original; btn.disabled = false; }, 1800);
  };
  const copiar = function () {
    pfCopiarTexto(url).then(function () { avisar('Enlace copiado'); })
      .catch(function () { window.prompt('Copia este enlace:', url); });
  };
  if (navigator.share) {
    navigator.share({ title: TEMA_TITULO, url: url }).catch(function (err) { if (!err || err.name !== 'AbortError') copiar(); });
  } else {
    copiar();
  }
});

document.querySelectorAll('.pf-forum-like-btn').forEach(function (btn) {
  btn.addEventListener('click', function () {
    if (btn.disabled) return;
    const params = { csrf_token: CSRF_TOKEN };
    if (btn.dataset.temaId) params.tema_id = btn.dataset.temaId;
    if (btn.dataset.respuestaId) params.respuesta_id = btn.dataset.respuestaId;

    fetch('backend/like.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams(params)
    })
      .then(r => r.json())
      .then(data => {
        if (data.success) {
          btn.querySelector('.likes-count').textContent = data.likes;
          btn.classList.toggle('activo', data.activo);
        }
      })
      .catch(() => {});
  });
});

// Hilos plegables (propuesta v8): «Ver N respuestas» / «Ocultar N respuestas».
function pfActualizarHilo(hilo) {
  const lista = hilo.querySelector('.pf-hilo-respuestas');
  const boton = hilo.querySelector('[data-hilo-toggle]');
  const n = lista.querySelectorAll('.card[id^="respuesta-"]').length;
  if (!n) { hilo.remove(); return; }
  boton.innerHTML = (lista.hidden ? 'Ver ' : 'Ocultar ') + n + (n === 1 ? ' respuesta' : ' respuestas') + ' <i class="bi bi-chevron-' + (lista.hidden ? 'down' : 'up') + '"></i>';
  boton.setAttribute('aria-expanded', String(!lista.hidden));
}
function pfAbrirHilo(hilo) {
  const lista = hilo.querySelector('.pf-hilo-respuestas');
  if (lista.hidden) { lista.hidden = false; pfActualizarHilo(hilo); }
}
document.querySelectorAll('[data-hilo-toggle]').forEach(function (b) {
  b.addEventListener('click', function () {
    const hilo = b.closest('[data-hilo]');
    const lista = hilo.querySelector('.pf-hilo-respuestas');
    lista.hidden = !lista.hidden;
    pfActualizarHilo(hilo);
  });
});
document.querySelectorAll('[data-leer-respuestas]').forEach(function (a) {
  a.addEventListener('click', function (e) { e.preventDefault(); document.getElementById('respuestas').scrollIntoView({ behavior: 'smooth', block: 'start' }); });
});

// Enlace a una respuesta (#respuesta-N, también tras publicar una): el salto
// nativo al ancla ocurre antes de que terminen de cargar editor e imágenes,
// y la página se recorre; se vuelve a centrar cuando todo cargó. Si la
// respuesta está dentro de un hilo plegado, primero se despliega.
(function () {
  const m = /^#respuesta-\d+$/.test(location.hash) && document.querySelector(location.hash);
  if (m && m.closest('[data-hilo]')) pfAbrirHilo(m.closest('[data-hilo]'));
})();
window.addEventListener('load', function () {
  const m = /^#respuesta-\d+$/.test(location.hash) && document.querySelector(location.hash);
  if (m) setTimeout(() => m.scrollIntoView({ block: 'center' }), 150);
});
window.addEventListener('hashchange', function () {
  const m = /^#respuesta-\d+$/.test(location.hash) && document.querySelector(location.hash);
  if (m && m.closest('[data-hilo]')) { pfAbrirHilo(m.closest('[data-hilo]')); m.scrollIntoView({ block: 'center' }); }
});

// Acción fija abajo: se esconde con el teclado abierto (escribiendo) y
// mientras el editor de respuesta ya está a la vista.
(function () {
  const flotante = document.getElementById('foroAccionFlotante');
  if (!flotante) return;
  let escribiendo = false, editorVisible = false;
  const pintar = () => flotante.classList.toggle('pf-oculta', escribiendo || editorVisible);
  const esCampo = (el) => el && (el.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName));
  document.addEventListener('focusin', (e) => { escribiendo = esCampo(e.target); pintar(); });
  document.addEventListener('focusout', () => { setTimeout(() => { escribiendo = esCampo(document.activeElement); pintar(); }, 50); });
  const tarjeta = document.getElementById('tarjetaResponder');
  if (tarjeta && 'IntersectionObserver' in window) {
    new IntersectionObserver((ents) => { editorVisible = ents[0].isIntersecting; pintar(); }, { threshold: 0.25 }).observe(tarjeta);
  }
})();

<?php if ($usuarioActual && (!$tema['cerrado'] || $esAdmin)): ?>
const editorRespuesta = PfEditor.crear({
  contenedor: '#editorRespuesta',
  contexto: 'foro',
  placeholder: 'Escribe tu respuesta. Usa @usuario para mencionar a alguien.',
  csrfToken: CSRF_TOKEN,
  capacidades: { video: true, codeBlock: true, tamanoAlineacion: true, familiasFuente: true, colorTexto: true, ajusteImagen: true },
});
const quillRespuesta = editorRespuesta.quill;
// «Escribir mi respuesta» y el regreso tras iniciar sesión (#responder): bajar al editor y enfocarlo.
function irAResponder() {
  const destino = document.getElementById('responder');
  if (!destino) return;
  destino.scrollIntoView({ behavior: 'smooth', block: 'start' });
  setTimeout(function () {
    const sup = document.querySelector('#editorRespuesta .pf-editor-superficie');
    if (!sup) return;
    sup.focus({ preventScroll: true });
    // Cursor al final de lo que ya hubiera (p. ej. un borrador guardado).
    const rango = document.createRange(); rango.selectNodeContents(sup); rango.collapse(false);
    const sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(rango);
  }, 450);
}
document.querySelectorAll('[data-ir-responder]').forEach(function (b) {
  b.addEventListener('click', function (e) { e.preventDefault(); irAResponder(); });
});
if (location.hash === '#responder') setTimeout(irAResponder, 300);
const borradorRespuesta = PfEditor.conectarBorradorLocal(editorRespuesta, 'pf_borrador_respuesta_' + TEMA_ID, {});
document.getElementById('btnVistaPreviaRespuesta').addEventListener('click', function () {
  document.getElementById('vistaPreviaTitulo').classList.add('d-none');
  document.getElementById('vistaPreviaContenido').innerHTML = editorRespuesta.sincronizar();
  new bootstrap.Modal(document.getElementById('modalVistaPreviaForo')).show();
});

// "Responder" (a una respuesta puntual, no al tema) y "Citar" — ambos
// enfocan el mismo editor de abajo en vez de abrir uno nuevo por tarjeta;
// la diferencia es que "Citar" además antepone el contenido citado. El id
// guardado aquí es lo único que distingue una respuesta de primer nivel de
// una respuesta-a-respuesta al momento de publicar (ver el submit, abajo).
let respuestaPadreIdActual = null;
const indicadorRespondiendoA = document.getElementById('respondiendoAIndicador');
const nombreRespondiendoA = document.getElementById('respondiendoANombre');

function pfIniciarRespuestaA(id, username) {
  respuestaPadreIdActual = id;
  nombreRespondiendoA.textContent = '@' + username;
  indicadorRespondiendoA.classList.remove('d-none');
  document.getElementById('tarjetaResponder').scrollIntoView({ behavior: 'smooth', block: 'center' });
  // quillRespuesta.root es un objeto getter/setter de innerHTML (ver
  // pf_editor.js crearQuillCompat), no el elemento DOM real — el
  // contentEditable de verdad es .pf-editor-superficie dentro del contenedor.
  const superficie = document.querySelector('#editorRespuesta .pf-editor-superficie');
  if (superficie) superficie.focus();
}

document.getElementById('btnCancelarResponderA').addEventListener('click', function () {
  respuestaPadreIdActual = null;
  indicadorRespondiendoA.classList.add('d-none');
});

document.querySelectorAll('.btn-responder-a').forEach(function (btn) {
  btn.addEventListener('click', function () {
    pfIniciarRespuestaA(btn.dataset.respuestaId, btn.dataset.username);
  });
});

document.querySelectorAll('.btn-citar-respuesta').forEach(function (btn) {
  btn.addEventListener('click', function () {
    const cuerpo = document.getElementById('cuerpo-respuesta-' + btn.dataset.respuestaId);
    const textoPlano = (cuerpo ? cuerpo.textContent : '').trim().replace(/\s+/g, ' ');
    const extracto = textoPlano.length > 220 ? textoPlano.slice(0, 220) + '…' : textoPlano;
    // p, no cite/div — foro_sanitizar_html_editor() no incluye esos tags en
    // su lista blanca y los "desenvuelve" (quita la etiqueta, conserva el
    // texto), lo que mezclaba el autor citado y el texto propio en un solo
    // bloque sin separación. <p> sí está permitido.
    const citaHtml = '<blockquote><p><strong>@' + btn.dataset.username + ' escribió:</strong></p><p>' + extracto.replace(/</g, '&lt;') + '</p></blockquote><p><br></p>';
    quillRespuesta.root.innerHTML = citaHtml + quillRespuesta.root.innerHTML;
    pfIniciarRespuestaA(btn.dataset.respuestaId, btn.dataset.username);
  });
});

document.getElementById('responderForm').addEventListener('submit', function (e) {
  e.preventDefault();
  const $btn = this.querySelector('button[type="submit"]');
  // Mientras se envía, el botón queda desactivado: antes cada clic mandaba
  // otra petición y se publicaba la misma respuesta varias veces.
  if ($btn.disabled) return;
  if (editorRespuesta.bloquearSiHayCargasPendientes()) return;
  const $error = document.getElementById('responderError');
  // El contenedor trae .d-none (display:none !important), así que se
  // muestra/oculta con la clase; con .style.display el error nunca se veía.
  const mostrarError = (msg) => {
    $error.textContent = msg;
    $error.classList.remove('d-none');
    $btn.disabled = false;
    $btn.textContent = 'Publicar respuesta';
  };
  $error.classList.add('d-none');
  $btn.disabled = true;
  $btn.textContent = 'Publicando…';

  fetch('backend/responder.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({
      tema_id: TEMA_ID,
      respuesta_padre_id: respuestaPadreIdActual || '',
      contenido: editorRespuesta.sincronizar(),
      csrf_token: CSRF_TOKEN
    })
  })
    .then(r => r.json())
    .then(data => {
      if (data.success) {
        // El nuevo mensaje y sus botones (editar/eliminar/like) se arman con
        // el mismo layout que ya construye PHP — se recarga a la página del
        // tema (no queda otra sin duplicar esa plantilla en JS), pero SÍ se
        // respeta el ancla que ya manda el backend para que la respuesta
        // recién publicada quede a la vista de inmediato, en vez de siempre
        // aterrizar arriba del todo.
        borradorRespuesta.limpiar();
        // El redirect es este mismo tema con otro #ancla: asignar solo el
        // href NO recarga (es navegación de fragmento) y la respuesta nueva
        // no aparecía, por eso se fuerza la recarga cuando solo cambia el ancla.
        const destino = new URL(data.redirect || window.location.href, window.location.href);
        const mismaPagina = destino.pathname === window.location.pathname && destino.search === window.location.search;
        window.location.href = destino.href;
        if (mismaPagina) {
          // Sin esto, al recargar el navegador restaura la posición previa
          // en vez de bajar hasta la respuesta recién publicada.
          history.scrollRestoration = 'manual';
          window.location.reload();
        }
      } else {
        mostrarError(data.message || 'No se pudo publicar la respuesta.');
      }
    })
    .catch(() => mostrarError('Error de conexión. Intenta de nuevo.'));
});
<?php endif; ?>

// Antes usaba .style.display, pero el contenedor de edición también trae la
// clase "d-flex" de Bootstrap — esa clase se define con !important en el
// CSS de Bootstrap, y una regla !important de hoja de estilos SIEMPRE le
// gana a un estilo inline que no sea también !important. El resultado: el
// display:none inline nunca hacía nada, la caja de edición se veía abierta
// desde que cargaba la página, sin haber dado clic en "Editar" — por eso
// Quill nunca llegaba a inicializarse y "Guardar" tronaba. La clase d-none
// (también !important, pero pensada por Bootstrap para combinarse con otras
// utilidades de display) sí gana de forma consistente.
function pfActivarEdicion(prefijo) {
  document.getElementById('cuerpo-' + prefijo).classList.add('d-none');
  document.getElementById('editar-' + prefijo).classList.remove('d-none');
}
function pfCancelarEdicion(prefijo) {
  document.getElementById('cuerpo-' + prefijo).classList.remove('d-none');
  document.getElementById('editar-' + prefijo).classList.add('d-none');
}

<?php if ($puedeEditarTema): ?>
// Quill no puede inicializarse correctamente dentro de un contenedor oculto
// (display:none) — se crea la primera vez que se abre la edición, no antes.
let editorEditarTema = null;
let borradorEditarTema = null;
document.getElementById('btn-editar-tema').addEventListener('click', function () {
  pfActivarEdicion('tema');
  if (!editorEditarTema) {
    try {
      editorEditarTema = PfEditor.crear({
        contenedor: '#editorEditarTema',
        contexto: 'foro',
        csrfToken: CSRF_TOKEN,
        contenidoInicialHtml: document.getElementById('fuente-editar-tema').innerHTML,
        capacidades: { video: true, codeBlock: true, tamanoAlineacion: true, familiasFuente: true, colorTexto: true, ajusteImagen: true },
      });
      borradorEditarTema = PfEditor.conectarBorradorLocal(editorEditarTema, 'pf_borrador_editar_tema_' + TEMA_ID, {
        campoTitulo: document.getElementById('editar-tema-titulo'),
        confirmarRestaurar: true
      });
    } catch (e) {
      // Antes esto fallaba en silencio: editorEditarTema se quedaba null y el
      // error real de Quill nunca llegaba a verse — el usuario solo notaba
      // que "Guardar" tronaba después, sin pista de por qué. Ahora se avisa
      // aquí mismo, en el momento en que realmente ocurre.
      console.error('No se pudo inicializar el editor de texto:', e);
      alert('No se pudo cargar el editor de texto. Recarga la página e intenta de nuevo.');
    }
  }
});
document.getElementById('cancelar-tema').addEventListener('click', function () { pfCancelarEdicion('tema'); });
const categoriaLibreOriginal = document.getElementById('editar-tema-categoria-libre').value;
document.getElementById('guardar-tema').addEventListener('click', function () {
  if (!editorEditarTema) {
    alert('El editor de texto no cargó correctamente. Da clic en "Cancelar" e "Editar" de nuevo antes de guardar.');
    return;
  }
  if (editorEditarTema.bloquearSiHayCargasPendientes()) return;
  const titulo = document.getElementById('editar-tema-titulo').value;
  const contenido = editorEditarTema.sincronizar();
  const categoriaLibreId = document.getElementById('editar-tema-categoria-libre').value;
  const categoriaLibreNueva = document.getElementById('editar-tema-categoria-libre-nueva').value;
  if (!categoriaLibreId && !categoriaLibreNueva.trim()) {
    alert('Elige una categoría de la lista o escribe una nueva.');
    return;
  }
  const datos = new URLSearchParams({ tema_id: TEMA_ID, titulo: titulo, contenido: contenido, csrf_token: CSRF_TOKEN });
  datos.set('categoria_libre_id', categoriaLibreId);
  datos.set('categoria_libre_nueva', categoriaLibreNueva);
  const cambioCategoria = categoriaLibreNueva.trim() !== '' || categoriaLibreId !== categoriaLibreOriginal;
  const cursoEl = document.getElementById('editar-tema-curso');
  if (cursoEl) {
    datos.set('curso_id', cursoEl.value);
    datos.set('evento_id', document.getElementById('editar-tema-evento').value);
    datos.set('leccion_id', document.getElementById('editar-tema-leccion').value);
    document.querySelectorAll('input[name="editar_etiquetas[]"]:checked').forEach(el => datos.append('etiquetas[]', el.value));
  }
  fetch('backend/editar_tema.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: datos
  })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (!data.success) {
        alert(data.message || 'No se pudo guardar la edición.');
        return;
      }
      // La reasignación de curso/evento/etiquetas (solo admin) y de
      // categoría cambian cosas fuera de este bloque (breadcrumb, insignias,
      // barra lateral) — más simple y confiable recargar en ese caso que
      // replicar toda esa lógica en JS; el resto de una edición normal
      // (título/contenido) sí se actualiza al instante, sin recargar.
      if (borradorEditarTema) borradorEditarTema.limpiar();
      if (cursoEl || cambioCategoria) {
        window.location.href = 'tema.php?id=' + TEMA_ID + '&guardado=1';
        return;
      }
      document.getElementById('tema-titulo-texto').textContent = data.titulo;
      document.getElementById('cuerpo-tema').innerHTML = data.contenido_html;
      document.getElementById('editar-tema-titulo').value = data.titulo;
      document.getElementById('btn-historial-tema').classList.remove('d-none');
      pfCancelarEdicion('tema');
      pfMostrarToast('Tema actualizado correctamente');
    })
    .catch(function () {
      alert('Error de conexión o sesión expirada. Recarga la página e intenta de nuevo.');
    });
});
<?php endif; ?>

const editoresRespuestasEditar = {};
const borradoresRespuestasEditar = {};
document.querySelectorAll('.btn-editar-respuesta').forEach(function (btn) {
  const id = btn.dataset.respuestaId;
  btn.addEventListener('click', function () {
    pfActivarEdicion('respuesta-' + id);
    if (!editoresRespuestasEditar[id]) {
      try {
        editoresRespuestasEditar[id] = PfEditor.crear({
          contenedor: '#editorEditarRespuesta-' + id,
          contexto: 'foro',
          csrfToken: CSRF_TOKEN,
          contenidoInicialHtml: document.getElementById('fuente-editar-respuesta-' + id).innerHTML,
          capacidades: { video: true, codeBlock: true, tamanoAlineacion: true, familiasFuente: true, colorTexto: true, ajusteImagen: true },
        });
        borradoresRespuestasEditar[id] = PfEditor.conectarBorradorLocal(editoresRespuestasEditar[id], 'pf_borrador_editar_respuesta_' + id, { confirmarRestaurar: true });
      } catch (e) {
        console.error('No se pudo inicializar el editor de texto:', e);
        alert('No se pudo cargar el editor de texto. Recarga la página e intenta de nuevo.');
      }
    }
  });
});
document.querySelectorAll('.btn-cancelar-respuesta').forEach(function (btn) {
  btn.addEventListener('click', function () { pfCancelarEdicion('respuesta-' + btn.dataset.respuestaId); });
});
document.querySelectorAll('.btn-guardar-respuesta').forEach(function (btn) {
  btn.addEventListener('click', function () {
    const id = btn.dataset.respuestaId;
    if (!editoresRespuestasEditar[id]) {
      alert('El editor de texto no cargó correctamente. Da clic en "Cancelar" e "Editar" de nuevo antes de guardar.');
      return;
    }
    if (editoresRespuestasEditar[id].bloquearSiHayCargasPendientes()) return;
    const contenido = editoresRespuestasEditar[id].sincronizar();
    fetch('backend/editar_respuesta.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ respuesta_id: id, contenido: contenido, csrf_token: CSRF_TOKEN })
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data.success) {
          document.getElementById('cuerpo-respuesta-' + id).innerHTML = data.contenido_html;
          const btnHist = document.getElementById('btn-historial-respuesta-' + id);
          if (btnHist) btnHist.classList.remove('d-none');
          if (borradoresRespuestasEditar[id]) borradoresRespuestasEditar[id].limpiar();
          pfCancelarEdicion('respuesta-' + id);
          pfMostrarToast('Respuesta actualizada correctamente');
        } else {
          alert(data.message || 'No se pudo guardar la edición.');
        }
      })
      .catch(function () {
        alert('Error de conexión o sesión expirada. Recarga la página e intenta de nuevo.');
      });
  });
});

// bootstrap.bundle.min.js se carga en inc/footer.php, DESPUÉS de este bloque
// de script — instanciar el Modal aquí arriba (a nivel de script, no dentro
// de un click) lanzaría "bootstrap is not defined" y abortaría TODO lo que
// viene después en este mismo <script> (eliminar/cerrar/fijar tema, ver
// quién dio like, eliminar respuesta — ninguno llegaba a registrar su
// listener). Se crea de forma perezosa, mismo patrón que ya usan
// editorEditarTema/editoresRespuestasEditar más arriba.
let historialModal = null;
document.querySelectorAll('[data-historial-tipo]').forEach(function (btn) {
  btn.addEventListener('click', function () {
    const tipo = btn.dataset.historialTipo;
    const id = btn.dataset.historialId;
    const contenedor = document.getElementById('historialContenido');
    contenedor.innerHTML = '<p class="text-muted text-center py-4">Cargando…</p>';
    if (!historialModal) historialModal = new bootstrap.Modal(document.getElementById('historialModal'));
    historialModal.show();
    fetch('backend/historial.php?tipo=' + tipo + '&id=' + id)
      .then(function (r) { return r.json(); })
      .then(function (data) {
        contenedor.innerHTML = '';
        if (!data.success || !data.historial.length) {
          contenedor.innerHTML = '<p class="text-muted text-center py-4">No hay versiones anteriores.</p>';
          return;
        }
        data.historial.forEach(function (v, i) {
          const bloque = document.createElement('div');
          bloque.className = 'pb-3 mb-3' + (i < data.historial.length - 1 ? ' border-bottom' : '');

          const meta = document.createElement('div');
          meta.className = 'text-muted small mb-2';
          meta.textContent = 'Editado por ' + v.username_cache + ' — ' + v.editado_en;
          bloque.appendChild(meta);

          if (v.titulo_anterior) {
            const tit = document.createElement('div');
            tit.className = 'fw-bold mb-2';
            tit.textContent = v.titulo_anterior;
            bloque.appendChild(tit);
          }

          const cont = document.createElement('div');
          cont.className = 'pf-forum-post-body';
          cont.innerHTML = v.contenido_anterior;
          bloque.appendChild(cont);

          contenedor.appendChild(bloque);
        });
      })
      .catch(function () {
        contenedor.innerHTML = '<p class="text-danger text-center py-4">No se pudo cargar el historial. Intenta de nuevo.</p>';
      });
  });
});

let likesModal = null;
document.querySelectorAll('[data-likes-tipo]').forEach(function (btn) {
  btn.addEventListener('click', function () {
    const tipo = btn.dataset.likesTipo;
    const id = btn.dataset.likesId;
    const contenedor = document.getElementById('likesContenido');
    contenedor.innerHTML = '<p class="text-muted text-center py-4">Cargando…</p>';
    if (!likesModal) likesModal = new bootstrap.Modal(document.getElementById('likesModal'));
    likesModal.show();
    fetch('backend/likes_lista.php?tipo=' + tipo + '&id=' + id)
      .then(function (r) { return r.json(); })
      .then(function (data) {
        contenedor.innerHTML = '';
        if (!data.success || !data.likes.length) {
          contenedor.innerHTML = '<p class="text-muted text-center py-4">Nadie le ha dado like todavía.</p>';
          return;
        }
        const lista = document.createElement('ul');
        lista.className = 'list-unstyled mb-0';
        data.likes.forEach(function (l) {
          const item = document.createElement('li');
          item.className = 'py-1';
          item.textContent = l.username_cache;
          lista.appendChild(item);
        });
        contenedor.appendChild(lista);
      })
      .catch(function () {
        contenedor.innerHTML = '<p class="text-danger text-center py-4">No se pudo cargar la lista. Intenta de nuevo.</p>';
      });
  });
});

document.querySelectorAll('.btn-eliminar-respuesta').forEach(function (btn) {
  btn.addEventListener('click', function () {
    if (!confirm('¿Enviar esta respuesta a la papelera? Un admin la revisará; si nadie hace nada en 15 días se borra sola.')) return;
    const id = btn.dataset.respuestaId;
    fetch('backend/moderar.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ respuesta_id: id, accion: 'eliminar_respuesta', csrf_token: CSRF_TOKEN })
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data.success) {
          const tarjeta = document.getElementById('respuesta-' + id);
          const hilo = tarjeta.closest('[data-hilo]');
          (tarjeta.closest('.pf-respuesta-envoltura') || tarjeta).remove();
          if (hilo) pfActualizarHilo(hilo);
        } else {
          alert(data.message || 'No se pudo enviar a la papelera.');
        }
      })
      .catch(function () {
        alert('Error de conexión. Intenta de nuevo.');
      });
  });
});

<?php if ($esAdmin): ?>
document.querySelectorAll('.pf-forum-mod-actions button').forEach(function (btn) {
  btn.addEventListener('click', function () {
    const accion = btn.dataset.accion;
    if (accion === 'eliminar' && !confirm('¿Eliminar este tema y todas sus respuestas? No se puede deshacer.')) return;

    fetch('backend/moderar.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ tema_id: TEMA_ID, accion: accion, csrf_token: CSRF_TOKEN })
    })
      .then(r => r.json())
      .then(data => {
        if (!data.success) {
          alert(data.message || 'No se pudo completar la acción.');
          return;
        }
        // Eliminar sí necesita salir del tema (ya no existe); fijar/cerrar se
        // reflejan en la misma página sin recargar — el estado nuevo se
        // deduce de qué acción se acaba de ejecutar, sin pedirle al backend
        // que lo repita.
        if (accion === 'eliminar') {
          window.location.href = data.redirect || 'index.php';
          return;
        }
        if (accion === 'fijar' || accion === 'desfijar') {
          const fijado = accion === 'fijar';
          document.getElementById('badge-fijado').classList.toggle('d-none', !fijado);
          const btnFijar = document.getElementById('btn-fijar');
          btnFijar.dataset.accion = fijado ? 'desfijar' : 'fijar';
          btnFijar.innerHTML = '<i class="bi bi-pin-angle"></i> ' + (fijado ? 'Quitar fijado' : 'Fijar');
        } else if (accion === 'cerrar' || accion === 'reabrir') {
          const cerrado = accion === 'cerrar';
          document.getElementById('badge-cerrado').classList.toggle('d-none', !cerrado);
          const btnCerrar = document.getElementById('btn-cerrar');
          btnCerrar.dataset.accion = cerrado ? 'reabrir' : 'cerrar';
          btnCerrar.innerHTML = '<i class="bi bi-lock"></i> ' + (cerrado ? 'Reabrir' : 'Cerrar');
        } else if (accion === 'ocultar' || accion === 'mostrar') {
          const oculto = accion === 'ocultar';
          document.getElementById('badge-oculto').classList.toggle('d-none', !oculto);
          const btnOcultar = document.getElementById('btn-ocultar');
          btnOcultar.dataset.accion = oculto ? 'mostrar' : 'ocultar';
          btnOcultar.innerHTML = '<i class="bi bi-eye-slash"></i> ' + (oculto ? 'Mostrar' : 'Ocultar');
          pfMostrarToast(oculto ? 'Tema oculto — ya no aparece en el foro' : 'Tema visible de nuevo en el foro');
        }
      })
      .catch(() => {
        alert('Error de conexión. Intenta de nuevo.');
      });
  });
});
<?php endif; ?>
</script>

<div class="modal fade" id="modalVistaPreviaForo" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-scrollable modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Vista previa</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body">
        <h4 id="vistaPreviaTitulo" class="mb-3"></h4>
        <div class="pf-forum-post-body" id="vistaPreviaContenido"></div>
      </div>
    </div>
  </div>
</div>

<?php if ($hayPropuestaEvidencia): ?>
<div class="modal fade" id="modalProponerEvidencia" tabindex="-1" aria-labelledby="tituloProponerEvidencia" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <form id="formProponerEvidencia">
      <div class="modal-header"><h5 class="modal-title" id="tituloProponerEvidencia">Proponer como evidencia</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
      <div class="modal-body">
        <p class="small text-muted">La propuesta aparecerá pendiente en «Experiencias y aprendizajes» de la autora. Solo se añade si ella la acepta, y aceptarla no te da acceso: compartirla es decisión suya.</p>
        <input type="hidden" name="origen_tipo"><input type="hidden" name="origen_id">
        <label class="form-label small fw-semibold" for="propCategoria">Tipo de evidencia</label>
        <select class="form-select mb-2" id="propCategoria" name="categoria"><option value="linea_meta">Línea de meta</option><option value="revision">Evaluación por revisión</option></select>
        <label class="form-label small fw-semibold" for="propCriterio">Criterio con que la revisaste</label>
        <textarea class="form-control mb-2" id="propCriterio" name="criterio" rows="2" maxlength="1000" required></textarea>
        <label class="form-label small fw-semibold" for="propResultado">Resultado de tu revisión</label>
        <select class="form-select mb-2" id="propResultado" name="resultado"><option value="pendiente">Pendiente de evaluación</option><option value="logrado">Logrado</option><option value="parcial">Parcial</option><option value="no_demostrado">No demostrado</option></select>
        <label class="form-label small fw-semibold" for="propNota">Nota para la estudiante <span class="fw-normal text-muted">(opcional)</span></label>
        <textarea class="form-control" id="propNota" name="nota" rows="2" maxlength="1000"></textarea>
        <div class="small text-danger mt-2" data-prop-error aria-live="polite"></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn fw-bold" style="background:var(--pf-accent);color:#fff;">Enviar propuesta</button></div>
    </form>
  </div></div>
</div>
<script>
(function () {
  var modalEl = document.getElementById('modalProponerEvidencia');
  var form = document.getElementById('formProponerEvidencia');
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-proponer-evidencia]'); if (!b) return;
    form.reset();
    form.origen_tipo.value = b.dataset.origenTipo; form.origen_id.value = b.dataset.origenId;
    form.querySelector('[data-prop-error]').textContent = '';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
  });
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var datos = new URLSearchParams(new FormData(form));
    datos.set('accion', 'proponer'); datos.set('csrf_token', CSRF_TOKEN);
    var btn = form.querySelector('[type=submit]'); btn.disabled = true;
    fetch(<?= json_encode(BASE_URL . '/backend/evidencias_api.php') ?>, { method: 'POST', credentials: 'same-origin', body: datos })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        btn.disabled = false;
        if (!d.success) { form.querySelector('[data-prop-error]').textContent = d.message || 'No se pudo enviar.'; return; }
        bootstrap.Modal.getInstance(modalEl).hide();
        if (window.jQuery && jQuery.notify) jQuery.notify(d.message, 'success'); else alert(d.message);
      })
      .catch(function () { btn.disabled = false; form.querySelector('[data-prop-error]').textContent = 'Error de red. Intenta de nuevo.'; });
  });
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/inc/footer.php'; ?>

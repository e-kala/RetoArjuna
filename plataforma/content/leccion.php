<?php
require_once __DIR__ . '/../backend/audio_progreso.php';
require_once __DIR__ . '/../backend/leccion_checks.php';
require_once __DIR__ . '/../backend/audio_marcadores.php';
require_once __DIR__ . '/../backend/eventos_recurrentes.php';
require_once __DIR__ . '/../backend/leccion_instrumento.php';
require_once __DIR__ . '/../backend/sesiones_evento.php';
require_once __DIR__ . '/_contenido_like.php';
eventos_recurrentes_asegurar_esquema($conn);
lecciones_grabaciones_asegurar_esquema($conn);
sesiones_evento_asegurar_esquema($conn);
// Una lección pertenece a un curso O a un evento (nunca ambos) — ver
// schema_lecciones_compartidas.sql. Esto permite que "Convertir a evento"
// reasigne las lecciones existentes sin perder el contenido.
//
// Desde el editor unificado (panel/admin/leccion_form.php), todo el
// contenido que no es quiz vive en un solo campo HTML (contenido_texto),
// con audios protegidos referenciados por data-audio-id — se hidratan aquí
// al reproductor real, nunca se reconstruyen aparte en otro lugar.
function pf_hidratar_audios_embebidos(
    string $html,
    bool $esPreview,
    array $progresoAudios = [],
    array $marcadoresAudios = [],
    bool $autenticado = false,
    bool $esAdmin = false
): string
{
    return preg_replace_callback(
        '/<div class="pf-audio-embed" data-audio-id="(\d+)"[^>]*>.*?<\/div>/s',
        function (array $m) use ($esPreview, $progresoAudios, $marcadoresAudios, $autenticado, $esAdmin): string {
            $audioId = (int) $m[1];
            $progreso = $progresoAudios[$audioId] ?? null;
            $posicionInicial = $progreso && !$progreso['finalizado'] ? (int) $progreso['posicion_seg'] : 0;
            $marcadores = $marcadoresAudios[$audioId] ?? [];
            $marcadoresJson = htmlspecialchars(
                json_encode($marcadores, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ENT_QUOTES,
                'UTF-8'
            );
            ob_start();
            ?>
            <div class="pf-audio-player" data-audio-id="<?= $audioId ?>" data-posicion-inicial="<?= $posicionInicial ?>"
              data-marcadores="<?= $marcadoresJson ?>" data-autenticado="<?= $autenticado ? '1' : '0' ?>"
              data-admin="<?= $esAdmin ? '1' : '0' ?>" data-marcadores-endpoint="<?= htmlspecialchars(BASE_URL . '/backend/audio_marcador_guardar.php', ENT_QUOTES) ?>"
              data-csrf="<?= htmlspecialchars(csrf_token(), ENT_QUOTES) ?>" <?= $esPreview ? 'data-preview="1"' : '' ?>>
              <button type="button" class="pf-audio-player-boton btn-cargar-audio" data-audio-id="<?= $audioId ?>" <?= $esPreview ? 'data-preview="1"' : '' ?> aria-label="Reproducir audio">
                <i class="bi bi-play-fill"></i>
              </button>
              <div class="pf-audio-player-cuerpo">
                <?php
                // Dónde se quedó el usuario la última vez (se guarda al pausar, cada
                // pocos segundos y al salir): se marca en la barra y se avisa.
                $duracionGuardada = $progreso ? (int) $progreso['duracion_seg'] : 0;
                $pctRetomar = $posicionInicial > 0 && $duracionGuardada > 0 ? min(100, round($posicionInicial / $duracionGuardada * 100, 2)) : 0;
                $textoRetomar = floor($posicionInicial / 60) . ':' . str_pad((string) ($posicionInicial % 60), 2, '0', STR_PAD_LEFT);
                ?>
                <div class="pf-audio-player-barra" role="slider" aria-label="Progreso del audio" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) $pctRetomar ?>" tabindex="0">
                  <div class="pf-audio-player-barra-relleno" style="width:<?= $pctRetomar ?>%"></div>
                  <div class="pf-audio-marcadores-pistas"></div>
                  <?php if ($pctRetomar > 0): ?><div class="pf-audio-retomar-pista" style="left:<?= $pctRetomar ?>%" title="Aquí te quedaste"></div><?php endif; ?>
                </div>
                <div class="pf-audio-player-tiempos">
                  <span class="pf-audio-player-actual"><?= $textoRetomar ?></span>
                  <span class="pf-audio-player-total"><?= $duracionGuardada > 0 ? floor($duracionGuardada / 60) . ':' . str_pad((string) ($duracionGuardada % 60), 2, '0', STR_PAD_LEFT) : '&nbsp;' ?></span>
                </div>
                <?php if ($posicionInicial > 0): ?>
                  <div class="pf-audio-retomar" role="status">
                    <i class="bi bi-bookmark-fill" aria-hidden="true"></i>
                    <span>Te quedaste en <strong><?= $textoRetomar ?></strong>. Al reproducir, continúas desde ahí.</span>
                    <button type="button" class="pf-audio-desde-inicio">Empezar desde el inicio</button>
                  </div>
                <?php endif; ?>
                <div class="pf-audio-player-controles" aria-label="Controles de reproduccion">
                  <button type="button" class="pf-audio-salto" data-segundos="-30" disabled aria-label="Retroceder 30 segundos"><i class="bi bi-arrow-counterclockwise"></i><span>30 s</span></button>
                  <button type="button" class="pf-audio-salto" data-segundos="-5" disabled aria-label="Retroceder 5 segundos"><i class="bi bi-arrow-counterclockwise"></i><span>5 s</span></button>
                  <button type="button" class="pf-audio-salto" data-segundos="5" disabled aria-label="Avanzar 5 segundos"><span>5 s</span><i class="bi bi-arrow-clockwise"></i></button>
                  <button type="button" class="pf-audio-salto" data-segundos="30" disabled aria-label="Avanzar 30 segundos"><span>30 s</span><i class="bi bi-arrow-clockwise"></i></button>
                  <label class="pf-audio-velocidad-label">Velocidad
                    <select class="pf-audio-velocidad" disabled aria-label="Velocidad de reproduccion">
                      <option value="0.75">0.75x</option>
                      <option value="1" selected>1x</option>
                      <option value="1.25">1.25x</option>
                      <option value="1.5">1.5x</option>
                      <option value="1.75">1.75x</option>
                      <option value="2">2x</option>
                    </select>
                  </label>
                  <?php if ($autenticado): ?>
                    <button type="button" class="pf-audio-marcador-agregar" disabled><i class="bi bi-bookmark-plus"></i> Añadir marcador</button>
                  <?php endif; ?>
                  <button type="button" class="pf-audio-fijar-toggle" aria-pressed="false" aria-label="Fijar reproductor al hacer scroll" title="Fijar reproductor al hacer scroll"><i class="bi bi-pin-angle"></i></button>
                </div>
                <div class="pf-audio-marcadores-panel">
                  <div class="pf-audio-marcadores-lista" aria-live="polite"></div>
                  <?php if ($autenticado): ?>
                    <form class="pf-audio-marcador-form" hidden>
                      <input type="hidden" name="marcador_id" value="">
                      <div class="pf-audio-marcador-form-fila">
                        <label>Segundo
                          <input type="number" name="posicion_seg" min="0" max="604800" step="1" required>
                        </label>
                        <span class="pf-audio-marcador-tiempo"></span>
                        <?php if ($esAdmin): ?>
                          <label>Visibilidad
                            <select name="alcance">
                              <option value="publico">Para todos</option>
                              <option value="personal">Solo para mí</option>
                            </select>
                          </label>
                        <?php else: ?>
                          <input type="hidden" name="alcance" value="personal">
                        <?php endif; ?>
                      </div>
                      <label>Título
                        <input type="text" name="titulo" maxlength="120" placeholder="Ej. Idea clave">
                      </label>
                      <label>Anotación
                        <textarea name="nota" maxlength="2000" rows="2" placeholder="Escribe una nota sobre este momento"></textarea>
                      </label>
                      <div class="pf-audio-marcador-form-acciones">
                        <button type="submit" class="btn btn-sm" style="background:var(--pf-accent,#f7931e);color:#fff;">Guardar marcador</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary pf-audio-marcador-cancelar">Cancelar</button>
                      </div>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
              <audio class="d-none" controlsList="nodownload noremoteplayback" oncontextmenu="return false;" preload="none"></audio>
            </div>
            <?php
            return (string) ob_get_clean();
        },
        $html
    );
}

function pf_url_adjunto_leccion_protegido(string $url, int $leccionId, string $nombrePublico = ''): string
{
    $ruta = (string) parse_url(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'), PHP_URL_PATH);
    if (!preg_match('~/uploads/lecciones_adjuntos/([a-f0-9]{32}\.[a-z0-9]+)$~i', $ruta, $m)) {
        return $url;
    }

    $query = 'leccion_id=' . $leccionId . '&archivo=' . rawurlencode($m[1]);
    // El nombre público viaja aquí solo para que la descarga use un nombre
    // de archivo legible en vez del hash aleatorio en disco — leccion_adjunto.php
    // lo sanea de nuevo y solo lo usa como etiqueta, nunca para localizar el
    // archivo real (eso sigue siendo el hash validado contra contenido_texto).
    if ($nombrePublico !== '') {
        $query .= '&nombre=' . rawurlencode($nombrePublico);
    }

    return BASE_URL . '/backend/leccion_adjunto.php?' . $query;
}

function pf_hidratar_pdfs_embebidos(string $html, int $leccionId): string
{
    $renderPdf = static function (string $url, string $nombre) use ($leccionId): string {
        $nombre = trim($nombre) ?: 'Documento PDF';
        $url = pf_url_adjunto_leccion_protegido($url, $leccionId, $nombre);
        $urlHtml = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        $nombreHtml = htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8');
        // El documento NO se carga solo (pf-pdf-leccion-pendiente): una
        // lección puede tener varios PDFs (ej. versión móvil y versión PC) y
        // cargarlos todos de entrada gastaría los datos de los que el
        // usuario nunca pide ver. El bloque es un <details> tipo acordeón de
        // Bootstrap 5.3.5 — al abrirlo (evento "toggle" con open=true) se
        // inserta el visor real y arranca PDF.js (ver script más abajo), sin
        // necesidad de un botón "Mostrar documento" aparte.
        return '<details class="pf-pdf-leccion pf-pdf-leccion-pendiente accordion-item">'
            . '<summary class="accordion-header pf-pdf-leccion-cabecera"><strong><i class="bi bi-file-earmark-pdf"></i> ' . $nombreHtml . '</strong>'
            . '<svg class="accordion-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m2 5 6 6 6-6"/></svg>'
            . '<div class="pf-pdf-leccion-acciones"><button type="button" class="btn btn-sm btn-outline-dark pf-pdf-ampliar" aria-pressed="false" hidden><i class="bi bi-arrows-fullscreen"></i> <span>Ampliar</span></button>'
            . '<button type="button" class="btn btn-sm btn-outline-dark pf-pdf-descargar-relleno" disabled hidden><i class="bi bi-download"></i> <span>Descargar PDF rellenado</span></button></div></summary>'
            . '<div class="accordion-body pf-pdf-leccion-cuerpo">'
            . '<p class="pf-pdf-leccion-respaldo mb-2">Se carga solo al abrir este bloque, para no gastar datos de más.</p>'
            . '<div class="pf-pdf-leccion-visor" hidden data-pdf-url="' . $urlHtml . '" data-pdf-nombre="' . $nombreHtml . '">'
            . '<div class="pf-pdf-leccion-estado" role="status" aria-live="polite"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Cargando documento…</div>'
            . '<div class="pf-pdf-leccion-lienzo"><div class="pf-pdf-pagina-capa">'
            . '<canvas hidden aria-label="Página del documento ' . $nombreHtml . '"></canvas>'
            . '<div class="annotationLayer pf-pdf-anotaciones" aria-label="Campos editables del documento"></div>'
            . '</div></div>'
            . '<div class="pf-pdf-leccion-controles" hidden><button type="button" class="btn btn-sm btn-outline-dark pf-pdf-anterior"><i class="bi bi-chevron-left"></i> Anterior</button>'
            . '<span class="pf-pdf-pagina" aria-live="polite">Página 1</span>'
            . '<button type="button" class="btn btn-sm btn-outline-dark pf-pdf-siguiente">Siguiente <i class="bi bi-chevron-right"></i></button></div>'
            . '</div>'
            . '<p class="pf-pdf-leccion-respaldo pf-pdf-leccion-respaldo-activa" hidden>La descarga incluirá los campos que rellenes en este visor.</p>'
            . '</div>'
            . '</details>';
    };

    // Compatibilidad con PDFs que el editor anterior guardó como un enlace
    // normal: también se convierten en visor sin tener que volverlos a subir.
    $html = preg_replace_callback(
        '~<a\b[^>]*href="([^"]+\.pdf(?:\?[^"#]*)?)"[^>]*>(.*?)</a>~si',
        static function (array $m) use ($renderPdf): string {
            $url = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $nombre = trim(strip_tags(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            $nombre = preg_replace('/^\s*📎\s*/u', '', $nombre);
            if ($nombre === '') $nombre = basename((string) parse_url($url, PHP_URL_PATH));
            return $renderPdf($url, $nombre);
        },
        $html
    );

    return preg_replace_callback(
        '~<div\b(?=[^>]*class="[^"]*\bpf-pdf-embed\b[^"]*")([^>]*)>.*?</div>~si',
        static function (array $m) use ($renderPdf): string {
            preg_match('~\bdata-pdf-url="([^"]+)"~i', $m[1], $urlMatch);
            preg_match('~\bdata-pdf-name="([^"]*)"~i', $m[1], $nombreMatch);
            $url = html_entity_decode($urlMatch[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $nombre = html_entity_decode($nombreMatch[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8') ?: 'Documento PDF';
            if ($url === '') return $m[0];
            return $renderPdf($url, $nombre);
        },
        $html
    );
}

function pf_hidratar_contenido_leccion(
    string $html,
    bool $esPreview,
    array $progresoAudios = [],
    int $leccionId = 0,
    array $marcadoresAudios = [],
    bool $autenticado = false,
    bool $esAdmin = false
): string
{
    return pf_hidratar_pdfs_embebidos(
        pf_hidratar_audios_embebidos($html, $esPreview, $progresoAudios, $marcadoresAudios, $autenticado, $esAdmin),
        $leccionId
    );
}

$leccionId = (int) ($_GET['id'] ?? 0);

$stmt = $conn->prepare(
    'SELECT l.*,
            c.titulo AS curso_titulo, c.slug AS curso_slug,
            e.titulo AS evento_titulo, e.slug AS evento_slug, e.solo_miembros,
            e.gratuito AS evento_gratuito, e.incluido_membresia AS evento_incluido_membresia,
            e.recurrencia_activa AS evento_recurrencia_activa,
            e.ubicacion AS evento_ubicacion
     FROM lecciones l
     LEFT JOIN cursos c ON c.id = l.curso_id
     LEFT JOIN eventos e ON e.id = l.evento_id
     WHERE l.id = ?'
);
$stmt->bind_param('i', $leccionId);
$stmt->execute();
$leccion = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$leccion) {
    echo '<div class="container" style="margin-top:143px;"><p>Lección no encontrada.</p></div>';
    return;
}

$usuario = current_user();
$esAdmin = $usuario && $usuario['rol'] === 'admin';
// Un admin puede ver el resultado real de un borrador sin publicarlo ni
// necesitar estar inscrito — ver el botón "Vista previa" del editor.
$esPreview = $esAdmin && ($_GET['preview'] ?? '') === '1';

// Un borrador nunca es visible fuera de la vista previa de admin, sin
// importar inscripción/vista previa de demo — todavía se está editando.
if ($leccion['estado_publicacion'] === 'borrador' && !$esPreview) {
    echo '<div class="container" style="margin-top:143px;"><p>Esta lección todavía no está disponible.</p></div>';
    return;
}

$esDeCurso = $leccion['curso_id'] !== null;
$padreId = (int) ($esDeCurso ? $leccion['curso_id'] : $leccion['evento_id']);
$padreSlug = $esDeCurso ? $leccion['curso_slug'] : $leccion['evento_slug'];
$padreTitulo = $esDeCurso ? $leccion['curso_titulo'] : $leccion['evento_titulo'];
$volverAccion = $esDeCurso ? 'curso' : 'evento';

if ($esDeCurso) {
    $tieneAcceso = $usuario ? usuario_tiene_acceso_curso($usuario['id'], $padreId) : false;
} else {
    // El acceso real a un evento es "está inscrito o pagó" (ver
    // usuario_esta_inscrito_evento, que ya reconoce la inscripción gratis
    // por membresía) — ya no basta con "es miembro" sin más, porque eso daba
    // acceso a CUALQUIER evento en vez de solo a los que el miembro se
    // inscribió (ver evento_detalle.php, que ahora exige el mismo paso
    // explícito de inscripción antes de desbloquear el contenido).
    $tieneAcceso = $usuario && usuario_esta_inscrito_evento($usuario['id'], $padreId);
}
$esDemo = (int) $leccion['vista_previa'] === 1;
$tieneAcceso = $tieneAcceso || $esPreview;

if (!$tieneAcceso && !$esDemo) {
    // Sin sesión (ej. alguien abre una liga compartida de la lección): antes
    // rebotaba a la página del curso/evento —o a su landing— y se perdía el
    // contexto. Ahora va a iniciar sesión con volver = esta misma lección;
    // al entrar regresa aquí y, si aun así no tiene acceso, sigue el camino
    // de siempre (detalle/checkout). Ver FLUJO_SESION_REDIRECCIONES.md, flujo H.
    if (!$usuario) {
        header('Location: ' . BASE_URL . '/index.php?action=ingreso&motivo=leccion&volver=' . urlencode((string) $_SERVER['REQUEST_URI']));
        exit;
    }
    if (!$esDeCurso) {
        $esMiembro = $usuario && usuario_tiene_membresia_activa($usuario['id']);
        $soloMiembros = (int) ($leccion['solo_miembros'] ?? 0) === 1;
        $incluidoMembresia = (int) ($leccion['evento_incluido_membresia'] ?? 0) === 1;
        $soloMiembrosBloqueado = $soloMiembros && !$esMiembro;
        $puedeAccederGratis = (int) ($leccion['evento_gratuito'] ?? 0) === 1
            || (($soloMiembros || $incluidoMembresia) && $esMiembro);

        // Si ya está logueado, el evento no tiene ningún camino gratuito
        // para él (ni exclusivo-bloqueado, que tampoco se resuelve
        // comprando), lo mandamos directo a pagar en vez de rebotarlo a la
        // página del evento — así "Siguiente" desde la demo lleva directo a
        // la pantalla de compra si eso es lo único que falta.
        if ($usuario && !$soloMiembrosBloqueado && !$puedeAccederGratis) {
            header('Location: ' . BASE_URL . '/backend/pagos/checkout.php?evento_id=' . $padreId);
            exit;
        }
    }
    header('Location: ' . BASE_URL . '/index.php?action=' . $volverAccion . '&slug=' . urlencode($padreSlug));
    exit;
}

$progresoAudios = $usuario ? audio_progreso_de_leccion($conn, (int) $usuario['id'], $leccionId) : [];
$marcadoresAudios = audio_marcadores_de_leccion(
    $conn,
    $leccionId,
    $usuario ? (int) $usuario['id'] : null,
    (bool) $esAdmin
);

$esGrabacionesLeccion = !$esDeCurso && (int) ($leccion['evento_recurrencia_activa'] ?? 0) === 1;
// Evento normal: cada lección es una sesión en vivo (fecha, Zoom, grabación;
// ver backend/sesiones_evento.php y el editor panel/admin/leccion_form.php).
$esSesionLeccion = !$esDeCurso && !$esGrabacionesLeccion;
$nombreLeccion = $esSesionLeccion ? 'sesión' : 'lección';
$sesionInicio = $esSesionLeccion ? ($leccion['sesion_inicio'] ?? null) : null;
$sesionFin = $esSesionLeccion ? ($leccion['sesion_fin'] ?? null) : null;
$sesionEstado = '';
$sesionCuenta = '';
if ($sesionInicio) {
    $tsIni = strtotime($sesionInicio);
    $tsFin = $sesionFin ? strtotime($sesionFin) : $tsIni + 2 * 3600;
    $ahoraSesion = time();
    if ($ahoraSesion < $tsIni) {
        $sesionEstado = 'proxima';
        $faltan = $tsIni - $ahoraSesion;
        // Días de calendario (hora de CDMX): del 1 al 12 de diciembre son 11 días.
        $dias = (int) (new DateTimeImmutable(date('Y-m-d', $tsIni)))->diff(new DateTimeImmutable(date('Y-m-d', $ahoraSesion)))->days;
        if ($dias >= 2) {
            $sesionCuenta = 'Comienza en ' . $dias . ' días';
        } elseif ($dias === 1 && $faltan >= 3 * 3600) {
            $sesionCuenta = 'Comienza mañana';
        } elseif ($faltan >= 3600) {
            $horas = (int) floor($faltan / 3600);
            $sesionCuenta = 'Comienza en ' . $horas . ' hora' . ($horas === 1 ? '' : 's');
        } else {
            $sesionCuenta = 'Comienza en ' . max(1, (int) ceil($faltan / 60)) . ' min';
        }
    } elseif ($ahoraSesion <= $tsFin) {
        $sesionEstado = 'en_vivo';
        $sesionCuenta = 'En vivo ahora';
    } else {
        $sesionEstado = 'finalizada';
    }
}
// Zoom propio de la sesión o, si no tiene, el del evento (cuando la ubicación es un enlace).
$sesionZoom = trim((string) ($leccion['zoom_url'] ?? ''));
if ($sesionZoom === '' && preg_match('~^https?://\S+$~i', trim((string) ($leccion['evento_ubicacion'] ?? '')))) {
    $sesionZoom = trim((string) $leccion['evento_ubicacion']);
}
$sesionGrabacion = $esSesionLeccion ? sesiones_grabacion_embed((string) ($leccion['grabacion_url'] ?? '')) : ['tipo' => '', 'url' => ''];
$ordenHermanas = $esGrabacionesLeccion ? 'COALESCE(fecha_sesion, DATE(created_at)) DESC, orden DESC' : 'orden';
// Sesiones de un evento: se listan TODAS (también las que siguen en
// borrador, como «Próximamente», sin enlace) para que se lea «Sesión 1 de 9»
// aunque las siguientes todavía no se publiquen. Anterior/Siguiente solo
// saltan entre las publicadas.
$filtroPublicadas = $esSesionLeccion ? '' : ' AND estado_publicacion = "publicado"';
$stmt = $esDeCurso
    ? $conn->prepare('SELECT id, titulo, fecha_sesion, created_at, estado_publicacion FROM lecciones WHERE curso_id = ? AND estado_publicacion = "publicado" ORDER BY orden')
    : $conn->prepare("SELECT id, titulo, fecha_sesion, created_at, estado_publicacion FROM lecciones WHERE evento_id = ?$filtroPublicadas ORDER BY $ordenHermanas");
$stmt->bind_param('i', $padreId);
$stmt->execute();
$hermanas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$indiceActual = null;
foreach ($hermanas as $i => $h) {
    if ((int) $h['id'] === $leccionId) {
        $indiceActual = $i;
        break;
    }
}
$hermanasNav = array_values(array_filter($hermanas, static fn($h) => $h['estado_publicacion'] === 'publicado' || (int) $h['id'] === $leccionId));
$indiceNav = null;
foreach ($hermanasNav as $i => $h) {
    if ((int) $h['id'] === $leccionId) { $indiceNav = $i; break; }
}
$anterior = $indiceNav !== null && $indiceNav > 0 ? $hermanasNav[$indiceNav - 1] : null;
$siguiente = $indiceNav !== null && $indiceNav < count($hermanasNav) - 1 ? $hermanasNav[$indiceNav + 1] : null;

// Progreso de TODAS las hermanas (no solo la actual) — para marcar cada
// lección ya completada en el temario lateral, mismo criterio que
// curso_detalle.php/evento_detalle.php.
$completadasHermanas = [];
if ($usuario && $hermanas) {
    $stmt = $esDeCurso
        ? $conn->prepare('SELECT leccion_id FROM progreso WHERE usuario_id = ? AND curso_id = ? AND completado = 1')
        : $conn->prepare('SELECT leccion_id FROM progreso WHERE usuario_id = ? AND evento_id = ? AND completado = 1');
    $stmt->bind_param('ii', $usuario['id'], $padreId);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $completadasHermanas[(int) $row['leccion_id']] = true;
    }
    $stmt->close();
}

$completada = false;
if ($usuario) {
    $stmt = $conn->prepare('SELECT completado FROM progreso WHERE usuario_id = ? AND leccion_id = ?');
    $stmt->bind_param('ii', $usuario['id'], $leccionId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $completada = $fila && (int) $fila['completado'] === 1;
}

$preguntasQuiz = [];
if ($leccion['tipo_contenido'] === 'quiz' && $tieneAcceso) {
    $stmt = $conn->prepare('SELECT * FROM quizzes WHERE leccion_id = ?');
    $stmt->bind_param('i', $leccionId);
    $stmt->execute();
    $quiz = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($quiz) {
        $stmt = $conn->prepare('SELECT * FROM quiz_preguntas WHERE quiz_id = ? ORDER BY orden');
        $stmt->bind_param('i', $quiz['id']);
        $stmt->execute();
        $preguntas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($preguntas as &$p) {
            $stmt = $conn->prepare('SELECT * FROM quiz_opciones WHERE pregunta_id = ? ORDER BY orden');
            $stmt->bind_param('i', $p['id']);
            $stmt->execute();
            $p['opciones'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
        unset($p);
        $preguntasQuiz = $preguntas;
    }
}

// Pestaña "Preguntas y respuestas" acotada a ESTA lección — ver
// curso_detalle.php/foro_temas_de() para el criterio completo. Solo tiene
// sentido con acceso real (o vista previa/demo, mismo gate que el resto de
// la página) — sin acceso no se llega ni siquiera hasta aquí (ver el
// redirect de más arriba).
require_once __DIR__ . '/../foro/backend/foro_helpers.php';
$cursoIdLeccion = $esDeCurso ? $padreId : null;
$eventoIdLeccion = $esDeCurso ? null : $padreId;
$temaExistenteId = foro_tema_ancla_de($cursoIdLeccion, $eventoIdLeccion, $leccionId, $leccion['foro_url']);
$respuestasLeccion = $temaExistenteId ? foro_respuestas_de($temaExistenteId) : [];
?>
<?php
$totalHermanas = count($hermanas);
$totalCompletadas = count($completadasHermanas);
$pctProgreso = $totalHermanas > 0 ? round($totalCompletadas / $totalHermanas * 100) : 0;
?>
<div class="pf-leccion-page">
  <div class="container" style="margin-top: 143px; margin-bottom: 60px;">
    <a href="?action=<?= $volverAccion ?>&slug=<?= urlencode($padreSlug) ?>" class="pf-leccion-volver d-inline-flex align-items-center gap-1 mb-3">
      <i class="bi bi-arrow-left"></i> <?= htmlspecialchars($padreTitulo) ?>
    </a>
    <?php if ($leccion['estado_publicacion'] === 'borrador'): ?>
      <div class="alert alert-warning">Estás viendo un borrador (vista previa de admin) — los alumnos todavía no pueden ver esta <?= $nombreLeccion ?>.</div>
    <?php endif; ?>

    <div class="pf-leccion-header">
      <div class="d-flex align-items-start flex-wrap gap-3">
        <div class="flex-grow-1">
          <?php if ((int) ($leccion['evento_recurrencia_activa'] ?? 0) === 1 && $leccion['fecha_sesion']): ?>
            <div class="pf-leccion-header-eyebrow">Grabación del <?= htmlspecialchars(date('d/m/Y', strtotime($leccion['fecha_sesion']))) ?></div>
          <?php elseif ($totalHermanas > 0): ?>
            <div class="pf-leccion-header-eyebrow"><?= $esSesionLeccion ? 'Sesión' : 'Lección' ?> <?= ($indiceActual ?? 0) + 1 ?> de <?= $totalHermanas ?></div>
          <?php endif; ?>
          <h1 class="pf-leccion-titulo"><?= htmlspecialchars($leccion['titulo']) ?><?php if ($completada): ?> <i class="bi bi-check-circle-fill text-success" title="Completada"></i><?php endif; ?></h1>
        </div>
        <div class="d-flex align-items-center gap-2">
          <?php pf_contenido_like_boton($conn, 'leccion', $leccionId, $usuario); ?>
          <?php if ($esAdmin): ?>
            <?php $parametroPadre = $leccion['evento_id'] ? 'evento_id=' . (int) $leccion['evento_id'] : 'curso_id=' . (int) $leccion['curso_id']; ?>
            <a href="panel/admin/leccion_form.php?<?= $parametroPadre ?>&id=<?= $leccionId ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-pencil-square"></i> Editar</a>
          <?php endif; ?>
          <?php if ($hermanas): ?>
            <button type="button" class="btn btn-outline-secondary btn-sm pf-detalle-toggle-sidebar" id="btnToggleTemario" aria-expanded="true" aria-controls="temarioSidebar">
              <i class="bi bi-list-ul"></i> Contenido
            </button>
          <?php endif; ?>
        </div>
      </div>
      <?php if ($totalHermanas > 0): ?>
        <div class="pf-leccion-progreso mt-3">
          <div class="progress" style="height:8px;">
            <div class="progress-bar" role="progressbar" style="width:<?= $pctProgreso ?>%;background:var(--pf-accent);" aria-valuenow="<?= $pctProgreso ?>" aria-valuemin="0" aria-valuemax="100"></div>
          </div>
          <span class="pf-leccion-progreso-texto"><?= $totalCompletadas ?> de <?= $totalHermanas ?> <?= $esGrabacionesLeccion ? 'grabaciones vistas' : ($esSesionLeccion ? 'sesiones completadas' : 'lecciones completadas') ?> (<?= $pctProgreso ?>%)</span>
        </div>
      <?php endif; ?>
    </div>

    <?php if ($sesionInicio): ?>
      <?php
      $sesionEtiqueta = ['proxima' => 'Próximo encuentro', 'en_vivo' => 'En vivo ahora', 'finalizada' => 'Sesión realizada'][$sesionEstado];
      $sesionColor = ['proxima' => '#4f7a3a', 'en_vivo' => '#c0392b', 'finalizada' => '#4f7a3a'][$sesionEstado];
      $dtIniSesion = pf_hora_dt((string) $sesionInicio);
      $dtFinSesion = $sesionFin ? pf_hora_dt((string) $sesionFin) : $dtIniSesion->modify('+2 hours');
      ?>
      <div class="pf-sesion-encuentro d-flex flex-wrap align-items-center gap-3 p-3 p-md-4 mb-4" id="sesionEncuentro"
        data-inicio="<?= htmlspecialchars($dtIniSesion->format(DATE_ATOM)) ?>" data-fin="<?= htmlspecialchars($dtFinSesion->format(DATE_ATOM)) ?>">
        <div class="pf-sesion-icono flex-shrink-0"><i class="bi bi-calendar3"></i></div>
        <div class="flex-grow-1 pf-sesion-datos" style="min-width:220px;">
          <span class="badge rounded-pill pf-sesion-badge mb-1" id="sesionBadge" style="background:<?= $sesionColor ?>;"><?= $sesionEtiqueta ?></span>
          <div class="fw-bold fs-5 lh-sm"><?= pf_hora_local((string) $sesionInicio, 'encuentro') ?></div>
          <div class="text-muted mt-1"><i class="bi bi-camera-video me-1"></i>Sesión en vivo<?= $sesionZoom !== '' ? ' por Zoom' : '' ?><?= !empty($leccion['duracion_min']) ? ' · ' . (int) $leccion['duracion_min'] . ' min' : '' ?></div>
        </div>
        <?php if ($sesionEstado === 'finalizada'): ?>
          <?php if ($sesionGrabacion['url'] !== ''): ?>
            <a href="#grabacionSesion" class="pf-sesion-cuenta fw-semibold text-decoration-none"><i class="bi bi-play-circle me-1"></i>Grabación disponible</a>
          <?php else: ?>
            <span class="pf-sesion-cuenta fw-semibold"><i class="bi bi-hourglass-split me-1"></i>Grabación en preparación</span>
          <?php endif; ?>
        <?php else: ?>
          <span class="pf-sesion-cuenta fw-semibold"><i class="bi bi-clock me-1"></i><span id="sesionCuenta"><?= htmlspecialchars($sesionCuenta) ?></span></span>
          <?php if ($tieneAcceso && $sesionZoom !== ''): ?>
            <a href="backend/sesion_zoom.php?id=<?= (int) $leccionId ?>" target="_blank" rel="noopener" id="sesionZoomBtn" class="btn <?= $sesionEstado === 'en_vivo' ? 'btn-success' : 'btn-outline-secondary bg-white' ?>" title="Abre la sala de Zoom de esta sesión">
              <span><?= $sesionEstado === 'en_vivo' ? 'Entrar a la sesión' : 'Ver acceso' ?></span> <i class="bi bi-box-arrow-up-right ms-1"></i>
            </a>
          <?php elseif (!$tieneAcceso): ?>
            <span class="small text-muted"><i class="bi bi-lock me-1"></i>El acceso a Zoom es para inscritos</span>
          <?php endif; ?>
        <?php endif; ?>
      </div>
      <script>
      // Cuenta regresiva en vivo hacia el encuentro (más de 1 día: días de calendario locales; menos: hh:mm:ss).
      (function () {
        var caja = document.getElementById('sesionEncuentro'), cuenta = document.getElementById('sesionCuenta');
        if (!caja || !cuenta) return;
        var ini = new Date(caja.dataset.inicio).getTime(), fin = new Date(caja.dataset.fin).getTime();
        var badge = document.getElementById('sesionBadge'), zoom = document.getElementById('sesionZoomBtn');
        var dos = function (n) { return (n < 10 ? '0' : '') + n; };
        function tick() {
          var ahora = Date.now();
          if (ahora < ini) {
            var falta = Math.floor((ini - ahora) / 1000);
            var dIni = new Date(ini), dHoy = new Date(ahora);
            var dias = Math.round((new Date(dIni.getFullYear(), dIni.getMonth(), dIni.getDate()) - new Date(dHoy.getFullYear(), dHoy.getMonth(), dHoy.getDate())) / 86400000);
            cuenta.textContent = falta >= 86400 && dias >= 2 ? 'Comienza en ' + dias + ' días'
              : falta >= 86400 ? 'Comienza mañana'
              : 'Comienza en ' + dos(Math.floor(falta / 3600)) + ':' + dos(Math.floor(falta % 3600 / 60)) + ':' + dos(falta % 60);
          } else if (ahora <= fin) {
            cuenta.textContent = 'En vivo ahora';
            if (badge) { badge.textContent = 'En vivo ahora'; badge.style.background = '#c0392b'; }
            if (zoom) { zoom.className = 'btn btn-success'; zoom.firstElementChild.textContent = 'Entrar a la sesión'; }
          } else {
            cuenta.textContent = 'La sesión terminó';
            if (badge) { badge.textContent = 'Sesión realizada'; badge.style.background = '#4f7a3a'; }
            if (zoom) zoom.remove();
            return;
          }
          setTimeout(tick, 1000);
        }
        tick();
      })();
      </script>
    <?php endif; ?>

    <?php
    $foroLeccionUrl = $leccion['foro_url']
        ? navbar_href($leccion['foro_url'], '../')
        : ($esDeCurso
            ? 'foro/curso.php?curso_id=' . $padreId . '&leccion_id=' . $leccionId
            : 'foro/evento.php?evento_id=' . $padreId . '&leccion_id=' . $leccionId);
    ?>
    <div class="pf-detalle-grid">
      <div class="pf-detalle-main">
        <div class="pf-leccion-card">
          <div class="pf-leccion-card-body">
            <?php ob_start(); ?>
            <?php if ($esSesionLeccion && ($sesionInicio || $sesionGrabacion['url'] !== '')): ?>
              <?php $verGrabacion = $sesionGrabacion['url'] !== '' && $tieneAcceso; ?>
              <section class="pf-sesion-grabacion-wrap mt-4 pt-4 border-top" id="grabacionSesion">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                  <h2 class="h4 fw-bold mb-0 me-2">Grabación de esta sesión</h2>
                  <span class="pf-sesion-cuenta small fw-semibold"><?php if ($sesionGrabacion['url'] !== ''): ?><i class="bi bi-play-circle me-1"></i>Grabación disponible<?php else: ?><i class="bi bi-info-circle me-1"></i><?= $sesionEstado === 'finalizada' ? 'En preparación' : 'Aún no disponible' ?><?php endif; ?></span>
                </div>
                <?php if ($verGrabacion): ?>
                  <div class="row g-3 align-items-center">
                    <div class="col-lg-8">
                      <div class="ratio ratio-16x9 rounded-3 overflow-hidden bg-dark">
                        <?php if ($sesionGrabacion['tipo'] === 'video'): ?>
                          <video id="grabacionReproductor" src="<?= htmlspecialchars($sesionGrabacion['url']) ?>" controls preload="metadata" playsinline></video>
                        <?php else: ?>
                          <iframe id="grabacionReproductor" src="<?= htmlspecialchars($sesionGrabacion['url']) ?>" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen loading="lazy" title="Grabación de <?= htmlspecialchars($leccion['titulo']) ?>"></iframe>
                        <?php endif; ?>
                      </div>
                    </div>
                    <div class="col-lg-4">
                      <p class="mb-3">Revive la sesión completa de <?= htmlspecialchars($leccion['titulo']) ?> y repasa sus ideas principales cuando lo necesites.</p>
                      <button type="button" class="btn pf-sesion-btn-reproducir" id="btnReproducirGrabacion"><i class="bi bi-play-circle me-1"></i>Reproducir grabación</button>
                    </div>
                  </div>
                  <script>
                  document.getElementById('btnReproducirGrabacion').addEventListener('click', function () {
                    var r = document.getElementById('grabacionReproductor');
                    if (!r) return;
                    if (r.tagName === 'VIDEO') { r.play().catch(function () {}); }
                    else if (!/[?&]autoplay=1/.test(r.src)) { r.src += (r.src.indexOf('?') < 0 ? '?' : '&') + 'autoplay=1'; }
                    r.scrollIntoView({ behavior: 'smooth', block: 'center' });
                  });
                  </script>
                <?php else: ?>
                  <div class="pf-sesion-grabacion d-flex flex-wrap align-items-center gap-3 p-3 p-md-4">
                    <div class="pf-sesion-icono flex-shrink-0"><i class="bi bi-play-btn"></i></div>
                    <p class="mb-0 text-muted flex-grow-1" style="min-width:200px;"><?= $sesionGrabacion['url'] !== '' ? 'La grabación está disponible para quienes están inscritos en el reto.' : ($sesionEstado === 'finalizada' ? 'Estamos preparando la grabación; aparecerá aquí, dentro de esta misma sesión.' : 'Después del encuentro estará disponible aquí, dentro de esta misma sesión.') ?></p>
                    <button type="button" class="btn btn-light border" disabled><i class="bi bi-lock me-1"></i><?= $sesionGrabacion['url'] !== '' ? 'Solo para inscritos' : 'Aún no disponible' ?></button>
                  </div>
                <?php endif; ?>
              </section>
            <?php endif; ?>
            <?php
            $htmlGrabacion = ob_get_clean();
            $posicionGrabacion = (string) ($leccion['grabacion_posicion'] ?? 'final');
            if ($leccion['tipo_contenido'] === 'quiz' || !isset(sesiones_grabacion_posiciones()[$posicionGrabacion])) $posicionGrabacion = 'final';
            $htmlContenidoLeccion = $leccion['tipo_contenido'] === 'quiz' ? '' : pf_hidratar_contenido_leccion(
                (string) $leccion['contenido_texto'],
                $esPreview,
                $progresoAudios,
                $leccionId,
                $marcadoresAudios,
                (bool) $usuario,
                (bool) $esAdmin
            );
            // Marcador [grabacion]: se sustituye la primera aparición (su
            // párrafo completo si está sola en una línea) y se borran las demás.
            $marcadorGrabacion = '~<(p|div)\b[^>]*>(?:\s|<(?:span|font|b|strong|em|i)\b[^>]*>|</(?:span|font|b|strong|em|i)>)*\[grabacion\](?:\s|<br\s*/?>|<(?:span|font|b|strong|em|i)\b[^>]*>|</(?:span|font|b|strong|em|i)>)*</\1>|\[grabacion\]~i';
            if ($posicionGrabacion === 'marcador') {
                $grabacionColocada = 0;
                $htmlContenidoLeccion = preg_replace_callback($marcadorGrabacion, function () use (&$grabacionColocada, $htmlGrabacion) {
                    return $grabacionColocada++ === 0 ? $htmlGrabacion : '';
                }, $htmlContenidoLeccion);
                if (!$grabacionColocada) $posicionGrabacion = 'final';
            } else {
                $htmlContenidoLeccion = preg_replace($marcadorGrabacion, '', $htmlContenidoLeccion);
            }
            if ($posicionGrabacion === 'inicio') echo preg_replace('~pf-sesion-grabacion-wrap mt-4 pt-4 border-top~', 'pf-sesion-grabacion-wrap mb-4 pb-4 border-bottom', $htmlGrabacion, 1);
            ?>
            <?php if ($leccion['tipo_contenido'] === 'quiz'): ?>
              <form id="quizForm">
                <?php foreach ($preguntasQuiz as $p): ?>
                  <div class="mb-3">
                    <p class="fw-bold"><?= htmlspecialchars($p['enunciado']) ?></p>
                    <?php foreach ($p['opciones'] as $o): ?>
                      <div class="form-check">
                        <input class="form-check-input" type="radio" name="pregunta_<?= (int) $p['id'] ?>" value="<?= (int) $o['id'] ?>" required>
                        <label class="form-check-label"><?= htmlspecialchars($o['texto']) ?></label>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endforeach; ?>
                <button type="submit" class="btn" style="background:#f7931e;color:#fff;">Enviar respuestas</button>
                <div id="quizResultado" class="mt-3"></div>
              </form>
            <?php else: ?>
              <div class="pf-contenido-html"><?= $htmlContenidoLeccion ?></div>
              <?php if (trim((string) $leccion['contenido_texto']) === ''): ?>
                <?php if (!$sesionInicio): ?><p class="text-muted">Esta <?= $nombreLeccion ?> todavía no tiene contenido.</p><?php endif; ?>
              <?php endif; ?>
            <?php endif; ?>

            <?php
            // La grabación va antes, después o en el marcador [grabacion] del
            // contenido, según «¿Dónde se muestra la grabación?» del editor.
            if ($posicionGrabacion === 'final') echo $htmlGrabacion;
            ?>

            <?php
            // Recursos interactivos de esta sesión (backend/leccion_recursos.php):
            // se abren en su propia página, que revalida el acceso.
            require_once __DIR__ . '/../backend/leccion_recursos.php';
            if ($tieneAcceso || $esDemo):
              foreach (leccion_recursos_de((int) $leccionId) as $claveRecurso => $recursoLeccion): ?>
              <section class="card border-0 shadow-sm mt-4 mb-3" style="background:#fff8e6">
                <div class="card-body d-flex flex-column flex-md-row align-items-md-center gap-3">
                  <div class="flex-grow-1">
                    <div class="small text-uppercase fw-bold" style="color:#b26b00;letter-spacing:.04em"><i class="bi bi-compass" aria-hidden="true"></i> Recurso interactivo</div>
                    <h2 class="h5 fw-bold mb-1 mt-1"><?= htmlspecialchars($recursoLeccion['titulo']) ?></h2>
                    <p class="text-muted small mb-0"><?= htmlspecialchars($recursoLeccion['descripcion']) ?></p>
                  </div>
                  <a class="btn fw-bold flex-shrink-0" style="background:#f7931e;color:#fff" href="<?= htmlspecialchars(leccion_recurso_url($claveRecurso)) ?>">Abrir recurso <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                </div>
              </section>
            <?php endforeach; endif; ?>

            <?php $pfTipoQuiz = 'leccion'; $pfContenidoQuizId = $leccionId; $pfQuizModal = true; include __DIR__ . '/_quiz_dinamico_contexto.php'; ?>

            <?php
            // Instrumento interactivo: solo si está activo y el usuario tiene acceso
            // (o es vista previa/demo). Sin sesión se muestra el aviso de login.
            $instrumentoLeccion = leccion_instrumento_obtener_por_leccion($conn, (int) $leccionId);
            $enlaceInstrumento = ($_GET['instrumento'] ?? '') === '1';
            $revisionInstrumento = $enlaceInstrumento && isset($_GET['cambio']) ? (int) $_GET['cambio'] : null;
            if ($instrumentoLeccion && $instrumentoLeccion['activo'] && ($tieneAcceso || $esDemo)) {
                include __DIR__ . '/_leccion_instrumento.php';
            } elseif ($enlaceInstrumento) {
                echo '<p id="pfInstrumento" class="alert alert-secondary mt-4">El Wizard de esta lección o sesión no está disponible.</p>';
            }
            ?>

            <?php if ($tieneAcceso): ?>
              <div class="mt-4">
                <a href="<?= htmlspecialchars($foroLeccionUrl) ?>" class="btn btn-outline-dark btn-sm">
                  <i class="bi bi-chat-square-text"></i> Discutir esta <?= $nombreLeccion ?> en el foro
                </a>
              </div>
            <?php endif; ?>

            <?php if ($usuario && $tieneAcceso && $leccion['tipo_contenido'] !== 'quiz'): ?>
              <button id="btnCompletar" class="btn pf-btn-completar<?= $completada ? ' pf-btn-completar-hecho' : '' ?> mt-3" <?= $completada ? 'disabled' : '' ?>>
                <i class="bi <?= $completada ? 'bi-check-circle-fill' : 'bi-circle' ?>"></i>
                <?= $completada ? ($esSesionLeccion ? 'Sesión completada' : 'Lección completada') : 'Marcar como completada' ?>
              </button>
            <?php endif; ?>
          </div>
        </div>

        <div class="pf-leccion-nav mt-3">
          <?php if ($anterior): ?>
            <a class="btn btn-outline-secondary pf-leccion-nav-btn" href="?action=leccion&id=<?= (int) $anterior['id'] ?>">
              <i class="bi bi-arrow-left"></i> <span class="pf-leccion-nav-label">Anterior</span>
            </a>
          <?php else: ?><span></span><?php endif; ?>
          <?php if ($siguiente): ?>
            <a class="btn pf-leccion-nav-btn pf-leccion-nav-siguiente" href="?action=leccion&id=<?= (int) $siguiente['id'] ?>">
              <span class="pf-leccion-nav-label">Siguiente</span> <i class="bi bi-arrow-right"></i>
            </a>
          <?php endif; ?>
        </div>

        <?php if ($tieneAcceso): ?>
          <div class="pf-leccion-card mt-3">
            <div class="pf-leccion-card-body">
              <h2 class="h5 fw-bold mb-3"><i class="bi bi-chat-square-text"></i> Preguntas y respuestas <?php if ($respuestasLeccion): ?><span class="badge bg-secondary"><?= count($respuestasLeccion) ?></span><?php endif; ?></h2>
              <?php
              $respuestasPregyresp = $respuestasLeccion;
              $temaExistenteIdPregyresp = $temaExistenteId;
              $verForoUrlPregyresp = $foroLeccionUrl;
              require __DIR__ . '/_preguntas_respuestas.php';
              ?>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <?php if ($hermanas): ?>
        <aside class="pf-detalle-sidebar" id="temarioSidebar">
          <?php if ($esSesionLeccion): ?>
            <h2 class="h6 fw-bold mb-1">Sesiones del reto</h2>
            <p class="small fw-semibold text-muted mb-3"><?= htmlspecialchars($padreTitulo) ?></p>
          <?php else: ?>
            <h2 class="h6 fw-bold mb-3"><?= htmlspecialchars($padreTitulo) ?></h2>
          <?php endif; ?>
          <div class="list-group">
            <?php foreach ($hermanas as $h): ?>
              <?php $hCompletada = !empty($completadasHermanas[(int) $h['id']]); ?>
              <?php if ($h['estado_publicacion'] !== 'publicado' && (int) $h['id'] !== $leccionId): ?>
                <div class="list-group-item text-muted" aria-disabled="true">
                  <i class="bi bi-circle text-muted"></i>
                  <?= htmlspecialchars($h['titulo']) ?>
                  <?php if ($esAdmin): ?><a href="?action=leccion&id=<?= (int) $h['id'] ?>&preview=1" class="small ms-auto">borrador</a><?php else: ?><span class="small ms-auto">Próximamente</span><?php endif; ?>
                </div>
                <?php continue; ?>
              <?php endif; ?>
              <a href="?action=leccion&id=<?= (int) $h['id'] ?>" class="list-group-item list-group-item-action<?= (int) $h['id'] === $leccionId ? ' active' : '' ?><?= $hCompletada ? ' pf-leccion-completada' : '' ?>">
                <i class="bi <?= $hCompletada ? 'bi-check-circle-fill text-success' : 'bi-circle text-muted' ?>"></i>
                <?= htmlspecialchars($h['titulo']) ?>
                <?php if ($esGrabacionesLeccion): ?><span class="text-muted small d-block ms-4"><?= htmlspecialchars(date('d/m/Y', strtotime($h['fecha_sesion'] ?: $h['created_at']))) ?></span><?php endif; ?>
              </a>
            <?php endforeach; ?>
          </div>
        </aside>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
  const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;

  // Colapsables con check («Ya lo revisé»): el admin los inserta con ☑ en el
  // editor; cada usuario marca los que ya revisó (backend/leccion_check_guardar.php).
  (function () {
    const colapsables = document.querySelectorAll('.pf-contenido-html details.pf-colapsable-check[data-pf-check]');
    if (!colapsables.length) return;
    const puedeMarcar = <?= json_encode((bool) $usuario && $tieneAcceso) ?>;
    const marcados = new Set(<?= json_encode($usuario && $tieneAcceso ? leccion_checks_de($conn, (int) $usuario['id'], (int) $leccionId) : []) ?>);
    function pintar(boton, marcado) {
      boton.setAttribute('aria-pressed', marcado ? 'true' : 'false');
      boton.classList.toggle('btn-success', marcado);
      boton.classList.toggle('btn-outline-secondary', !marcado);
      boton.innerHTML = marcado ? '<i class="bi bi-check-circle-fill me-1"></i>Revisado' : '<i class="bi bi-circle me-1"></i>Ya lo revisé';
      boton.closest('details').classList.toggle('pf-colapsable-check-hecho', marcado);
    }
    colapsables.forEach(function (details) {
      const summary = details.querySelector(':scope > summary');
      if (!summary || !puedeMarcar) return;
      const id = details.getAttribute('data-pf-check');
      const boton = document.createElement('button');
      boton.type = 'button';
      boton.className = 'btn btn-sm pf-colapsable-check-btn';
      boton.title = 'Márcalo cuando sientas que ya revisaste y aprendiste este recurso';
      summary.appendChild(boton);
      pintar(boton, marcados.has(id));
      boton.addEventListener('click', function (e) {
        // El botón vive dentro del <summary>: sin esto también abriría/cerraría.
        e.preventDefault();
        e.stopPropagation();
        const nuevo = boton.getAttribute('aria-pressed') !== 'true';
        pintar(boton, nuevo);
        boton.disabled = true;
        fetch('backend/leccion_check_guardar.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({ leccion_id: <?= (int) $leccionId ?>, check_id: id, marcado: nuevo ? '1' : '0', csrf_token: CSRF_TOKEN }),
          credentials: 'same-origin',
        }).then(function (r) { return r.json(); }).then(function (d) {
          if (!d || !d.success) throw new Error((d && d.message) || 'No se pudo guardar.');
        }).catch(function (err) {
          pintar(boton, !nuevo);
          alert(err.message || 'No se pudo guardar. Revisa tu conexión e inténtalo de nuevo.');
        }).finally(function () { boton.disabled = false; });
      });
    });
  })();

  // El audio no lleva una URL hasta que el usuario pulsa reproducir. En ese
  // momento el <audio> apunta al endpoint protegido: el navegador solicita
  // rangos y puede empezar a escuchar mientras sigue descargando. No usar
  // fetch(...).blob(): obliga a esperar el archivo completo y rompe la UX en
  // audios largos. Copiar la URL no evita el control de acceso; el endpoint
  // revalida sesión/inscripción en cada solicitud.
  //
  // Reproductor propio (botón circular + barra de progreso con seek) en vez
  // del <audio controls> nativo — ese control se ve distinto en cada
  // navegador y no se puede re-estilizar de forma confiable entre todos.
  function pfFormatoTiempo(segundos) {
    if (!isFinite(segundos) || segundos < 0) return '0:00';
    const m = Math.floor(segundos / 60);
    const s = Math.floor(segundos % 60);
    return m + ':' + String(s).padStart(2, '0');
  }

  function pfMarcadoresDe(jugador) {
    if (Array.isArray(jugador.pfMarcadores)) return jugador.pfMarcadores;
    try {
      jugador.pfMarcadores = JSON.parse(jugador.dataset.marcadores || '[]');
    } catch (e) {
      jugador.pfMarcadores = [];
    }
    return jugador.pfMarcadores;
  }

  function pfMarcadorBoton(clase, icono, texto, titulo) {
    const boton = document.createElement('button');
    boton.type = 'button';
    boton.className = clase;
    boton.title = titulo || texto;
    boton.setAttribute('aria-label', titulo || texto);
    const i = document.createElement('i');
    i.className = 'bi ' + icono;
    boton.append(i);
    if (texto) boton.append(document.createTextNode(' ' + texto));
    return boton;
  }

  function pfRenderMarcadores(jugador) {
    const marcadores = pfMarcadoresDe(jugador);
    const lista = jugador.querySelector('.pf-audio-marcadores-lista');
    const panel = jugador.querySelector('.pf-audio-marcadores-panel');
    const audioEl = jugador.querySelector('audio');
    const pistas = jugador.querySelector('.pf-audio-marcadores-pistas');
    const autenticado = jugador.dataset.autenticado === '1';
    if (!lista || !panel || !pistas) return;

    lista.replaceChildren();
    pistas.replaceChildren();
    panel.hidden = !autenticado && marcadores.length === 0;

    const grupos = [
      { alcance: 'publico', titulo: 'Marcadores compartidos', icono: 'bi-people-fill' },
      { alcance: 'personal', titulo: 'Mis marcadores', icono: 'bi-person-fill' },
    ];
    grupos.forEach(function (grupo) {
      const elementos = marcadores.filter(function (m) { return m.alcance === grupo.alcance; });
      if (!elementos.length) return;
      const seccion = document.createElement('section');
      seccion.className = 'pf-audio-marcadores-grupo';
      const encabezado = document.createElement('h3');
      encabezado.className = 'pf-audio-marcadores-titulo';
      const icono = document.createElement('i');
      icono.className = 'bi ' + grupo.icono;
      encabezado.append(icono, document.createTextNode(' ' + grupo.titulo));
      seccion.append(encabezado);

      elementos.forEach(function (marcador) {
        const fila = document.createElement('div');
        fila.className = 'pf-audio-marcador' + (marcador.activo ? '' : ' pf-audio-marcador-inactivo');

        const ir = document.createElement('button');
        ir.type = 'button';
        ir.className = 'pf-audio-marcador-ir';
        ir.dataset.posicion = String(marcador.posicion_seg);
        const tiempo = document.createElement('span');
        tiempo.className = 'pf-audio-marcador-hora';
        tiempo.textContent = pfFormatoTiempo(marcador.posicion_seg);
        const contenido = document.createElement('span');
        contenido.className = 'pf-audio-marcador-contenido';
        const titulo = document.createElement('strong');
        titulo.textContent = marcador.titulo;
        contenido.append(titulo);
        if (marcador.nota) {
          const nota = document.createElement('small');
          nota.textContent = marcador.nota;
          contenido.append(nota);
        }
        ir.append(tiempo, contenido);
        fila.append(ir);

        if (!marcador.activo) {
          const estado = document.createElement('span');
          estado.className = 'badge text-bg-secondary';
          estado.textContent = 'Desactivado';
          fila.append(estado);
        }
        if (marcador.editable || marcador.puede_toggle) {
          const acciones = document.createElement('div');
          acciones.className = 'pf-audio-marcador-acciones';
          if (marcador.editable) {
            const editar = pfMarcadorBoton('pf-audio-marcador-editar', 'bi-pencil', '', 'Editar marcador');
            editar.dataset.marcadorId = String(marcador.id);
            acciones.append(editar);
          }
          if (marcador.puede_toggle) {
            const toggle = pfMarcadorBoton(
              'pf-audio-marcador-toggle',
              marcador.activo ? 'bi-eye-slash' : 'bi-eye',
              '',
              marcador.activo ? 'Desactivar para los usuarios' : 'Activar para los usuarios'
            );
            toggle.dataset.marcadorId = String(marcador.id);
            acciones.append(toggle);
          }
          if (marcador.editable) {
            const eliminar = pfMarcadorBoton('pf-audio-marcador-eliminar', 'bi-trash', '', 'Eliminar marcador');
            eliminar.dataset.marcadorId = String(marcador.id);
            acciones.append(eliminar);
          }
          fila.append(acciones);
        }
        seccion.append(fila);

        if (marcador.activo && audioEl.duration && isFinite(audioEl.duration)) {
          const punto = document.createElement('button');
          punto.type = 'button';
          punto.className = 'pf-audio-marcador-pista pf-audio-marcador-ir pf-audio-marcador-' + marcador.alcance;
          punto.dataset.posicion = String(marcador.posicion_seg);
          punto.style.left = Math.min(100, Math.max(0, marcador.posicion_seg / audioEl.duration * 100)) + '%';
          punto.title = pfFormatoTiempo(marcador.posicion_seg) + ' · ' + marcador.titulo;
          punto.setAttribute('aria-label', punto.title);
          pistas.append(punto);
        }
      });
      lista.append(seccion);
    });

    if (autenticado && marcadores.length === 0) {
      const vacio = document.createElement('p');
      vacio.className = 'pf-audio-marcadores-vacio';
      vacio.textContent = 'Aún no hay marcadores. Reproduce el audio y guarda un momento importante.';
      lista.append(vacio);
    }
  }

  function pfAbrirFormularioMarcador(jugador, marcador) {
    const form = jugador.querySelector('.pf-audio-marcador-form');
    const audioEl = jugador.querySelector('audio');
    if (!form) return;
    const posicion = marcador ? Number(marcador.posicion_seg) : Math.max(0, Math.floor(audioEl.currentTime || 0));
    form.elements.marcador_id.value = marcador ? marcador.id : '';
    form.elements.posicion_seg.value = posicion;
    form.elements.titulo.value = marcador ? marcador.titulo : '';
    form.elements.nota.value = marcador ? marcador.nota : '';
    if (form.elements.alcance) form.elements.alcance.value = marcador ? marcador.alcance : (jugador.dataset.admin === '1' ? 'publico' : 'personal');
    form.querySelector('.pf-audio-marcador-tiempo').textContent = pfFormatoTiempo(posicion);
    form.hidden = false;
    form.elements.titulo.focus();
  }

  function pfMensajeAudio(texto, tipo) {
    if (window.jQuery && typeof window.jQuery.notify === 'function') {
      window.jQuery.notify(texto, { className: tipo || 'error', position: 'top right' });
    } else {
      alert(texto);
    }
  }

  async function pfEnviarMarcador(jugador, datos) {
    datos.audio_id = jugador.dataset.audioId;
    datos.csrf_token = jugador.dataset.csrf;
    const respuesta = await fetch(jugador.dataset.marcadoresEndpoint, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
      body: new URLSearchParams(datos),
    });
    const resultado = await respuesta.json();
    if (!respuesta.ok || !resultado.success) throw new Error(resultado.message || 'No fue posible guardar el marcador.');
    jugador.pfMarcadores = resultado.marcadores || [];
    jugador.dataset.marcadores = JSON.stringify(jugador.pfMarcadores);
    pfRenderMarcadores(jugador);
  }

  function pfIrAMarcador(jugador, posicion) {
    const audioEl = jugador.querySelector('audio');
    const destino = Math.max(0, Number(posicion) || 0);
    if (!audioEl.src) {
      jugador.dataset.saltoPendiente = String(destino);
      jugador.querySelector('.pf-audio-player-boton').click();
      return;
    }
    if (audioEl.duration && isFinite(audioEl.duration)) audioEl.currentTime = Math.min(audioEl.duration, destino);
    audioEl.play().catch(function () {});
    pfGuardarProgresoAudio(audioEl, true, false);
  }

  const PF_AUDIO_GUARDAR_ACTIVO = <?= $usuario ? 'true' : 'false' ?>;
  const pfAudioUltimoEnvio = new WeakMap();

  function pfGuardarProgresoAudio(audioEl, forzar = false, finalizado = false) {
    if (!PF_AUDIO_GUARDAR_ACTIVO || !audioEl.duration || !isFinite(audioEl.duration)) return;
    const ahora = Date.now();
    const ultimo = pfAudioUltimoEnvio.get(audioEl) || 0;
    if (!forzar && ahora - ultimo < 8000) return;
    pfAudioUltimoEnvio.set(audioEl, ahora);

    const jugador = audioEl.closest('.pf-audio-player');
    const body = new URLSearchParams({
      audio_id: jugador.dataset.audioId,
      posicion_seg: Math.max(0, Math.floor(audioEl.currentTime)),
      duracion_seg: Math.max(0, Math.floor(audioEl.duration)),
      finalizado: finalizado ? '1' : '0',
      csrf_token: CSRF_TOKEN,
    });
    fetch('backend/audio_progreso_guardar.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body,
      credentials: 'same-origin',
      keepalive: forzar,
    }).catch(() => {});
  }

  function pfEsperarMetadatos(audioEl) {
    if (audioEl.readyState >= 1) return Promise.resolve();
    return new Promise((resolve, reject) => {
      const listo = () => { limpiar(); resolve(); };
      const error = () => { limpiar(); reject(new Error('No se pudo leer el audio')); };
      const limpiar = () => {
        audioEl.removeEventListener('loadedmetadata', listo);
        audioEl.removeEventListener('error', error);
      };
      audioEl.addEventListener('loadedmetadata', listo, { once: true });
      audioEl.addEventListener('error', error, { once: true });
    });
  }

  document.addEventListener('click', async function (event) {
    const marcadorIr = event.target.closest('.pf-audio-marcador-ir');
    if (marcadorIr) {
      pfIrAMarcador(marcadorIr.closest('.pf-audio-player'), marcadorIr.dataset.posicion);
      return;
    }

    const agregarMarcador = event.target.closest('.pf-audio-marcador-agregar');
    if (agregarMarcador) {
      pfAbrirFormularioMarcador(agregarMarcador.closest('.pf-audio-player'), null);
      return;
    }

    const cancelarMarcador = event.target.closest('.pf-audio-marcador-cancelar');
    if (cancelarMarcador) {
      cancelarMarcador.closest('form').hidden = true;
      return;
    }

    const editarMarcador = event.target.closest('.pf-audio-marcador-editar');
    if (editarMarcador) {
      const jugador = editarMarcador.closest('.pf-audio-player');
      const marcador = pfMarcadoresDe(jugador).find(function (m) { return String(m.id) === editarMarcador.dataset.marcadorId; });
      if (marcador) pfAbrirFormularioMarcador(jugador, marcador);
      return;
    }

    const toggleMarcador = event.target.closest('.pf-audio-marcador-toggle');
    if (toggleMarcador) {
      const jugador = toggleMarcador.closest('.pf-audio-player');
      toggleMarcador.disabled = true;
      try {
        await pfEnviarMarcador(jugador, { accion: 'toggle', marcador_id: toggleMarcador.dataset.marcadorId });
      } catch (e) {
        pfMensajeAudio(e.message);
      } finally {
        toggleMarcador.disabled = false;
      }
      return;
    }

    const eliminarMarcador = event.target.closest('.pf-audio-marcador-eliminar');
    if (eliminarMarcador) {
      if (!confirm('¿Eliminar este marcador?')) return;
      const jugador = eliminarMarcador.closest('.pf-audio-player');
      try {
        await pfEnviarMarcador(jugador, { accion: 'eliminar', marcador_id: eliminarMarcador.dataset.marcadorId });
      } catch (e) {
        pfMensajeAudio(e.message);
      }
      return;
    }

    const salto = event.target.closest('.pf-audio-salto');
    if (salto) {
      const jugador = salto.closest('.pf-audio-player');
      const audioEl = jugador ? jugador.querySelector('audio') : null;
      if (!audioEl || !audioEl.duration || !isFinite(audioEl.duration)) return;
      const segundos = Number(salto.dataset.segundos) || 0;
      audioEl.currentTime = Math.min(audioEl.duration, Math.max(0, audioEl.currentTime + segundos));
      pfGuardarProgresoAudio(audioEl, true, false);
      return;
    }

    // Una vez cargado, el mismo botón alterna play/pausa — se revisa ANTES
    // que el caso "cargar" porque el botón conserva .btn-cargar-audio (así
    // el selector del CSS no cambia), solo cambia el estado del contenedor
    // padre (.pf-audio-player-cargado).
    const botonCargado = event.target.closest('.pf-audio-player-cargado .pf-audio-player-boton');
    if (botonCargado) {
      const audioEl = botonCargado.closest('.pf-audio-player').querySelector('audio');
      if (audioEl.paused) audioEl.play(); else audioEl.pause();
      return;
    }

    const boton = event.target.closest('.btn-cargar-audio');
    if (boton) {
      const jugador = boton.closest('.pf-audio-player');
      const audioEl = jugador.querySelector('audio');
      const textoOriginal = boton.innerHTML;
      boton.disabled = true;
      boton.innerHTML = '<i class="bi bi-hourglass-split"></i>';
      try {
        const urlAudio = 'backend/audio_stream.php?id=' + boton.dataset.audioId + (boton.dataset.preview ? '&preview=1' : '');
        audioEl.preload = 'auto';
        audioEl.src = urlAudio;
        audioEl.load();
        const posicionInicial = Math.max(0, Number(jugador.dataset.posicionInicial) || 0);
        const saltoPendiente = jugador.dataset.saltoPendiente !== undefined ? Number(jugador.dataset.saltoPendiente) : NaN;
        const fraccionPendiente = jugador.dataset.fraccionPendiente !== undefined ? Number(jugador.dataset.fraccionPendiente) : NaN;
        // Un audio nuevo puede empezar apenas haya suficientes bytes; no se
        // espera ni metadata completa ni descarga total. Solo al reanudar una
        // posición guardada (o al pulsar la barra antes de dar play) hace
        // falta conocer primero la duración.
        if (posicionInicial > 0 || isFinite(saltoPendiente) || isFinite(fraccionPendiente)) {
          await pfEsperarMetadatos(audioEl);
          const destino = isFinite(fraccionPendiente) ? fraccionPendiente * audioEl.duration
            : isFinite(saltoPendiente) ? saltoPendiente : posicionInicial;
          if (destino < audioEl.duration) audioEl.currentTime = Math.max(0, destino);
          delete jugador.dataset.saltoPendiente;
          delete jugador.dataset.fraccionPendiente;
        }
        jugador.classList.add('pf-audio-player-cargado');
        jugador.querySelectorAll('.pf-audio-salto,.pf-audio-velocidad,.pf-audio-marcador-agregar').forEach(function (control) {
          control.disabled = false;
        });
        boton.disabled = false;
        boton.innerHTML = '<i class="bi bi-pause-fill"></i>';
        await audioEl.play();
      } catch (e) {
        boton.disabled = false;
        boton.innerHTML = textoOriginal;
        alert('No se pudo cargar el audio, intenta de nuevo.');
      }
      return;
    }

    // Seek: click en cualquier punto de la barra de progreso.
    const barra = event.target.closest('.pf-audio-player-barra');
    if (barra) {
      const jugador = barra.closest('.pf-audio-player');
      const audioEl = jugador.querySelector('audio');
      const rect = barra.getBoundingClientRect();
      const fraccion = Math.min(1, Math.max(0, (event.clientX - rect.left) / rect.width));
      if (!audioEl.duration || !jugador.classList.contains('pf-audio-player-cargado')) {
        // Aún no se ha dado play: se carga el audio y empieza en ese punto.
        const botonPlay = jugador.querySelector('.pf-audio-player-boton');
        if (botonPlay && !botonPlay.disabled && !jugador.classList.contains('pf-audio-player-cargado')) {
          jugador.dataset.fraccionPendiente = String(fraccion);
          botonPlay.click();
        }
        return;
      }
      audioEl.currentTime = fraccion * audioEl.duration;
      pfGuardarProgresoAudio(audioEl, true, false);
      return;
    }

    // «Empezar desde el inicio» en el aviso de dónde se quedó.
    const desdeInicio = event.target.closest('.pf-audio-desde-inicio');
    if (desdeInicio) {
      const jugador = desdeInicio.closest('.pf-audio-player');
      const audioEl = jugador.querySelector('audio');
      jugador.dataset.posicionInicial = '0';
      if (jugador.classList.contains('pf-audio-player-cargado') && audioEl.duration) {
        audioEl.currentTime = 0;
        pfGuardarProgresoAudio(audioEl, true, false);
      } else {
        jugador.querySelector('.pf-audio-player-actual').textContent = '0:00';
        jugador.querySelector('.pf-audio-player-barra-relleno').style.width = '0%';
      }
      jugador.querySelector('.pf-audio-retomar-pista')?.remove();
      desdeInicio.closest('.pf-audio-retomar').remove();
    }
  });

  // Al reproducir, el aviso «Te quedaste en…» ya cumplió su función.
  document.addEventListener('play', function (e) {
    if (e.target.tagName !== 'AUDIO') return;
    const jugador = e.target.closest('.pf-audio-player');
    if (!jugador) return;
    jugador.querySelector('.pf-audio-retomar')?.remove();
    jugador.querySelector('.pf-audio-retomar-pista')?.remove();
  }, true);

  // Si el enlace temporal del audio vence o falla a media escucha, se pide
  // otro y se retoma en el mismo segundo (hasta 2 intentos seguidos).
  document.addEventListener('timeupdate', function (e) {
    if (e.target.tagName !== 'AUDIO') return;
    const jugador = e.target.closest('.pf-audio-player');
    if (jugador && e.target.currentTime > 0) jugador.dataset.ultimaPosicion = String(e.target.currentTime);
  }, true);
  document.addEventListener('error', async function (e) {
    const audioEl = e.target;
    if (!audioEl || audioEl.tagName !== 'AUDIO') return;
    const jugador = audioEl.closest('.pf-audio-player');
    if (!jugador || !jugador.classList.contains('pf-audio-player-cargado')) return;
    const intentos = Number(jugador.dataset.reintentosAudio || 0);
    if (intentos >= 2) { pfMensajeAudio('Se perdió la conexión con el audio. Recarga la página para continuar.'); return; }
    jugador.dataset.reintentosAudio = String(intentos + 1);
    const posicion = Number(jugador.dataset.ultimaPosicion) || 0;
    const boton = jugador.querySelector('.pf-audio-player-boton');
    audioEl.src = 'backend/audio_stream.php?id=' + jugador.dataset.audioId + (boton && boton.dataset.preview ? '&preview=1' : '') + '&r=' + Date.now();
    audioEl.load();
    try {
      await pfEsperarMetadatos(audioEl);
      if (posicion < audioEl.duration) audioEl.currentTime = posicion;
      await audioEl.play();
      jugador.dataset.reintentosAudio = '0';
    } catch (err) { /* el siguiente error vuelve a entrar aquí */ }
  }, true);

  document.addEventListener('change', function (event) {
    if (event.target.matches('.pf-audio-marcador-form [name="posicion_seg"]')) {
      const form = event.target.closest('form');
      form.querySelector('.pf-audio-marcador-tiempo').textContent = pfFormatoTiempo(Number(event.target.value) || 0);
      return;
    }
    if (!event.target.matches('.pf-audio-velocidad')) return;
    const jugador = event.target.closest('.pf-audio-player');
    const audioEl = jugador ? jugador.querySelector('audio') : null;
    if (!audioEl) return;
    const velocidad = Number(event.target.value);
    audioEl.playbackRate = velocidad >= 0.5 && velocidad <= 3 ? velocidad : 1;
  });

  document.addEventListener('submit', async function (event) {
    if (!event.target.matches('.pf-audio-marcador-form')) return;
    event.preventDefault();
    const form = event.target;
    const jugador = form.closest('.pf-audio-player');
    const submit = form.querySelector('[type="submit"]');
    submit.disabled = true;
    try {
      await pfEnviarMarcador(jugador, {
        accion: 'guardar',
        marcador_id: form.elements.marcador_id.value,
        posicion_seg: form.elements.posicion_seg.value,
        alcance: form.elements.alcance.value,
        titulo: form.elements.titulo.value,
        nota: form.elements.nota.value,
      });
      form.hidden = true;
      pfMensajeAudio('Marcador guardado.', 'success');
    } catch (e) {
      pfMensajeAudio(e.message);
    } finally {
      submit.disabled = false;
    }
  });

  // Sincroniza ícono/barra/tiempos con el estado real del <audio> — delegado
  // una sola vez por evento, en vez de un listener por reproductor (puede
  // haber cualquier cantidad embebidos en una misma lección).
  ['play', 'playing', 'waiting', 'canplay', 'pause', 'timeupdate', 'loadedmetadata', 'ended'].forEach(function (evento) {
    document.addEventListener(evento, function (e) {
      if (e.target.tagName !== 'AUDIO') return;
      const jugador = e.target.closest('.pf-audio-player');
      if (!jugador) return;
      const boton = jugador.querySelector('.pf-audio-player-boton');
      const relleno = jugador.querySelector('.pf-audio-player-barra-relleno');
      const sliderBarra = jugador.querySelector('.pf-audio-player-barra');
      const actual = jugador.querySelector('.pf-audio-player-actual');
      const total = jugador.querySelector('.pf-audio-player-total');
      const audioEl = e.target;

      if (evento === 'play' || evento === 'playing' || (evento === 'canplay' && !audioEl.paused)) boton.innerHTML = '<i class="bi bi-pause-fill"></i>';
      if (evento === 'waiting' && !audioEl.paused) boton.innerHTML = '<i class="bi bi-hourglass-split"></i>';
      if (evento === 'pause' || evento === 'ended') boton.innerHTML = '<i class="bi bi-play-fill"></i>';
      if (audioEl.duration) {
        const pct = (audioEl.currentTime / audioEl.duration) * 100;
        relleno.style.width = pct + '%';
        sliderBarra.setAttribute('aria-valuenow', Math.round(pct));
        total.textContent = pfFormatoTiempo(audioEl.duration);
        if (evento === 'loadedmetadata') pfRenderMarcadores(jugador);
      }
      actual.textContent = pfFormatoTiempo(audioEl.currentTime);
      if (evento === 'timeupdate' && !audioEl.paused) pfGuardarProgresoAudio(audioEl);
      if (evento === 'pause' && !audioEl.ended) pfGuardarProgresoAudio(audioEl, true);
      if (evento === 'ended') pfGuardarProgresoAudio(audioEl, true, true);
    }, true);
  });

  function pfGuardarAudiosCargados() {
    document.querySelectorAll('.pf-audio-player-cargado audio').forEach(function (audioEl) {
      pfGuardarProgresoAudio(audioEl, true, false);
    });
  }
  window.addEventListener('pagehide', pfGuardarAudiosCargados);
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'hidden') pfGuardarAudiosCargados();
  });

  document.querySelectorAll('.pf-audio-player').forEach(pfRenderMarcadores);

  <?php if ($usuario && $tieneAcceso && $leccion['tipo_contenido'] !== 'quiz'): ?>
  document.getElementById('btnCompletar')?.addEventListener('click', async function () {
    const res = await fetch('backend/progreso_back.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ leccion_id: <?= $leccionId ?>, csrf_token: CSRF_TOKEN }),
    });
    const data = await res.json();
    if (data.success) {
      this.innerHTML = '<i class="bi bi-check-circle-fill"></i> ' + <?= json_encode($esSesionLeccion ? 'Sesión completada' : 'Lección completada') ?>;
      this.classList.add('pf-btn-completar-hecho');
      this.disabled = true;
    }
  });
  <?php endif; ?>

  <?php if ($leccion['tipo_contenido'] === 'quiz'): ?>
  document.getElementById('quizForm')?.addEventListener('submit', async function (event) {
    event.preventDefault();
    const respuestas = {};
    new FormData(this).forEach((valor, clave) => { respuestas[clave] = valor; });

    const res = await fetch('backend/quiz_submit.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({
        leccion_id: <?= $leccionId ?>,
        respuestas: JSON.stringify(respuestas),
        csrf_token: CSRF_TOKEN,
      }),
    });
    const data = await res.json();
    const resultado = document.getElementById('quizResultado');
    if (data.success) {
      resultado.className = data.aprobado ? 'alert alert-success mt-3' : 'alert alert-warning mt-3';
      resultado.textContent = `Puntaje: ${data.puntaje}% — ${data.aprobado ? 'Aprobado' : 'No aprobado, intenta de nuevo'}`;
    } else {
      resultado.className = 'alert alert-danger mt-3';
      resultado.textContent = data.message || 'No se pudo enviar el quiz.';
    }
  });
  <?php endif; ?>

  // Ver curso_detalle.php para el mismo mecanismo de toggle de sidebar.
  (function () {
    const btn = document.getElementById('btnToggleTemario');
    const grid = document.querySelector('.pf-detalle-grid');
    const sidebar = document.getElementById('temarioSidebar');
    if (!btn || !grid || !sidebar) return;

    function esMovil() { return window.matchMedia('(max-width: 900px)').matches; }

    let offcanvasInstancia = null;
    function offcanvas() {
      if (!offcanvasInstancia) {
        sidebar.classList.add('offcanvas', 'offcanvas-end');
        offcanvasInstancia = new bootstrap.Offcanvas(sidebar);
      }
      return offcanvasInstancia;
    }

    btn.addEventListener('click', function () {
      if (esMovil()) {
        offcanvas().toggle();
        return;
      }
      const oculto = grid.classList.toggle('pf-detalle-sin-sidebar');
      btn.setAttribute('aria-expanded', oculto ? 'false' : 'true');
    });
  })();

  // Pestaña "Preguntas y respuestas" acotada a ESTA lección — ver
  // curso_detalle.php: siempre publica vía crear_tema_leccion.php (nunca
  // responder.php directo), porque el tema ancla nace oculto y responder.php
  // no acepta respuestas a un tema oculto para un no-admin.
  <?php if ($tieneAcceso || $esDemo): ?>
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
          body: new URLSearchParams({
            tipo: <?= json_encode($esDeCurso ? 'curso' : 'evento') ?>,
            item_id: <?= $padreId ?>,
            leccion_id: <?= $leccionId ?>,
            contenido,
            csrf_token: CSRF_TOKEN,
          }),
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
  <?php endif; ?>
</script>
<script type="module">
  const pfSeccionesPdf = [...document.querySelectorAll('.pf-pdf-leccion-pendiente')];
  if (pfSeccionesPdf.length) {
    const pfPdfBase = <?= json_encode(BASE_URL . '/assets/pdfjs/', JSON_UNESCAPED_SLASHES) ?>;
    const pfPdfCsrf = <?= json_encode(csrf_token()) ?>;
    let pfPdfjsLibPromesa = null;

    // PDF.js (y sus datos: fuentes, worker, wasm) solo se descargan la
    // primera vez que el usuario pide ver CUALQUIER documento de la
    // lección — nunca al cargar la página — y una sola vez aunque haya
    // varios PDFs (ej. versión móvil y versión PC de un mismo documento).
    function cargarPdfjsLib() {
      if (!pfPdfjsLibPromesa) {
        pfPdfjsLibPromesa = (async function () {
          // PDF.js mantiene soporte para navegadores modernos; estos dos
          // polyfills cubren WebViews que aún no exponen las versiones
          // estáticas recientes.
          if (!Promise.withResolvers) {
            Promise.withResolvers = function () {
              let resolve, reject;
              const promise = new Promise(function (ok, fail) { resolve = ok; reject = fail; });
              return { promise, resolve, reject };
            };
          }
          if (!URL.parse) {
            URL.parse = function (url, base) {
              try { return new URL(url, base); } catch (_) { return null; }
            };
          }
          // Se publican con extensión .js porque algunos Apache/cPanel no
          // declaran MIME para .mjs y el navegador rechaza el módulo antes
          // de ejecutarlo.
          const pdfjsLib = await import(pfPdfBase + 'pdf.min.js');
          pdfjsLib.GlobalWorkerOptions.workerSrc = pfPdfBase + 'pdf.worker.min.js';
          return pdfjsLib;
        })();
      }
      return pfPdfjsLibPromesa;
    }

    async function activarVisorPdf(seccionPdf, pdfjsLib) {
      const visor = seccionPdf.querySelector('.pf-pdf-leccion-visor');
        const estado = visor.querySelector('.pf-pdf-leccion-estado');
        const canvas = visor.querySelector('canvas');
        const paginaCapa = visor.querySelector('.pf-pdf-pagina-capa');
        const anotacionesCapa = visor.querySelector('.pf-pdf-anotaciones');
        const controles = visor.querySelector('.pf-pdf-leccion-controles');
        const paginaTexto = visor.querySelector('.pf-pdf-pagina');
        const anterior = visor.querySelector('.pf-pdf-anterior');
        const siguiente = visor.querySelector('.pf-pdf-siguiente');
        const botonAmpliar = seccionPdf?.querySelector('.pf-pdf-ampliar');
        const botonDescargar = seccionPdf?.querySelector('.pf-pdf-descargar-relleno');
        let documento = null;
        let paginaActual = 1;
        let tareaRender = null;
        let capaAnotaciones = null;
        let temporizadorResize = null;

        async function renderPagina() {
          if (!documento) return;
          if (tareaRender) tareaRender.cancel();
          const pagina = await documento.getPage(paginaActual);
          const base = pagina.getViewport({ scale: 1 });
          const margenVisor = seccionPdf?.classList.contains('pf-pdf-leccion-ampliado') ? 0 : 28;
          const anchoDisponible = Math.max(240, visor.clientWidth - margenVisor);
          const escalaCss = anchoDisponible / base.width;
          const densidad = Math.min(window.devicePixelRatio || 1, 2);
          const viewportCss = pagina.getViewport({ scale: escalaCss });
          const viewportRender = pagina.getViewport({ scale: escalaCss * densidad });
          const contexto = canvas.getContext('2d', { alpha: false });
          // PDF.js entrega las apariencias marcada/no marcada de checks y
          // radios mediante este mapa. Debe compartirse entre el render del
          // canvas y AnnotationLayer; crearlo después deja el control clicable
          // pero la marca visual congelada en el estado inicial.
          const annotationCanvasMap = new Map();
          paginaCapa.style.setProperty('--total-scale-factor', String(viewportCss.scale));
          anotacionesCapa.style.setProperty('--total-scale-factor', String(viewportCss.scale));
          canvas.width = Math.floor(viewportRender.width);
          canvas.height = Math.floor(viewportRender.height);
          canvas.style.width = Math.floor(viewportCss.width) + 'px';
          canvas.style.height = Math.floor(viewportCss.height) + 'px';
          paginaCapa.style.width = Math.floor(viewportCss.width) + 'px';
          paginaCapa.style.height = Math.floor(viewportCss.height) + 'px';
          canvas.hidden = false;
          tareaRender = pagina.render({
            canvasContext: contexto,
            viewport: viewportRender,
            annotationMode: pdfjsLib.AnnotationMode.ENABLE_FORMS,
            annotationCanvasMap,
          });
          try {
            await tareaRender.promise;
          } catch (error) {
            if (error?.name !== 'RenderingCancelledException') throw error;
            return;
          }
          capaAnotaciones?.destroy();
          anotacionesCapa.replaceChildren();
          capaAnotaciones = new pdfjsLib.AnnotationLayer({
            div: anotacionesCapa,
            page: pagina,
            viewport: viewportCss.clone({ dontFlip: true }),
            annotationStorage: documento.annotationStorage,
            annotationCanvasMap,
            accessibilityManager: null,
            annotationEditorUIManager: null,
            structTreeLayer: null,
            commentManager: null,
            linkService: null,
          });
          await capaAnotaciones.render({
            annotations: await pagina.getAnnotations({ intent: 'display' }),
            renderForms: true,
            enableScripting: false,
            imageResourcesPath: pfPdfBase + 'images/',
          });
          estado.hidden = true;
          controles.hidden = documento.numPages <= 1;
          paginaTexto.textContent = 'Página ' + paginaActual + ' de ' + documento.numPages;
          anterior.disabled = paginaActual <= 1;
          siguiente.disabled = paginaActual >= documento.numPages;
        }

        function cambiarVistaAmplia(forzarCerrar = false) {
          if (!seccionPdf || !botonAmpliar) return;
          const ampliar = !forzarCerrar && !seccionPdf.classList.contains('pf-pdf-leccion-ampliado');
          document.querySelectorAll('.pf-pdf-leccion-ampliado').forEach(function (otra) {
            if (otra === seccionPdf) return;
            otra.classList.remove('pf-pdf-leccion-ampliado');
            const otroBoton = otra.querySelector('.pf-pdf-ampliar');
            if (otroBoton) {
              otroBoton.setAttribute('aria-pressed', 'false');
              otroBoton.innerHTML = '<i class="bi bi-arrows-fullscreen"></i> <span>Ampliar</span>';
            }
          });
          seccionPdf.classList.toggle('pf-pdf-leccion-ampliado', ampliar);
          document.body.classList.toggle('pf-pdf-vista-amplia', ampliar);
          botonAmpliar.setAttribute('aria-pressed', ampliar ? 'true' : 'false');
          botonAmpliar.innerHTML = ampliar
            ? '<i class="bi bi-fullscreen-exit"></i> <span>Vista normal</span>'
            : '<i class="bi bi-arrows-fullscreen"></i> <span>Ampliar</span>';
          if (ampliar) seccionPdf.scrollTop = 0;
          clearTimeout(temporizadorResize);
          temporizadorResize = setTimeout(renderPagina, 220);
        }

        function descargarBlobLocal(blob, nombre) {
          const urlTemporal = URL.createObjectURL(blob);
          const enlace = document.createElement('a');
          enlace.href = urlTemporal;
          enlace.download = nombre;
          enlace.style.display = 'none';
          document.body.append(enlace);
          enlace.click();
          enlace.remove();
          setTimeout(function () { URL.revokeObjectURL(urlTemporal); }, 30000);
        }

        async function descargarPdfRellenado() {
          if (!documento || !botonDescargar) return;
          const texto = botonDescargar.querySelector('span');
          const textoAnterior = texto?.textContent || 'Descargar PDF rellenado';
          botonDescargar.disabled = true;
          if (texto) texto.textContent = 'Preparando…';
          try {
            // saveDocument incorpora al archivo las respuestas que
            // AnnotationLayer mantiene en annotationStorage, incluso las de
            // paginas que ya no estan visibles en el canvas.
            const bytes = await documento.saveDocument();
            const blob = new Blob([bytes], { type: 'application/pdf' });
            const base = (visor.dataset.pdfNombre || 'documento.pdf').replace(/\.pdf$/i, '');
            const nombre = (base + '_rellenado.pdf').replace(/[\\/:*?"<>|]+/g, '-');

            // Una URL blob descarga bien en navegadores, pero Android WebView
            // no siempre la entrega al gestor de descargas. Se prepara una
            // copia temporal ligada a esta sesion y se descarga por HTTPS.
            const datos = new FormData();
            datos.append('csrf_token', pfPdfCsrf);
            datos.append('nombre', nombre);
            datos.append('pdf', blob, nombre);
            const respuesta = await fetch('backend/pdf_rellenado_preparar.php', {
              method: 'POST', body: datos, credentials: 'same-origin'
            });
            const resultado = await respuesta.json();
            if (!respuesta.ok || !resultado.success || !resultado.url) {
              throw new Error(resultado.message || 'No se pudo preparar la descarga.');
            }
            const enlace = document.createElement('a');
            enlace.href = resultado.url;
            enlace.download = nombre;
            enlace.style.display = 'none';
            document.body.append(enlace);
            enlace.click();
            enlace.remove();
          } catch (error) {
            console.error('[PDF] No se pudo generar la copia rellenada', error);
            try {
              const bytes = await documento.saveDocument();
              const blob = new Blob([bytes], { type: 'application/pdf' });
              const base = (visor.dataset.pdfNombre || 'documento.pdf').replace(/\.pdf$/i, '');
              descargarBlobLocal(blob, base + '_rellenado.pdf');
            } catch (_) {
              alert('No se pudo generar el PDF rellenado. Intenta nuevamente.');
            }
          } finally {
            botonDescargar.disabled = false;
            if (texto) texto.textContent = textoAnterior;
          }
        }

        // preventDefault/stopPropagation: estos botones viven dentro del
        // <summary> del acordeón — sin esto, el click además dispararía el
        // toggle nativo del <details> (abrir/cerrar el bloque).
        botonAmpliar?.addEventListener('click', function (event) {
          event.preventDefault();
          event.stopPropagation();
          cambiarVistaAmplia();
        });
        botonDescargar?.addEventListener('click', function (event) {
          event.preventDefault();
          event.stopPropagation();
          descargarPdfRellenado();
        });
        document.addEventListener('keydown', function (event) {
          if (event.key === 'Escape' && seccionPdf?.classList.contains('pf-pdf-leccion-ampliado')) {
            cambiarVistaAmplia(true);
          }
        });

        try {
          const url = new URL(visor.dataset.pdfUrl, document.baseURI).href;
          documento = await pdfjsLib.getDocument({
            url,
            standardFontDataUrl: pfPdfBase + 'standard_fonts/',
            wasmUrl: pfPdfBase + 'wasm/',
            iccUrl: pfPdfBase + 'iccs/',
          }).promise;
          await renderPagina();
          if (botonDescargar) botonDescargar.disabled = false;
          anterior.addEventListener('click', async function () {
            if (paginaActual <= 1) return;
            paginaActual--;
            await renderPagina();
          });
          siguiente.addEventListener('click', async function () {
            if (paginaActual >= documento.numPages) return;
            paginaActual++;
            await renderPagina();
          });
          const alCambiarTamano = function () {
            clearTimeout(temporizadorResize);
            temporizadorResize = setTimeout(renderPagina, 180);
          };
          if ('ResizeObserver' in window) {
            new ResizeObserver(alCambiarTamano).observe(visor);
          } else {
            window.addEventListener('resize', alCambiarTamano, { passive: true });
          }
        } catch (error) {
          console.error('[PDF] No se pudo cargar el documento', error);
          estado.innerHTML = '<i class="bi bi-exclamation-triangle"></i> No se pudo mostrar este PDF aquí. Usa el botón “Descargar PDF”.';
          estado.classList.add('pf-pdf-leccion-error');
        }
    }

    pfSeccionesPdf.forEach(function (seccionPdf) {
      const estadoPrevio = seccionPdf.querySelector('.pf-pdf-leccion-respaldo');
      let cargando = false;
      let cargado = false;
      // El <details> abre instantáneo (nativo, sin JS) — la carga del PDF
      // pasa aparte, disparada por el evento "toggle" solo cuando se abre
      // (details.open === true) y solo la primera vez (cargado evita
      // relanzar PDF.js si el usuario cierra y vuelve a abrir el bloque).
      seccionPdf.addEventListener('toggle', async function () {
        if (!seccionPdf.open || cargado || cargando) return;
        cargando = true;
        if (estadoPrevio) {
          estadoPrevio.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Cargando documento…';
        }
        try {
          const pdfjsLib = await cargarPdfjsLib();
          seccionPdf.classList.remove('pf-pdf-leccion-pendiente');
          seccionPdf.querySelector('.pf-pdf-leccion-visor').hidden = false;
          seccionPdf.querySelector('.pf-pdf-ampliar').hidden = false;
          seccionPdf.querySelector('.pf-pdf-descargar-relleno').hidden = false;
          seccionPdf.querySelector('.pf-pdf-leccion-respaldo-activa').hidden = false;
          if (estadoPrevio) estadoPrevio.hidden = true;
          await activarVisorPdf(seccionPdf, pdfjsLib);
          cargado = true;
        } catch (error) {
          console.error('[PDF] No se pudo iniciar el visor', error);
          if (estadoPrevio) {
            estadoPrevio.hidden = false;
            estadoPrevio.innerHTML = '<i class="bi bi-exclamation-triangle"></i> No se pudo mostrar este PDF aquí. Usa el botón “Descargar PDF”.';
          }
        } finally {
          cargando = false;
        }
      });
    });
  }
</script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  // Reproductor "fijo" (sticky) al hacer scroll — independiente del Wizard
  // (antes esta lógica solo vivía dentro de _quiz_dinamico_contexto.php y
  // por eso solo aplicaba con el panel del Wizard abierto; ahora aplica a
  // toda lección con audio). Fijar es la opción por default: el usuario
  // puede desactivarla con el botón .pf-audio-fijar-toggle de cada
  // reproductor si no le gusta. Pausar NO suelta el anclaje — solo subir con
  // scroll por encima del lugar original, o apagar el toggle, lo sueltan.
  let huecoAnclaje = null;
  let audioCandidato = null; // el .pf-audio-player que podría anclarse (fijado + con interacción)

  function sueltaAnclaje(jugador) {
    jugador.classList.remove('pf-audio-player-anclado');
    jugador.style.top = '';
    jugador.style.left = '';
    jugador.style.transform = '';
    jugador.style.width = '';
    if (huecoAnclaje) { huecoAnclaje.remove(); huecoAnclaje = null; }
  }

  function actualizarAnclaje() {
    if (!audioCandidato) return;
    if (audioCandidato.dataset.fijado !== '1') {
      if (audioCandidato.classList.contains('pf-audio-player-anclado')) sueltaAnclaje(audioCandidato);
      return;
    }
    const navbar = document.getElementById('navbar');
    const altoNavbar = navbar ? navbar.getBoundingClientRect().height : 0;
    const umbral = altoNavbar + 10;
    const referencia = huecoAnclaje || audioCandidato;
    const yaPaso = referencia.getBoundingClientRect().top <= umbral;
    if (yaPaso && !audioCandidato.classList.contains('pf-audio-player-anclado')) {
      const alto = audioCandidato.getBoundingClientRect().height;
      huecoAnclaje = document.createElement('div');
      huecoAnclaje.style.height = alto + 'px';
      audioCandidato.before(huecoAnclaje);
      audioCandidato.classList.add('pf-audio-player-anclado');
      audioCandidato.style.top = umbral + 'px';
    } else if (!yaPaso && audioCandidato.classList.contains('pf-audio-player-anclado')) {
      sueltaAnclaje(audioCandidato);
    }
  }

  function marcarCandidato(jugador) {
    if (jugador === audioCandidato) return;
    if (audioCandidato && audioCandidato.classList.contains('pf-audio-player-anclado')) sueltaAnclaje(audioCandidato);
    audioCandidato = jugador;
    actualizarAnclaje();
  }

  // Un audio se vuelve candidato a anclarse en cuanto el usuario interactúa
  // con él (play) — pausarlo después no lo quita de candidato (ver guard en
  // anclarAudioActivo() de versiones anteriores, ahora simplificado porque
  // ya no depende del Wizard): solo otro audio distinto que empiece a sonar
  // lo reemplaza.
  document.addEventListener('play', function (e) {
    if (e.target.tagName !== 'AUDIO') return;
    const jugador = e.target.closest('.pf-audio-player');
    if (jugador) marcarCandidato(jugador);
  }, true);

  document.addEventListener('pause', function () { actualizarAnclaje(); }, true);
  window.addEventListener('scroll', function () { actualizarAnclaje(); }, { passive: true });

  document.addEventListener('click', function (e) {
    const boton = e.target.closest('.pf-audio-fijar-toggle');
    if (!boton) return;
    const jugador = boton.closest('.pf-audio-player');
    const activo = jugador.dataset.fijado === '1';
    jugador.dataset.fijado = activo ? '0' : '1';
    boton.setAttribute('aria-pressed', activo ? 'false' : 'true');
    if (activo) {
      // Se desactivó: si este reproductor era el anclado, se suelta ya.
      if (jugador === audioCandidato) sueltaAnclaje(jugador);
    } else {
      // Se activó: si este reproductor ya tenía interacción (sonando o
      // pausado tras haber sonado), se vuelve candidato de inmediato. Si ya
      // era el candidato (caso típico: se apagó y se volvió a encender sin
      // cambiar de audio), marcarCandidato() no hace nada porque ve que no
      // cambió — por eso se llama también actualizarAnclaje() directo, para
      // que el anclaje se reevalúe ya con fijado=1 sin esperar otro evento
      // play/scroll.
      marcarCandidato(jugador);
      actualizarAnclaje();
    }
  });

  // Fijar es la opción por default en cada reproductor de la página.
  document.querySelectorAll('.pf-audio-player').forEach(function (jugador) {
    jugador.dataset.fijado = '1';
    const boton = jugador.querySelector('.pf-audio-fijar-toggle');
    if (boton) boton.setAttribute('aria-pressed', 'true');
  });
});
</script>
<style>
  /* Reproductor de audio embebido en el contenido de la lección — grande,
     con la paleta del sitio, igual en todos los navegadores (el <audio
     controls> nativo no se puede estilizar de forma confiable entre todos). */
  .pf-audio-player {
    display: flex;
    align-items: center;
    gap: 18px;
    background: var(--pf-surface, #fffdfa);
    border: 1px solid var(--pf-line, #e6ded1);
    border-radius: var(--pf-radius-lg, 22px);
    box-shadow: var(--pf-shadow-sm, 0 6px 18px rgba(55,45,30,.07));
    padding: 20px 26px;
    margin: 18px 0;
  }
  /* El reproductor que el usuario esté escuchando (sonando o en pausa) se
     puede "fijar" para que, al hacer scroll hacia abajo más allá de su lugar
     original, quede anclado justo debajo del navbar en vez de desaparecer de
     la vista — útil tanto con el Wizard abierto como sin él, en cualquier
     lección con audio (ver script más abajo: pfAudioFijado). Fijarlo es la
     opción por default; el botón .pf-audio-fijar-toggle permite al usuario
     desactivarlo si no le gusta. Pausar NO suelta el anclaje — solo subir
     con scroll por encima del lugar original, o desactivar el toggle, lo
     sueltan. Usa position:fixed (no sticky) a propósito: .pf-leccion-card
     (más abajo) tiene overflow:hidden para recortar sus bordes redondeados,
     y overflow distinto de visible en CUALQUIER ancestro desactiva sticky —
     fixed no depende del árbol de ancestros, solo del viewport, así que es
     inmune a ese conflicto. Deja un "hueco" del mismo alto en su lugar
     original para que el resto del contenido no salte al anclar/desanclar. */
  .pf-audio-player.pf-audio-player-anclado {
    position: fixed;
    left: 50%;
    transform: translateX(-50%);
    width: min(100% - 32px, 900px);
    z-index: 40;
    box-shadow: 0 10px 24px rgba(55,45,30,.14);
  }
  .pf-audio-fijar-toggle {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    border-radius: 50%;
    border: 1px solid var(--pf-line, #e6ded1);
    background: transparent;
    color: var(--pf-text-muted, #6b6153);
    flex: 0 0 auto;
  }
  .pf-audio-fijar-toggle[aria-pressed="true"] {
    background: var(--pf-accent, #f7931e);
    border-color: var(--pf-accent, #f7931e);
    color: #fff;
  }
  .pf-audio-player-boton {
    flex: 0 0 auto;
    width: 64px;
    height: 64px;
    border-radius: 50%;
    border: none;
    background: var(--pf-accent, #f7931e);
    color: #fff;
    font-size: 26px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: background .15s ease, transform .1s ease;
  }
  .pf-audio-player-boton:hover { background: var(--pf-accent-strong, #c6650c); }
  .pf-audio-player-boton:active { transform: scale(.96); }
  .pf-audio-player-boton:disabled { opacity: .7; cursor: default; }
  .pf-audio-player-boton i { line-height: 1; }
  .pf-audio-player-cuerpo { flex: 1 1 auto; min-width: 0; }
  .pf-audio-player-barra {
    position: relative;
    height: 10px;
    border-radius: 6px;
    background: var(--pf-surface-soft, #f1eadf);
    cursor: pointer;
    overflow: hidden;
  }
  .pf-audio-player-barra-relleno {
    position: absolute;
    inset: 0 auto 0 0;
    width: 0%;
    background: var(--pf-accent, #f7931e);
    border-radius: 6px 0 0 6px;
    transition: width .1s linear;
  }
  .pf-audio-marcadores-pistas { position: absolute; inset: 0; z-index: 2; pointer-events: none; }
  .pf-audio-marcador-pista {
    position: absolute;
    top: 50%;
    width: 14px;
    height: 14px;
    padding: 0;
    border: 2px solid #fff;
    border-radius: 50%;
    box-shadow: 0 1px 5px rgba(0,0,0,.3);
    transform: translate(-50%, -50%);
    pointer-events: auto;
    cursor: pointer;
  }
  .pf-audio-marcador-publico { background: #0d6efd; }
  .pf-audio-marcador-personal { background: #8b5cf6; }
  .pf-audio-player:not(.pf-audio-player-cargado) .pf-audio-player-barra { opacity: .5; cursor: default; }
  .pf-audio-player-tiempos {
    display: flex;
    justify-content: space-between;
    margin-top: 6px;
    font-size: 13px;
    color: var(--pf-muted, #6d6a63);
    font-variant-numeric: tabular-nums;
  }
  .pf-audio-player-controles {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 10px;
  }
  .pf-audio-salto {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    min-height: 34px;
    padding: 5px 10px;
    border: 1px solid var(--pf-line, #d9d1c5);
    border-radius: 999px;
    background: var(--pf-surface, #fffdfa);
    color: var(--pf-text, #25221e);
    font-size: 13px;
    font-weight: 600;
  }
  /* Dónde se quedó el usuario la última vez (marca en la barra + aviso). */
  .pf-audio-retomar-pista {
    position: absolute; top: -4px; width: 4px; height: 18px; margin-left: -2px;
    border-radius: 2px; background: var(--pf-accent-strong, #c6650c); pointer-events: none;
  }
  .pf-audio-retomar {
    display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px;
    margin-top: 8px; padding: 8px 12px; border-radius: 12px;
    background: var(--pf-surface-soft, #f1eadf); color: var(--pf-text, #2b241b); font-size: .9rem;
  }
  .pf-audio-retomar i { color: var(--pf-accent-strong, #c6650c); }
  .pf-audio-desde-inicio {
    border: 0; background: none; padding: 0; text-decoration: underline;
    color: var(--pf-text-muted, #6b6153); font-size: .85rem;
  }
  .pf-audio-salto:hover:not(:disabled) { border-color: var(--pf-accent, #f7931e); color: var(--pf-accent-strong, #c6650c); }
  .pf-audio-salto:disabled, .pf-audio-velocidad:disabled, .pf-audio-marcador-agregar:disabled { opacity: .45; cursor: default; }
  .pf-audio-velocidad-label {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    margin-left: 4px;
    color: var(--pf-muted, #6d6a63);
    font-size: 13px;
    font-weight: 600;
  }
  .pf-audio-velocidad {
    min-height: 34px;
    padding: 4px 28px 4px 9px;
    border: 1px solid var(--pf-line, #d9d1c5);
    border-radius: 9px;
    background-color: var(--pf-surface, #fffdfa);
    color: var(--pf-text, #25221e);
  }
  .pf-audio-marcador-agregar {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    min-height: 34px;
    padding: 5px 11px;
    border: 1px solid var(--pf-accent, #f7931e);
    border-radius: 999px;
    background: #fff7ed;
    background: color-mix(in srgb, var(--pf-accent, #f7931e) 10%, #fff);
    color: var(--pf-accent-strong, #a65309);
    font-size: 13px;
    font-weight: 700;
  }
  .pf-audio-marcadores-panel { margin-top: 12px; border-top: 1px solid var(--pf-line, #e6ded1); padding-top: 10px; }
  .pf-audio-marcadores-panel[hidden] { display: none; }
  .pf-audio-marcadores-grupo + .pf-audio-marcadores-grupo { margin-top: 10px; }
  .pf-audio-marcadores-titulo { margin: 0 0 6px; color: var(--pf-muted, #6d6a63); font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: .04em; }
  .pf-audio-marcador {
    display: flex;
    align-items: center;
    gap: 7px;
    padding: 5px 0;
    border-bottom: 1px solid var(--pf-line, #e6ded1);
    border-bottom-color: color-mix(in srgb, var(--pf-line, #e6ded1) 70%, transparent);
  }
  .pf-audio-marcador:last-child { border-bottom: 0; }
  .pf-audio-marcador-inactivo { opacity: .62; }
  .pf-audio-marcador-ir {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    min-width: 0;
    flex: 1 1 auto;
    padding: 3px;
    border: 0;
    background: transparent;
    color: inherit;
    text-align: left;
  }
  .pf-audio-marcador-ir:hover strong { color: var(--pf-accent-strong, #c6650c); text-decoration: underline; }
  .pf-audio-marcador-hora { flex: 0 0 auto; padding: 2px 7px; border-radius: 999px; background: var(--pf-surface-soft, #f1eadf); color: var(--pf-text, #25221e); font-size: 12px; font-variant-numeric: tabular-nums; font-weight: 800; }
  .pf-audio-marcador-contenido { display: flex; min-width: 0; flex-direction: column; line-height: 1.25; }
  .pf-audio-marcador-contenido strong { font-size: 13px; }
  .pf-audio-marcador-contenido small { margin-top: 2px; color: var(--pf-muted, #6d6a63); white-space: pre-wrap; overflow-wrap: anywhere; }
  .pf-audio-marcador-acciones { display: inline-flex; flex: 0 0 auto; gap: 3px; }
  .pf-audio-marcador-acciones button { width: 31px; height: 31px; padding: 0; border: 1px solid var(--pf-line, #d9d1c5); border-radius: 8px; background: var(--pf-surface, #fffdfa); color: var(--pf-muted, #6d6a63); }
  .pf-audio-marcador-acciones button:hover { color: var(--pf-accent-strong, #c6650c); border-color: var(--pf-accent, #f7931e); }
  .pf-audio-marcadores-vacio { margin: 0; color: var(--pf-muted, #6d6a63); font-size: 13px; }
  .pf-audio-marcador-form { margin-top: 10px; padding: 12px; border: 1px solid var(--pf-line, #e6ded1); border-radius: 12px; background: var(--pf-surface-soft, #faf6ef); }
  .pf-audio-marcador-form[hidden] { display: none; }
  .pf-audio-marcador-form > label, .pf-audio-marcador-form-fila label { display: flex; flex-direction: column; gap: 4px; color: var(--pf-muted, #6d6a63); font-size: 12px; font-weight: 700; }
  .pf-audio-marcador-form > label { margin-top: 8px; }
  .pf-audio-marcador-form input, .pf-audio-marcador-form textarea, .pf-audio-marcador-form select { width: 100%; border: 1px solid var(--pf-line, #d9d1c5); border-radius: 8px; background: #fff; color: var(--pf-text, #25221e); padding: 7px 9px; font: inherit; }
  .pf-audio-marcador-form-fila { display: grid; grid-template-columns: minmax(85px,120px) auto minmax(150px,1fr); align-items: end; gap: 10px; }
  .pf-audio-marcador-tiempo { align-self: center; color: var(--pf-text, #25221e); font-size: 13px; font-weight: 800; }
  .pf-audio-marcador-form-acciones { display: flex; gap: 8px; margin-top: 10px; }
  @media (max-width: 480px) {
    .pf-audio-player { padding: 14px 16px; gap: 14px; }
    .pf-audio-player-boton { width: 52px; height: 52px; font-size: 22px; }
    .pf-audio-player-controles { justify-content: flex-start; }
    .pf-audio-velocidad-label { margin-left: 0; }
    .pf-audio-marcador { align-items: flex-start; flex-wrap: wrap; }
    .pf-audio-marcador-acciones { margin-left: auto; }
    .pf-audio-marcador-form-fila { grid-template-columns: 1fr auto; }
    .pf-audio-marcador-form-fila label:last-child { grid-column: 1 / -1; }
  }

  .pf-detalle-grid { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 28px; align-items: start; }
  .pf-detalle-grid.pf-detalle-sin-sidebar { grid-template-columns: minmax(0, 1fr); }
  .pf-detalle-grid.pf-detalle-sin-sidebar > .pf-detalle-sidebar { display: none; }
  .pf-detalle-sidebar {
    background: var(--pf-surface, #fff);
    border: 1px solid var(--pf-line, #e5e0d8);
    border-radius: var(--pf-radius-lg, 12px);
    padding: 18px;
    position: sticky;
    top: 90px;
    max-height: calc(100vh - 110px);
    overflow-y: auto;
    box-shadow: var(--pf-shadow, 0 8px 24px rgba(35,38,43,0.06));
  }
  .pf-detalle-sidebar .list-group-item { border: none; border-radius: var(--pf-radius-md, 10px) !important; margin-bottom: 4px; display: flex; align-items: center; gap: 8px; padding: 10px 12px; font-weight: 500; transition: background .15s ease; }
  .pf-detalle-sidebar .list-group-item:hover { background: var(--pf-bg, #f7f5f0); }
  .pf-detalle-sidebar .list-group-item.active { background: var(--pf-accent, #f7931e); border-color: var(--pf-accent, #f7931e); color: #fff; }
  .pf-detalle-sidebar .list-group-item.active i { color: #fff; }
  @media (max-width: 900px) {
    .pf-detalle-grid { grid-template-columns: minmax(0, 1fr); }
    .pf-detalle-sidebar { position: static; max-height: none; }
  }

  /* Header de la lección: eyebrow ("Lección X de Y"), título con más peso,
     y una barra de progreso del curso/evento completo — antes no había
     ninguna señal de avance dentro de la lección misma, solo en el sidebar. */
  .pf-leccion-volver { color: var(--pf-muted, #6b7076); text-decoration: none; font-weight: 600; font-size: .92rem; }
  .pf-leccion-volver:hover { color: var(--pf-accent-ink, #7a4a00); }
  .pf-leccion-header { margin-bottom: 24px; }
  .pf-leccion-header-eyebrow { color: var(--pf-accent-ink, #7a4a00); font-weight: 700; font-size: .8rem; text-transform: uppercase; letter-spacing: .04em; margin-bottom: 4px; }
  .pf-leccion-titulo { font-size: 1.7rem; font-weight: 800; margin: 0; color: var(--pf-ink, #23262b); }
  .pf-leccion-progreso { display: flex; align-items: center; gap: 12px; }
  .pf-leccion-progreso .progress { flex-grow: 1; max-width: 320px; border-radius: 999px; background: var(--pf-line, #eae5da); }
  .pf-leccion-progreso .progress-bar { border-radius: 999px; }
  .pf-leccion-progreso-texto { font-size: .85rem; color: var(--pf-muted, #6b7076); font-weight: 600; white-space: nowrap; }

  /* Contenido principal en tarjeta con sombra — antes el contenido "flotaba"
     directo sobre el fondo de la página, sin ningún borde ni profundidad
     que lo distinguiera. */
  .pf-leccion-card { background: var(--pf-surface, #fff); border-radius: var(--pf-radius-lg, 20px); box-shadow: var(--pf-shadow, 0 8px 24px rgba(35,38,43,0.06)); overflow: hidden; }
  .pf-leccion-card-body { padding: 28px; }
  /* Sesión en vivo de un evento: tarjeta «Próximo encuentro» y bloque de grabación. */
  .pf-sesion-encuentro, .pf-sesion-grabacion { background: #f3f6ee; border: 1px solid #d5e0c8; border-radius: 16px; }
  .pf-sesion-icono { width: 64px; height: 64px; border-radius: 50%; background: #e3ebd8; color: #3f6b2e; display: flex; align-items: center; justify-content: center; font-size: 1.7rem; }
  .pf-sesion-badge { background: #4f7a3a; font-weight: 600; }
  .pf-sesion-cuenta { background: #e3ebd8; color: #2f5222; border-radius: 999px; padding: .45rem 1rem; display: inline-block; }
  .pf-sesion-btn-reproducir { background: #2f5222; color: #fff; border-radius: 10px; padding: .6rem 1.1rem; }
  .pf-sesion-btn-reproducir:hover { background: #24401a; color: #fff; }
  @media (min-width: 768px) { .pf-sesion-datos { border-left: 1px solid #d5e0c8; border-right: 1px solid #d5e0c8; padding: 0 1.25rem; } }
  @media (max-width: 576px) { .pf-sesion-icono { width: 48px; height: 48px; font-size: 1.3rem; } }

  /* Botón "Marcar como completada" — antes era un btn-outline-success chico
     y discreto, ahora tiene más presencia visual y un estado "hecho" claro. */
  .pf-btn-completar { background: #fff; border: 2px solid #198754; color: #198754; font-weight: 700; padding: 10px 22px; border-radius: 999px; display: inline-flex; align-items: center; gap: 8px; transition: all .15s ease; }
  .pf-btn-completar:hover:not(:disabled) { background: #198754; color: #fff; }
  .pf-btn-completar-hecho { background: #198754; border-color: #198754; color: #fff; opacity: 1; }

  /* Navegación anterior/siguiente — antes eran btn-link discretos, ahora
     botones reales con más peso, "Siguiente" con el color de marca para
     invitar a seguir avanzando. */
  .pf-leccion-nav { display: flex; justify-content: space-between; gap: 12px; }
  .pf-leccion-nav-btn { font-weight: 700; padding: 10px 20px; border-radius: 999px; display: inline-flex; align-items: center; gap: 8px; }
  .pf-leccion-nav-siguiente { background: var(--pf-accent, #f7931e); border-color: var(--pf-accent, #f7931e); color: #fff; margin-left: auto; }
  .pf-leccion-nav-siguiente:hover { background: var(--pf-accent-ink, #7a4a00); border-color: var(--pf-accent-ink, #7a4a00); color: #fff; }
  @media (max-width: 480px) {
    .pf-leccion-nav-label { display: none; }
  }

  /* Lección completada en el temario lateral — mismo verde que el check. La
     lección actual (.active, fondo naranja) no necesita el verde encima: ya
     es obvio cuál es por estar resaltada de otra forma. */
  .pf-leccion-completada:not(.active) { background: rgba(25,135,84,0.08); }
  .pf-leccion-completada:not(.active) { color: var(--pf-ink, #212529); }
</style>

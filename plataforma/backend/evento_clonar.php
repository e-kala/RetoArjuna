<?php
// Clonar un evento completo (panel/admin/eventos.php → «Clonar»).
//
// Se copia lo que DEFINE el evento: la ficha, sus lecciones (con audios,
// materiales, videos, instrumento, quiz y Wizard), el kit promotor, la
// configuración de regalo y, si se pide, su landing page. NUNCA se copia lo
// que generan las personas o las ventas: inscripciones, pagos, progreso,
// certificados, evidencias, foro, sesiones de Wizard, cupones, promociones,
// comisiones, notificaciones ni accesos por grupo.
//
// Detalles que importan:
//   - El evento y la landing nuevos nacen OCULTOS (activo = 0), con slug propio.
//   - Los archivos que el sistema borra del disco al quitarlos (audios
//     protegidos y archivos del kit) se copian físicamente: si la copia
//     compartiera el archivo, borrarlo en un evento lo rompería en el otro.
//   - Un Wizard no puede vivir en dos lecciones (regla 3a): cada uno se clona.
//   - Con «nueva fecha de inicio» todas las fechas (evento y sesiones) se
//     recorren los mismos días.

require_once __DIR__ . '/slug.php';
require_once __DIR__ . '/wizard_ubicaciones.php';

/** Copia una fila con columnas omitidas/sobrescritas; devuelve el id nuevo. */
function evento_clonar_insertar(mysqli $conn, string $tabla, array $fila, array $omitir, array $sobrescribir): int
{
    foreach ($omitir as $c) unset($fila[$c]);
    foreach ($sobrescribir as $c => $v) $fila[$c] = $v;
    $cols = array_keys($fila);
    $sql = 'INSERT INTO `' . $tabla . '` (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
    $stmt = $conn->prepare($sql);
    $vals = array_values($fila);
    if ($vals) $stmt->bind_param(str_repeat('s', count($vals)), ...$vals);
    $stmt->execute();
    $id = (int) $stmt->insert_id;
    $stmt->close();
    return $id;
}

function evento_clonar_filas(mysqli $conn, string $sql, int $id): array
{
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $filas;
}

function evento_clonar_tabla_existe(mysqli $conn, string $tabla): bool
{
    $stmt = $conn->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $stmt->bind_param('s', $tabla);
    $stmt->execute();
    $ok = (bool) $stmt->get_result()->fetch_row();
    $stmt->close();
    return $ok;
}

/**
 * Duplica un archivo de uploads/ (ruta relativa a la raíz de la plataforma)
 * en la misma carpeta con nombre nuevo. Si el original no existe en disco se
 * devuelve la misma ruta (no hay nada que compartir ni que se pueda borrar).
 */
function evento_clonar_archivo(string $ruta, array &$creados): string
{
    $raiz = realpath(__DIR__ . '/..');
    $uploads = realpath($raiz . '/uploads');
    $origen = realpath($raiz . '/' . ltrim($ruta, '/'));
    if (!$origen || !$uploads || !str_starts_with($origen, $uploads . DIRECTORY_SEPARATOR) || !is_file($origen)) return $ruta;
    $ext = pathinfo($origen, PATHINFO_EXTENSION);
    $destino = dirname($origen) . DIRECTORY_SEPARATOR . bin2hex(random_bytes(16)) . ($ext !== '' ? '.' . $ext : '');
    if (!copy($origen, $destino)) throw new RuntimeException('No se pudo copiar el archivo ' . basename($ruta) . '.');
    $creados[] = $destino;
    return dirname(ltrim($ruta, '/')) . '/' . basename($destino);
}

/**
 * Recorre una fecha $segundos (las 'Y-m-d' solo cambian de día, con la
 * diferencia en días de calendario $dias). null/vacío se queda igual.
 */
function evento_clonar_recorrer(?string $fecha, int $segundos, int $dias): ?string
{
    if ($fecha === null || $fecha === '' || str_starts_with($fecha, '0000') || ($segundos === 0 && $dias === 0)) return $fecha;
    $d = new DateTime($fecha);
    if (strlen($fecha) <= 10) {
        $d->modify(($dias >= 0 ? '+' : '') . $dias . ' days');
        return $d->format('Y-m-d');
    }
    $d->modify(($segundos >= 0 ? '+' : '') . $segundos . ' seconds');
    return $d->format('Y-m-d H:i:s');
}

/**
 * @param array $opciones titulo (string), fecha_inicio ('Y-m-d\TH:i' o ''), admin_id (int),
 *   lecciones (int[]|null: ids a copiar; null = todas),
 *   partes (string[]|null: materiales, instrumentos, quizzes, wizards, kit, regalo, landing; null = todas).
 *   Los audios siempre viajan con su lección: están incrustados en su texto.
 * @return array{evento_id:int, landing_id:?int, lecciones:int, wizards:int}
 */
function evento_clonar(mysqli $conn, int $eventoId, array $opciones): array
{
    $ev = evento_clonar_filas($conn, 'SELECT * FROM eventos WHERE id = ?', $eventoId)[0] ?? null;
    if (!$ev) throw new RuntimeException('El evento a clonar no existe.');

    $titulo = trim((string) ($opciones['titulo'] ?? ''));
    if ($titulo === '') $titulo = $ev['titulo'] . ' (copia)';
    $titulo = mb_substr($titulo, 0, 255);

    $todasLasPartes = ['materiales', 'instrumentos', 'quizzes', 'wizards', 'kit', 'regalo', 'landing'];
    $partes = isset($opciones['partes']) && is_array($opciones['partes'])
        ? array_intersect($todasLasPartes, $opciones['partes']) : $todasLasPartes;
    if (array_key_exists('con_landing', $opciones) && !$opciones['con_landing']) $partes = array_diff($partes, ['landing']);
    $quiere = static fn(string $p): bool => in_array($p, $partes, true);
    $leccionesElegidas = isset($opciones['lecciones']) && is_array($opciones['lecciones'])
        ? array_map('intval', $opciones['lecciones']) : null;

    // Todas las fechas se recorren la misma diferencia que la fecha de inicio
    // (así se conservan la duración del evento y la distancia entre sesiones).
    $segundos = 0;
    $dias = 0;
    $nuevaFecha = trim((string) ($opciones['fecha_inicio'] ?? ''));
    if ($nuevaFecha !== '' && !empty($ev['fecha_inicio'])) {
        $nueva = DateTime::createFromFormat('!Y-m-d\TH:i', $nuevaFecha);
        if (!$nueva) {
            $nueva = DateTime::createFromFormat('!Y-m-d', $nuevaFecha);
            if ($nueva) $nueva->setTime(...array_map('intval', explode(':', substr((string) $ev['fecha_inicio'], 11, 8) ?: '00:00:00')));
        }
        if (!$nueva) throw new RuntimeException('La nueva fecha de inicio no es válida.');
        $orig = new DateTime((string) $ev['fecha_inicio']);
        $segundos = $nueva->getTimestamp() - $orig->getTimestamp();
        $dias = (int) (new DateTime($orig->format('Y-m-d')))->diff(new DateTime($nueva->format('Y-m-d')))->format('%r%a');
    }

    // DDL (CREATE TABLE IF NOT EXISTS) ANTES de la transacción: dentro haría commit implícito.
    wizard_ubicaciones_asegurar_esquema($conn);
    wizard_funciones_asegurar_esquema($conn);
    $hayKit = [];
    foreach (['kit_promotor_archivos', 'kit_promotor_mensajes', 'kit_promotor_docs', 'kit_promotor_volantes', 'regalo_configuracion', 'leccion_instrumento_versiones'] as $t) {
        $hayKit[$t] = evento_clonar_tabla_existe($conn, $t);
    }

    $archivosCreados = [];
    $conn->begin_transaction();
    try {
        $slug = ra_slug_unico($conn, 'eventos', ra_slug($titulo, 'evento'));
        $nuevoId = evento_clonar_insertar($conn, 'eventos', $ev, ['id', 'created_at', 'updated_at'], [
            'titulo' => $titulo,
            'slug' => $slug,
            'landing_page_id' => null,
            'fecha_inicio' => evento_clonar_recorrer($ev['fecha_inicio'], $segundos, $dias),
            'fecha_fin' => evento_clonar_recorrer($ev['fecha_fin'], $segundos, $dias),
            'notificacion_evento_enviada_at' => null,
            'video_grabado_url' => null,
            'activo' => 0,
        ]);

        // ── Lecciones y todo lo que cuelga de ellas ──
        $lecciones = evento_clonar_filas($conn, 'SELECT * FROM lecciones WHERE evento_id = ? ORDER BY orden, id', $eventoId);
        if ($leccionesElegidas !== null) {
            $lecciones = array_values(array_filter($lecciones, static fn($l) => in_array((int) $l['id'], $leccionesElegidas, true)));
        }
        $mapaLecciones = [];
        $wizards = 0;
        foreach ($lecciones as $l) {
            $viejaId = (int) $l['id'];
            $nuevaLeccion = evento_clonar_insertar($conn, 'lecciones', $l, ['id'], [
                'evento_id' => $nuevoId,
                'fecha_sesion' => evento_clonar_recorrer($l['fecha_sesion'], $segundos, $dias),
                'sesion_inicio' => evento_clonar_recorrer($l['sesion_inicio'], $segundos, $dias),
                'sesion_fin' => evento_clonar_recorrer($l['sesion_fin'], $segundos, $dias),
                'grabacion_url' => null,
            ]);
            $mapaLecciones[$viejaId] = $nuevaLeccion;

            // Audios protegidos: archivo propio + data-audio-id remapeado en el texto.
            $texto = (string) $l['contenido_texto'];
            $mapaAudios = [];
            foreach (evento_clonar_filas($conn, 'SELECT * FROM leccion_audios WHERE leccion_id = ?', $viejaId) as $a) {
                $mapaAudios[(int) $a['id']] = evento_clonar_insertar($conn, 'leccion_audios', $a, ['id', 'created_at'], [
                    'leccion_id' => $nuevaLeccion,
                    'ruta_archivo' => evento_clonar_archivo((string) $a['ruta_archivo'], $archivosCreados),
                ]);
            }
            if ($mapaAudios) {
                $texto = preg_replace_callback('/data-audio-id="(\d+)"/', static fn($m) => 'data-audio-id="' . ($mapaAudios[(int) $m[1]] ?? $m[1]) . '"', $texto);
            }
            $lecciones[array_search($l['id'], array_column($lecciones, 'id'))]['_texto'] = $texto;

            if ($quiere('materiales')) foreach (['leccion_materiales', 'leccion_videos'] as $t) {
                foreach (evento_clonar_filas($conn, "SELECT * FROM {$t} WHERE leccion_id = ?", $viejaId) as $f) {
                    evento_clonar_insertar($conn, $t, $f, ['id', 'created_at'], ['leccion_id' => $nuevaLeccion]);
                }
            }

            // Instrumento: nace en versión 1 con su instantánea y sus funciones.
            if ($quiere('instrumentos')) foreach (evento_clonar_filas($conn, 'SELECT * FROM leccion_instrumentos WHERE leccion_id = ?', $viejaId) as $ins) {
                $nuevoIns = evento_clonar_insertar($conn, 'leccion_instrumentos', $ins, ['id', 'created_at', 'updated_at'], ['leccion_id' => $nuevaLeccion, 'version' => 1]);
                if ($hayKit['leccion_instrumento_versiones']) {
                    $conn->query('INSERT IGNORE INTO leccion_instrumento_versiones (instrumento_id, version, documento_json, objetivo_pedagogico, criterio_observable)
                        SELECT id, version, documento_json, objetivo_pedagogico, criterio_observable FROM leccion_instrumentos WHERE id = ' . $nuevoIns);
                }
                $conn->query("INSERT INTO recurso_funciones (recurso_tipo, recurso_id, funcion_id, principal, catalogo_version)
                    SELECT recurso_tipo, {$nuevoIns}, funcion_id, principal, catalogo_version FROM recurso_funciones WHERE recurso_tipo = 'instrumento' AND recurso_id = " . (int) $ins['id']);
            }

            // Quiz clásico.
            if ($quiere('quizzes')) foreach (evento_clonar_filas($conn, 'SELECT * FROM quizzes WHERE leccion_id = ?', $viejaId) as $q) {
                $nuevoQuiz = evento_clonar_insertar($conn, 'quizzes', $q, ['id', 'created_at'], ['leccion_id' => $nuevaLeccion]);
                foreach (evento_clonar_filas($conn, 'SELECT * FROM quiz_preguntas WHERE quiz_id = ? ORDER BY orden, id', (int) $q['id']) as $p) {
                    $nuevaPregunta = evento_clonar_insertar($conn, 'quiz_preguntas', $p, ['id'], ['quiz_id' => $nuevoQuiz]);
                    foreach (evento_clonar_filas($conn, 'SELECT * FROM quiz_opciones WHERE pregunta_id = ? ORDER BY orden, id', (int) $p['id']) as $o) {
                        evento_clonar_insertar($conn, 'quiz_opciones', $o, ['id'], ['pregunta_id' => $nuevaPregunta]);
                    }
                }
            }

            // Wizard vigente de la lección: se clona conservando título y estado.
            $vinculo = !$quiere('wizards') ? null : evento_clonar_filas($conn, "SELECT qc.quiz_id, q.titulo, q.estado FROM quiz_dinamico_contenidos qc JOIN quiz_dinamico q ON q.id = qc.quiz_id
                WHERE qc.tipo_contenido = 'leccion' AND qc.contenido_id = ? ORDER BY qc.id DESC LIMIT 1", $viejaId)[0] ?? null;
            if ($vinculo) {
                $nuevoWizard = wizard_clonar($conn, (int) $vinculo['quiz_id'], ['transaccion' => false, 'titulo' => $vinculo['titulo'], 'estado' => $vinculo['estado']]);
                $stmt = $conn->prepare("INSERT INTO quiz_dinamico_contenidos (quiz_id, tipo_contenido, contenido_id) VALUES (?, 'leccion', ?)");
                $stmt->bind_param('ii', $nuevoWizard, $nuevaLeccion);
                $stmt->execute();
                $stmt->close();
                $wizards++;
            }
        }

        // Enlaces entre lecciones del mismo evento → a las lecciones nuevas.
        if ($mapaLecciones) {
            $upd = $conn->prepare('UPDATE lecciones SET contenido_texto = ? WHERE id = ?');
            foreach ($lecciones as $l) {
                $texto = (string) ($l['_texto'] ?? $l['contenido_texto']);
                $nuevo = preg_replace_callback('/(action=leccion(?:&|&amp;)id=)(\d+)(?!\d)/', static fn($m) => $m[1] . ($mapaLecciones[(int) $m[2]] ?? $m[2]), $texto);
                if ($nuevo !== (string) $l['contenido_texto']) {
                    $nid = $mapaLecciones[(int) $l['id']];
                    $upd->bind_param('si', $nuevo, $nid);
                    $upd->execute();
                }
            }
            $upd->close();
        }

        // ── Kit promotor y regalo ──
        if (!$quiere('kit')) $hayKit['kit_promotor_archivos'] = $hayKit['kit_promotor_mensajes'] = $hayKit['kit_promotor_docs'] = $hayKit['kit_promotor_volantes'] = false;
        if (!$quiere('regalo')) $hayKit['regalo_configuracion'] = false;
        if ($hayKit['kit_promotor_archivos']) {
            foreach (evento_clonar_filas($conn, "SELECT * FROM kit_promotor_archivos WHERE tipo = 'evento' AND item_id = ?", $eventoId) as $f) {
                evento_clonar_insertar($conn, 'kit_promotor_archivos', $f, ['id', 'created_at'], [
                    'item_id' => $nuevoId, 'evento_id' => $nuevoId,
                    'ruta' => evento_clonar_archivo((string) $f['ruta'], $archivosCreados),
                ]);
            }
        }
        if ($hayKit['kit_promotor_mensajes']) {
            foreach (evento_clonar_filas($conn, "SELECT * FROM kit_promotor_mensajes WHERE tipo = 'evento' AND item_id = ?", $eventoId) as $f) {
                evento_clonar_insertar($conn, 'kit_promotor_mensajes', $f, ['id', 'created_at', 'updated_at'], ['item_id' => $nuevoId, 'evento_id' => $nuevoId]);
            }
        }
        if ($hayKit['kit_promotor_docs']) {
            foreach (evento_clonar_filas($conn, "SELECT * FROM kit_promotor_docs WHERE tipo = 'evento' AND item_id = ?", $eventoId) as $f) {
                evento_clonar_insertar($conn, 'kit_promotor_docs', $f, ['id', 'created_at', 'updated_at'], ['item_id' => $nuevoId]);
            }
        }
        if ($hayKit['kit_promotor_volantes']) {
            foreach (evento_clonar_filas($conn, "SELECT * FROM kit_promotor_volantes WHERE tipo = 'evento' AND item_id = ?", $eventoId) as $f) {
                evento_clonar_insertar($conn, 'kit_promotor_volantes', $f, ['updated_at'], ['item_id' => $nuevoId]);
            }
        }
        if ($hayKit['regalo_configuracion']) {
            foreach (evento_clonar_filas($conn, 'SELECT * FROM regalo_configuracion WHERE evento_id = ?', $eventoId) as $f) {
                evento_clonar_insertar($conn, 'regalo_configuracion', $f, ['id', 'created_at', 'updated_at'], ['evento_id' => $nuevoId]);
            }
        }

        // ── Landing page ──
        $landingId = null;
        if ($quiere('landing') && !empty($ev['landing_page_id'])) {
            $lp = evento_clonar_filas($conn, 'SELECT * FROM landing_pages WHERE id = ?', (int) $ev['landing_page_id'])[0] ?? null;
            if ($lp) {
                $viejoSlug = preg_quote((string) $ev['slug'], '/');
                $reemplazar = static function (?string $html) use ($viejoSlug, $slug, $eventoId, $nuevoId): ?string {
                    if ($html === null || $html === '') return $html;
                    $html = preg_replace('/\[evento:' . $viejoSlug . '\]/i', '[evento:' . $slug . ']', $html);
                    $html = preg_replace('/(action=evento(?:&|&amp;)slug=)' . $viejoSlug . '(?![a-z0-9\-])/i', '${1}' . $slug, $html);
                    return preg_replace('/(evento_id=)' . $eventoId . '(?!\d)/', '${1}' . $nuevoId, $html);
                };
                $esDeEste = $lp['item_tipo'] === 'evento' && (int) $lp['item_id'] === $eventoId;
                $landingId = evento_clonar_insertar($conn, 'landing_pages', $lp, ['id', 'created_at', 'updated_at'], [
                    'titulo_interno' => mb_substr(($lp['titulo_interno'] ?: $lp['titulo']) . ' (copia para ' . $titulo . ')', 0, 255),
                    'slug' => ra_slug_unico($conn, 'landing_pages', $slug),
                    'item_id' => $esDeEste ? $nuevoId : $lp['item_id'],
                    'contenido_html' => $reemplazar($lp['contenido_html']),
                    'contenido_json' => $reemplazar($lp['contenido_json']),
                    'contenido_secundario' => $reemplazar($lp['contenido_secundario']),
                    'activo' => 0,
                    'creado_por' => (int) ($opciones['admin_id'] ?? 0) ?: $lp['creado_por'],
                ]);
                $stmt = $conn->prepare('UPDATE eventos SET landing_page_id = ? WHERE id = ?');
                $stmt->bind_param('ii', $landingId, $nuevoId);
                $stmt->execute();
                $stmt->close();
            }
        }

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        foreach ($archivosCreados as $a) @unlink($a);
        throw $e;
    }
    return ['evento_id' => $nuevoId, 'landing_id' => $landingId, 'lecciones' => count($mapaLecciones), 'wizards' => $wizards];
}

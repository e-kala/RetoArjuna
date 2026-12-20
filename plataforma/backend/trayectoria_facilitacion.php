<?php
/**
 * Trayectoria de Facilitador(a) Arjuna (prototipo v0.5, dic 2026).
 *
 * Recorrido: completar el Reto (sesiones + retos obligatorios con evidencia)
 * → solicitar formación (con las evidencias privadas que la persona elige)
 * → el admin acepta u orienta → formación (un curso real de la plataforma)
 * + práctica observada con rúbrica → acreditación (acción explícita) →
 * asignación del rol existente «Facilitador(a)» a un curso/evento o grupo,
 * sin fecha de cierre automática.
 *
 * Decisiones de implementación:
 *  - Qué cursos/eventos habilitan la trayectoria: trayectoria_programas.
 *  - Un «reto obligatorio» es una lección marcada en el admin
 *    (lecciones.reto_trayectoria): 'resultado' = resultado validado de su
 *    Wizard/instrumento; 'linea_meta' = publicación pública de Línea de meta
 *    en esa lección, corroborada por un facilitador («Proponer como evidencia»
 *    con resultado Logrado).
 *  - Reconocimiento de participación automático al marcar todas las sesiones:
 *    opción por evento (trayectoria_programas.reconocimiento_auto), apagada por
 *    defecto; la asistencia que marca el admin sigue igual.
 *  - Reconocimiento de cumplimiento: insignia (trayectoria_cumplimientos), sin PDF.
 *  - El admin solo ve las evidencias privadas que la persona eligió para la solicitud.
 */
require_once __DIR__ . '/evidencias.php';
require_once __DIR__ . '/roles_arjuna.php';

const TRAYECTORIA_RETOS = ['no' => 'No es reto obligatorio', 'resultado' => 'Reto: resultado validado de su Wizard o instrumento', 'linea_meta' => 'Reto: Línea de meta pública corroborada por facilitador(a)'];
const TRAYECTORIA_ESTADOS = [
    'enviada' => 'Solicitud enviada', 'orientacion' => 'Requiere completar evidencia', 'aceptada' => 'Aceptada a formación',
    'practica' => 'Práctica en revisión', 'acreditada' => 'Acreditada', 'asignada' => 'Asignada',
];
const TRAYECTORIA_RUBRICA = [
    'claridad' => ['Claridad para explicar la actividad', 'Presenta propósito, instrucciones y cierre de forma comprensible.'],
    'alineacion' => ['Alineación con el objetivo pedagógico', 'Conduce el ejercicio hacia el resultado previsto para la sesión.'],
    'escucha' => ['Escucha y orientación', 'Ayuda a retomar el ejercicio sin responder por la persona.'],
    'privacidad' => ['Límites y privacidad', 'Respeta el alcance asignado y la evidencia que la persona autorizó compartir.'],
    'plataforma' => ['Uso de la plataforma dentro de permisos', 'Trabaja solo con las funciones que el admin habilitó para ese curso o evento.'],
];
const TRAYECTORIA_RUBRICA_VALORES = ['por_revisar' => 'Por revisar', 'logrado' => 'Logrado', 'requiere_practica' => 'Requiere práctica'];
const TRAYECTORIA_HITOS = [
    'sesion' => 'Registrar una sesión obligatoria como finalizada',
    'evidencia' => 'Presentar evidencia del reto correspondiente',
    'corroboracion' => 'Corroborar la publicación pública de Línea de meta del reto',
    'privada' => 'Elegir y compartir un resultado privado',
    'otro' => 'Otro (lo explica el mensaje)',
];

function trayectoria_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    $listo = true;
    evidencias_asegurar_esquema($conn);
    roles_asegurar_esquema($conn);
    $conn->query("CREATE TABLE IF NOT EXISTS trayectoria_config (clave VARCHAR(40) NOT NULL PRIMARY KEY, valor VARCHAR(255) DEFAULT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->query("CREATE TABLE IF NOT EXISTS trayectoria_programas (
        programa_tipo ENUM('curso','evento') NOT NULL, programa_id INT UNSIGNED NOT NULL,
        habilitado TINYINT(1) NOT NULL DEFAULT 1, reconocimiento_auto TINYINT(1) NOT NULL DEFAULT 0,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (programa_tipo, programa_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->query("CREATE TABLE IF NOT EXISTS trayectoria_solicitudes (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        usuario_id INT UNSIGNED NOT NULL,
        programa_tipo ENUM('curso','evento') NOT NULL, programa_id INT UNSIGNED NOT NULL,
        estado ENUM('enviada','orientacion','aceptada','practica','acreditada','asignada') NOT NULL DEFAULT 'enviada',
        mensaje TEXT DEFAULT NULL,
        evidencias_json VARCHAR(1000) NOT NULL DEFAULT '[]',
        consentimiento_at DATETIME NOT NULL,
        orientacion_hito VARCHAR(20) DEFAULT NULL, orientacion_mensaje TEXT DEFAULT NULL, orientada_por INT UNSIGNED DEFAULT NULL, orientada_at DATETIME DEFAULT NULL,
        aceptada_por INT UNSIGNED DEFAULT NULL, aceptada_at DATETIME DEFAULT NULL,
        practica_nota TEXT DEFAULT NULL, practica_at DATETIME DEFAULT NULL,
        rubrica_json TEXT DEFAULT NULL, rubrica_nota TEXT DEFAULT NULL,
        acreditada_por INT UNSIGNED DEFAULT NULL, acreditada_at DATETIME DEFAULT NULL,
        asignacion_id INT UNSIGNED DEFAULT NULL, asignada_por INT UNSIGNED DEFAULT NULL, asignada_at DATETIME DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_ts_usuario (usuario_id),
        KEY idx_ts_estado (estado),
        CONSTRAINT fk_ts_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->query("CREATE TABLE IF NOT EXISTS trayectoria_cumplimientos (
        usuario_id INT UNSIGNED NOT NULL, programa_tipo ENUM('curso','evento') NOT NULL, programa_id INT UNSIGNED NOT NULL,
        otorgado_at DATETIME NOT NULL,
        PRIMARY KEY (usuario_id, programa_tipo, programa_id),
        CONSTRAINT fk_tc_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $c = $conn->query("SHOW COLUMNS FROM lecciones LIKE 'reto_trayectoria'");
    if ($c && $c->num_rows === 0) $conn->query("ALTER TABLE lecciones ADD COLUMN reto_trayectoria VARCHAR(12) NOT NULL DEFAULT 'no'");
}

/* ───────────── Configuración ───────────── */

function trayectoria_config(mysqli $conn, string $clave): ?string
{
    trayectoria_asegurar_esquema($conn);
    $s = $conn->prepare('SELECT valor FROM trayectoria_config WHERE clave=?');
    $s->bind_param('s', $clave);
    $s->execute();
    $v = $s->get_result()->fetch_row()[0] ?? null;
    $s->close();
    return $v;
}

function trayectoria_config_guardar(mysqli $conn, string $clave, ?string $valor): void
{
    trayectoria_asegurar_esquema($conn);
    $s = $conn->prepare('INSERT INTO trayectoria_config (clave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor=VALUES(valor)');
    $s->bind_param('ss', $clave, $valor);
    $s->execute();
    $s->close();
}

function trayectoria_curso_formacion(mysqli $conn): ?array
{
    $id = (int) trayectoria_config($conn, 'curso_formacion_id');
    if (!$id) return null;
    $r = $conn->query('SELECT id, titulo, slug FROM cursos WHERE id=' . $id)->fetch_assoc();
    return $r ?: null;
}

/** Programas configurados (habilitados o con reconocimiento automático). */
function trayectoria_programas(mysqli $conn, bool $soloHabilitados = false): array
{
    trayectoria_asegurar_esquema($conn);
    $rows = $conn->query('SELECT * FROM trayectoria_programas' . ($soloHabilitados ? ' WHERE habilitado=1' : '') . ' ORDER BY programa_tipo, programa_id')->fetch_all(MYSQLI_ASSOC);
    foreach ($rows as &$r) $r['titulo'] = roles_programa_titulo($conn, $r['programa_tipo'], (int) $r['programa_id']);
    return array_values(array_filter($rows, fn($r) => $r['titulo'] !== ''));
}

function trayectoria_programa(mysqli $conn, string $tipo, int $id): ?array
{
    trayectoria_asegurar_esquema($conn);
    $s = $conn->prepare('SELECT * FROM trayectoria_programas WHERE programa_tipo=? AND programa_id=?');
    $s->bind_param('si', $tipo, $id);
    $s->execute();
    $r = $s->get_result()->fetch_assoc();
    $s->close();
    return $r ?: null;
}

function trayectoria_programa_guardar(mysqli $conn, string $tipo, int $id, bool $habilitado, bool $auto): void
{
    if (!in_array($tipo, ['curso', 'evento'], true) || roles_programa_titulo($conn, $tipo, $id) === '') throw new RuntimeException('Elige un curso o evento existente.');
    if ($tipo !== 'evento') $auto = false; // los cursos ya emiten al completar todas las lecciones
    $h = $habilitado ? 1 : 0;
    $a = $auto ? 1 : 0;
    $s = $conn->prepare('INSERT INTO trayectoria_programas (programa_tipo, programa_id, habilitado, reconocimiento_auto) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE habilitado=VALUES(habilitado), reconocimiento_auto=VALUES(reconocimiento_auto)');
    $s->bind_param('siii', $tipo, $id, $h, $a);
    $s->execute();
    $s->close();
}

/* ───────────── Acceso y avance ───────────── */

function trayectoria_tiene_acceso(mysqli $conn, int $usuarioId, string $tipo, int $id): bool
{
    require_once __DIR__ . '/grupos.php';
    if ($tipo === 'curso') return usuario_tiene_acceso_curso($usuarioId, $id);
    return usuario_esta_inscrito_evento($usuarioId, $id) || usuario_tiene_acceso_por_grupo($conn, $usuarioId, 'evento', $id);
}

/** Programa de la trayectoria para esta persona: el de su solicitud o el primero habilitado al que tiene acceso. */
function trayectoria_programa_de_usuario(mysqli $conn, int $usuarioId): ?array
{
    $sol = trayectoria_solicitud($conn, $usuarioId);
    if ($sol) return ['programa_tipo' => $sol['programa_tipo'], 'programa_id' => (int) $sol['programa_id'], 'titulo' => roles_programa_titulo($conn, $sol['programa_tipo'], (int) $sol['programa_id'])];
    foreach (trayectoria_programas($conn, true) as $p) {
        if (trayectoria_tiene_acceso($conn, $usuarioId, $p['programa_tipo'], (int) $p['programa_id'])) return $p;
    }
    return null;
}

/** ¿Se muestra la pestaña «Mi trayectoria»? */
function trayectoria_mostrar_pestana(mysqli $conn, int $usuarioId): bool
{
    try {
        // Camino barato: sin programas habilitados ni solicitud propia no hay pestaña
        // (y no se crea el esquema en cada visita a Mi espacio; lo crea el admin).
        $hay = $conn->query("SELECT (SELECT COUNT(*) FROM trayectoria_programas WHERE habilitado=1) + (SELECT COUNT(*) FROM trayectoria_solicitudes WHERE usuario_id=" . (int) $usuarioId . ')');
        if (!$hay || !(int) $hay->fetch_row()[0]) return false;
        return trayectoria_programa_de_usuario($conn, $usuarioId) !== null;
    } catch (Throwable $e) {
        error_log('trayectoria pestaña: ' . $e->getMessage());
        return false;
    }
}

function trayectoria_lecciones(mysqli $conn, string $tipo, int $id): array
{
    $col = $tipo === 'evento' ? 'evento_id' : 'curso_id';
    return $conn->query("SELECT id, titulo, orden, reto_trayectoria FROM lecciones WHERE $col=" . (int) $id . " AND estado_publicacion='publicado' ORDER BY orden, id")->fetch_all(MYSQLI_ASSOC);
}

/** Publicaciones públicas de la persona en el foro de esa lección (temas y respuestas). */
function trayectoria_publicaciones(mysqli $conn, int $usuarioId, int $leccionId): array
{
    $s = $conn->prepare("SELECT 'foro_tema' tipo, t.id, t.titulo, t.id tema_id FROM foro_temas t WHERE t.usuario_id=? AND t.leccion_id=? AND t.visibilidad='publico' AND t.oculto=0 AND TRIM(t.contenido)<>''
        UNION ALL SELECT 'foro_respuesta', r.id, t.titulo, t.id FROM foro_respuestas r JOIN foro_temas t ON t.id=r.tema_id
        WHERE r.usuario_id=? AND t.leccion_id=? AND r.eliminado_en IS NULL AND t.visibilidad='publico' AND t.oculto=0");
    $s->bind_param('iiii', $usuarioId, $leccionId, $usuarioId, $leccionId);
    $s->execute();
    $r = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $r;
}

/**
 * Hitos de la persona en el programa: sesiones, retos y reconocimientos.
 * Devuelve sesiones, retos, participacion, cumplimiento y elegible.
 */
function trayectoria_estado(mysqli $conn, int $usuarioId, string $tipo, int $id): array
{
    trayectoria_asegurar_esquema($conn);
    $lecciones = trayectoria_lecciones($conn, $tipo, $id);
    $hechas = [];
    if ($lecciones) {
        $col = $tipo === 'evento' ? 'evento_id' : 'curso_id';
        $s = $conn->prepare("SELECT leccion_id FROM progreso WHERE usuario_id=? AND $col=? AND completado=1");
        $s->bind_param('ii', $usuarioId, $id);
        $s->execute();
        foreach ($s->get_result()->fetch_all() as [$l]) $hechas[(int) $l] = true;
        $s->close();
    }
    $sesiones = [];
    foreach ($lecciones as $l) $sesiones[] = ['id' => (int) $l['id'], 'titulo' => $l['titulo'], 'hecha' => isset($hechas[(int) $l['id']])];
    $nHechas = count(array_filter($sesiones, fn($x) => $x['hecha']));

    // Evidencias activas o propuestas de esta persona en el programa, por lección.
    $s = $conn->prepare("SELECT * FROM evidencias WHERE usuario_id=? AND programa_tipo=? AND programa_id=? AND estado<>'rechazada'");
    $s->bind_param('isi', $usuarioId, $tipo, $id);
    $s->execute();
    $porLeccion = [];
    foreach ($s->get_result()->fetch_all(MYSQLI_ASSOC) as $e) $porLeccion[(int) $e['leccion_id']][] = $e;
    $s->close();

    $retos = [];
    $lineasMeta = 0;
    $lineasCorroboradas = 0;
    foreach ($lecciones as $l) {
        $modo = (string) $l['reto_trayectoria'];
        if (!isset(TRAYECTORIA_RETOS[$modo]) || $modo === 'no') continue;
        $evs = $porLeccion[(int) $l['id']] ?? [];
        $reto = ['leccion_id' => (int) $l['id'], 'titulo' => $l['titulo'], 'modo' => $modo, 'cumplido' => false, 'detalle' => '', 'evidencia_id' => null, 'publicacion' => null];
        if ($modo === 'resultado') {
            foreach ($evs as $e) {
                if ($e['estado'] === 'activa' && in_array($e['categoria'], ['wizard', 'instrumento', 'evaluacion'], true) && evidencias_es_aprendizaje($e) && $e['resultado'] === 'logrado') {
                    $reto['cumplido'] = true;
                    $reto['evidencia_id'] = (int) $e['id'];
                    break;
                }
            }
            $pend = array_filter($evs, fn($e) => in_array($e['categoria'], ['wizard', 'instrumento', 'evaluacion'], true));
            $reto['detalle'] = $reto['cumplido'] ? 'Resultado validado: Logrado.' : ($pend ? 'Hay un registro, pero aún no tiene resultado validado «Logrado».' : 'Completa el Wizard o instrumento de esta lección.');
        } else {
            $lineasMeta++;
            $pubs = trayectoria_publicaciones($conn, $usuarioId, (int) $l['id']);
            $visibles = [];
            foreach ($pubs as $p) $visibles[$p['tipo'] . ':' . $p['id']] = $p;
            foreach ($evs as $e) {
                if ($e['categoria'] === 'linea_meta' && $e['resultado'] === 'logrado' && $e['validado_por'] && isset($visibles[$e['origen_clave']])) {
                    $reto['cumplido'] = true;
                    $reto['evidencia_id'] = (int) $e['id'];
                    $reto['publicacion'] = $visibles[$e['origen_clave']];
                    break;
                }
            }
            if ($reto['cumplido']) $lineasCorroboradas++;
            if (!$reto['publicacion'] && $visibles) $reto['publicacion'] = reset($visibles);
            $reto['detalle'] = $reto['cumplido'] ? 'Línea de meta pública corroborada por facilitador(a).'
                : ($visibles ? 'Tu publicación es pública; falta que un(a) facilitador(a) la corrobore.' : 'Publica tu Línea de meta en el foro de esta lección (visible).');
        }
        $retos[] = $reto;
    }
    $retosCumplidos = count(array_filter($retos, fn($r) => $r['cumplido']));

    $col = $tipo === 'evento' ? 'evento_id' : 'curso_id';
    $s = $conn->prepare("SELECT fecha_emision FROM certificados WHERE usuario_id=? AND $col=? LIMIT 1");
    $s->bind_param('ii', $usuarioId, $id);
    $s->execute();
    $participacion = $s->get_result()->fetch_row()[0] ?? null;
    $s->close();

    // Cumplimiento: cada reto de Línea de meta corroborado (y hay al menos uno). Se registra la primera vez.
    $cumplimiento = null;
    $s = $conn->prepare('SELECT otorgado_at FROM trayectoria_cumplimientos WHERE usuario_id=? AND programa_tipo=? AND programa_id=?');
    $s->bind_param('isi', $usuarioId, $tipo, $id);
    $s->execute();
    $cumplimiento = $s->get_result()->fetch_row()[0] ?? null;
    $s->close();
    if (!$cumplimiento && $lineasMeta > 0 && $lineasCorroboradas === $lineasMeta) {
        $s = $conn->prepare('INSERT IGNORE INTO trayectoria_cumplimientos (usuario_id, programa_tipo, programa_id, otorgado_at) VALUES (?,?,?,NOW())');
        $s->bind_param('isi', $usuarioId, $tipo, $id);
        $s->execute();
        $s->close();
        $cumplimiento = date('Y-m-d H:i:s');
    }

    $elegible = $sesiones && $nHechas === count($sesiones) && $retosCumplidos === count($retos);
    return [
        'sesiones' => $sesiones, 'sesiones_total' => count($sesiones), 'sesiones_hechas' => $nHechas,
        'retos' => $retos, 'retos_total' => count($retos), 'retos_cumplidos' => $retosCumplidos,
        'lineas_meta' => $lineasMeta, 'lineas_corroboradas' => $lineasCorroboradas,
        'participacion' => $participacion, 'cumplimiento' => $cumplimiento, 'elegible' => $elegible,
    ];
}

/** Evidencias privadas (de cualquier programa) que la persona puede elegir para la solicitud. */
function trayectoria_evidencias_elegibles(mysqli $conn, int $usuarioId): array
{
    $todas = evidencias_usuario($conn, $usuarioId);
    return array_values(array_filter($todas, fn($e) => $e['estado'] === 'activa'));
}

/* ───────────── Solicitud ───────────── */

function trayectoria_solicitud(mysqli $conn, int $usuarioId): ?array
{
    trayectoria_asegurar_esquema($conn);
    $s = $conn->prepare('SELECT * FROM trayectoria_solicitudes WHERE usuario_id=?');
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $r = $s->get_result()->fetch_assoc();
    $s->close();
    if ($r) $r['evidencias'] = array_map('intval', json_decode((string) $r['evidencias_json'], true) ?: []);
    return $r ?: null;
}

function trayectoria_solicitud_por_id(mysqli $conn, int $id): ?array
{
    trayectoria_asegurar_esquema($conn);
    $r = $conn->query('SELECT * FROM trayectoria_solicitudes WHERE id=' . $id)->fetch_assoc();
    if ($r) $r['evidencias'] = array_map('intval', json_decode((string) $r['evidencias_json'], true) ?: []);
    return $r ?: null;
}

/** Envía (o reenvía tras una orientación) la solicitud de formación. */
function trayectoria_enviar(mysqli $conn, int $usuarioId, array $ids, string $mensaje, bool $consentimiento): void
{
    trayectoria_asegurar_esquema($conn);
    if (!$consentimiento) throw new RuntimeException('Confirma qué evidencias privadas incluye tu solicitud.');
    $prog = trayectoria_programa_de_usuario($conn, $usuarioId);
    if (!$prog) throw new RuntimeException('No tienes un curso o evento habilitado para esta trayectoria.');
    $sol = trayectoria_solicitud($conn, $usuarioId);
    if ($sol && $sol['estado'] !== 'orientacion') throw new RuntimeException('Tu solicitud ya fue enviada.');
    $est = trayectoria_estado($conn, $usuarioId, $prog['programa_tipo'], (int) $prog['programa_id']);
    if (!$est['elegible']) throw new RuntimeException('Aún faltan hitos obligatorios; completa las sesiones y la evidencia de cada reto.');
    $propias = array_column(trayectoria_evidencias_elegibles($conn, $usuarioId), 'id');
    $ids = array_values(array_intersect(array_map('intval', $ids), array_map('intval', $propias)));
    $json = json_encode(array_slice($ids, 0, 60));
    $mensaje = trim(mb_substr($mensaje, 0, 2000)) ?: null;
    if ($sol) {
        $s = $conn->prepare("UPDATE trayectoria_solicitudes SET estado='enviada', evidencias_json=?, mensaje=?, consentimiento_at=NOW() WHERE id=?");
        $s->bind_param('ssi', $json, $mensaje, $sol['id']);
    } else {
        $s = $conn->prepare('INSERT INTO trayectoria_solicitudes (usuario_id, programa_tipo, programa_id, evidencias_json, mensaje, consentimiento_at) VALUES (?,?,?,?,?,NOW())');
        $pid = (int) $prog['programa_id'];
        $s->bind_param('isiss', $usuarioId, $prog['programa_tipo'], $pid, $json, $mensaje);
    }
    $s->execute();
    $s->close();
}

/** Cambiar solo la selección de evidencias privadas (antes de la aceptación). */
function trayectoria_cambiar_evidencias(mysqli $conn, int $usuarioId, array $ids): void
{
    $sol = trayectoria_solicitud($conn, $usuarioId);
    if (!$sol || !in_array($sol['estado'], ['enviada', 'orientacion'], true)) throw new RuntimeException('Solo puedes cambiar la selección mientras tu solicitud está en revisión.');
    $propias = array_map('intval', array_column(trayectoria_evidencias_elegibles($conn, $usuarioId), 'id'));
    $json = json_encode(array_values(array_intersect(array_map('intval', $ids), $propias)));
    $s = $conn->prepare('UPDATE trayectoria_solicitudes SET evidencias_json=?, consentimiento_at=NOW() WHERE id=?');
    $s->bind_param('si', $json, $sol['id']);
    $s->execute();
    $s->close();
}

/* ───────────── Formación ───────────── */

function trayectoria_formacion(mysqli $conn, int $usuarioId): array
{
    $curso = trayectoria_curso_formacion($conn);
    if (!$curso) return ['curso' => null, 'modulos' => [], 'hechos' => 0];
    $mods = trayectoria_lecciones($conn, 'curso', (int) $curso['id']);
    $s = $conn->prepare('SELECT leccion_id FROM progreso WHERE usuario_id=? AND curso_id=? AND completado=1');
    $s->bind_param('ii', $usuarioId, $curso['id']);
    $s->execute();
    $hechas = array_flip(array_map(fn($r) => (int) $r[0], $s->get_result()->fetch_all()));
    $s->close();
    $out = [];
    foreach ($mods as $m) $out[] = ['id' => (int) $m['id'], 'titulo' => $m['titulo'], 'hecho' => isset($hechas[(int) $m['id']])];
    return ['curso' => $curso, 'modulos' => $out, 'hechos' => count(array_filter($out, fn($m) => $m['hecho']))];
}

function trayectoria_solicitar_practica(mysqli $conn, int $usuarioId, string $nota): void
{
    $sol = trayectoria_solicitud($conn, $usuarioId);
    if (!$sol || $sol['estado'] !== 'aceptada') throw new RuntimeException('La valoración de práctica se pide después de ser aceptado(a) a la formación.');
    $f = trayectoria_formacion($conn, $usuarioId);
    if ($f['curso'] && $f['hechos'] < count($f['modulos'])) throw new RuntimeException('Completa primero los módulos de la formación.');
    $nota = trim(mb_substr($nota, 0, 2000));
    if ($nota === '') throw new RuntimeException('Describe brevemente la práctica que realizaste (cuándo, con qué grupo y qué parte condujiste).');
    $s = $conn->prepare("UPDATE trayectoria_solicitudes SET estado='practica', practica_nota=?, practica_at=NOW() WHERE id=?");
    $s->bind_param('si', $nota, $sol['id']);
    $s->execute();
    $s->close();
}

/* ───────────── Decisiones del admin ───────────── */

function trayectoria_notificar(int $usuarioId, string $titulo, string $mensaje, int $adminId): void
{
    require_once __DIR__ . '/notificaciones.php';
    try {
        notificacion_crear($usuarioId, 'aviso_admin', $titulo, $mensaje, 'panel/dashboard.php?action=trayectoria', $adminId);
    } catch (Throwable $e) {
        error_log('trayectoria notificar: ' . $e->getMessage());
    }
}

function trayectoria_admin_accion(mysqli $conn, string $accion, array $d, int $adminId): string
{
    trayectoria_asegurar_esquema($conn);
    if ($accion === 'config') {
        $curso = (int) ($d['curso_formacion_id'] ?? 0);
        if ($curso && roles_programa_titulo($conn, 'curso', $curso) === '') throw new RuntimeException('Ese curso no existe.');
        trayectoria_config_guardar($conn, 'curso_formacion_id', $curso ? (string) $curso : null);
        return 'Curso de formación guardado.';
    }
    if ($accion === 'programa') {
        [$tipo, $id] = array_pad(explode(':', (string) ($d['programa'] ?? '')), 2, '0');
        trayectoria_programa_guardar($conn, $tipo, (int) $id, !empty($d['habilitado']), !empty($d['reconocimiento_auto']));
        return 'Configuración del curso/evento guardada.';
    }
    $sol = trayectoria_solicitud_por_id($conn, (int) ($d['solicitud_id'] ?? 0));
    if (!$sol) throw new RuntimeException('No encontramos esa solicitud.');
    $uid = (int) $sol['usuario_id'];
    $sid = (int) $sol['id'];
    switch ($accion) {
        case 'orientar':
            if (!in_array($sol['estado'], ['enviada', 'orientacion'], true)) throw new RuntimeException('Solo se orienta una solicitud en revisión.');
            $hito = (string) ($d['hito'] ?? '');
            if (!isset(TRAYECTORIA_HITOS[$hito])) throw new RuntimeException('Elige el hito que falta.');
            $msg = trim(mb_substr((string) ($d['mensaje'] ?? ''), 0, 2000));
            if ($msg === '') throw new RuntimeException('Escribe el mensaje de orientación.');
            $s = $conn->prepare("UPDATE trayectoria_solicitudes SET estado='orientacion', orientacion_hito=?, orientacion_mensaje=?, orientada_por=?, orientada_at=NOW() WHERE id=?");
            $s->bind_param('ssii', $hito, $msg, $adminId, $sid);
            $s->execute();
            $s->close();
            trayectoria_notificar($uid, 'Tu solicitud de formación necesita un hito más', TRAYECTORIA_HITOS[$hito], $adminId);
            return 'Orientación enviada.';
        case 'aceptar':
            if ($sol['estado'] !== 'enviada') throw new RuntimeException('Solo se acepta una solicitud enviada.');
            $s = $conn->prepare("UPDATE trayectoria_solicitudes SET estado='aceptada', aceptada_por=?, aceptada_at=NOW() WHERE id=?");
            $s->bind_param('ii', $adminId, $sid);
            $s->execute();
            $s->close();
            $curso = trayectoria_curso_formacion($conn);
            if ($curso) {
                $s = $conn->prepare("INSERT IGNORE INTO curso_inscripciones (usuario_id, curso_id, metodo, activada_por) VALUES (?,?,'manual',?)");
                $s->bind_param('iii', $uid, $curso['id'], $adminId);
                $s->execute();
                $s->close();
            }
            trayectoria_notificar($uid, 'Fuiste aceptado(a) a la formación para facilitadores', $curso ? 'Ya tienes acceso al curso «' . $curso['titulo'] . '».' : 'Revisa tu trayectoria.', $adminId);
            return 'Solicitud aceptada' . ($curso ? ' y acceso dado al curso de formación.' : '. (No hay curso de formación configurado.)');
        case 'rubrica':
        case 'acreditar':
            if (!in_array($sol['estado'], ['aceptada', 'practica'], true)) throw new RuntimeException('La rúbrica se registra durante la formación.');
            $rub = [];
            foreach (TRAYECTORIA_RUBRICA as $k => $_) {
                $v = (string) ($d['rubrica'][$k] ?? 'por_revisar');
                $rub[$k] = isset(TRAYECTORIA_RUBRICA_VALORES[$v]) ? $v : 'por_revisar';
            }
            $json = json_encode($rub);
            $nota = trim(mb_substr((string) ($d['rubrica_nota'] ?? ''), 0, 2000)) ?: null;
            $s = $conn->prepare('UPDATE trayectoria_solicitudes SET rubrica_json=?, rubrica_nota=? WHERE id=?');
            $s->bind_param('ssi', $json, $nota, $sid);
            $s->execute();
            $s->close();
            if ($accion === 'rubrica') return 'Rúbrica guardada.';
            if ($sol['estado'] !== 'practica') throw new RuntimeException('Rúbrica guardada. Para acreditar, la persona debe haber pedido la valoración de su práctica.');
            if (count(array_filter($rub, fn($v) => $v === 'logrado')) !== count(TRAYECTORIA_RUBRICA)) throw new RuntimeException('Rúbrica guardada. Para acreditar, todos los criterios deben estar en «Logrado».');
            if ($uid === $adminId) throw new RuntimeException('Otro responsable debe acreditar tu propia formación.');
            // La acreditación marca la verificación en el rol sin activarlo: activar es la asignación.
            $s = $conn->prepare("INSERT INTO usuario_roles (usuario_id, rol, estado, motivo, asignado_por, acreditado, acreditacion_nota) VALUES (?, 'facilitador', 'invitado', 'Acreditado por la trayectoria de facilitación', ?, 1, 'Trayectoria de facilitación: módulos y práctica observada')
                ON DUPLICATE KEY UPDATE acreditado=1, acreditacion_nota='Trayectoria de facilitación: módulos y práctica observada'");
            $s->bind_param('ii', $uid, $adminId);
            $s->execute();
            $s->close();
            roles_de($conn, $uid, true);
            roles_auditar($conn, $adminId, 'trayectoria_acreditar', 'usuario_roles', $uid, 'Trayectoria de facilitación');
            $s = $conn->prepare("UPDATE trayectoria_solicitudes SET estado='acreditada', acreditada_por=?, acreditada_at=NOW() WHERE id=?");
            $s->bind_param('ii', $adminId, $sid);
            $s->execute();
            $s->close();
            trayectoria_notificar($uid, 'Acreditación registrada', 'Tu formación como Facilitador(a) Arjuna quedó acreditada. La asignación es una decisión aparte del admin.', $adminId);
            return 'Acreditación registrada. Asignar el rol es un paso aparte.';
        case 'asignar':
            if (!in_array($sol['estado'], ['acreditada', 'asignada'], true)) throw new RuntimeException('Primero registra la acreditación.');
            [$tipo, $ref] = array_pad(explode(':', (string) ($d['alcance'] ?? '')), 2, '0');
            $ref = (int) $ref;
            if (!in_array($tipo, ['curso', 'evento', 'grupo'], true) || roles_programa_titulo($conn, $tipo, $ref) === '') throw new RuntimeException('Elige el curso, evento o grupo.');
            $motivo = trim((string) ($d['motivo'] ?? '')) ?: 'Asignación desde la trayectoria de facilitación';
            roles_asignar($conn, $uid, 'facilitador', 'activo', $motivo, $adminId, true);
            // Cambiar de alcance finaliza la asignación anterior de esta trayectoria.
            if ($sol['asignacion_id']) {
                $prev = $conn->query('SELECT tipo, ref_id, estado FROM rol_facilitacion WHERE id=' . (int) $sol['asignacion_id'])->fetch_assoc();
                if ($prev && $prev['estado'] === 'vigente' && ($prev['tipo'] !== $tipo || (int) $prev['ref_id'] !== $ref)) roles_finalizar($conn, 'rol_facilitacion', (int) $sol['asignacion_id'], 'Cambio de alcance desde la trayectoria', $adminId);
            }
            $s = $conn->prepare("SELECT id FROM rol_facilitacion WHERE facilitador_id=? AND tipo=? AND ref_id=? AND estado='vigente'");
            $s->bind_param('isi', $uid, $tipo, $ref);
            $s->execute();
            $asigId = (int) ($s->get_result()->fetch_row()[0] ?? 0);
            $s->close();
            if (!$asigId) {
                $alcanceTxt = $tipo === 'grupo' ? 'Grupo de ' . roles_programa_titulo($conn, $sol['programa_tipo'], (int) $sol['programa_id']) : null;
                roles_facilitacion_asignar($conn, ['facilitador_id' => $uid, 'tipo' => $tipo, 'ref_id' => $ref, 'alcance' => $alcanceTxt, 'motivo' => $motivo], $adminId);
                $asigId = (int) $conn->insert_id;
                $s = $conn->prepare("SELECT id FROM rol_facilitacion WHERE facilitador_id=? AND tipo=? AND ref_id=? AND estado='vigente'");
                $s->bind_param('isi', $uid, $tipo, $ref);
                $s->execute();
                $asigId = (int) ($s->get_result()->fetch_row()[0] ?? $asigId);
                $s->close();
            }
            $s = $conn->prepare("UPDATE trayectoria_solicitudes SET estado='asignada', asignacion_id=?, asignada_por=?, asignada_at=NOW() WHERE id=?");
            $s->bind_param('iii', $asigId, $adminId, $sid);
            $s->execute();
            $s->close();
            trayectoria_notificar($uid, 'Te asignaron como Facilitador(a) Arjuna', roles_programa_titulo($conn, $tipo, $ref), $adminId);
            return 'Facilitador(a) Arjuna asignado(a). La asignación continúa hasta que la cambies.';
    }
    throw new RuntimeException('Acción no válida.');
}

/** Datos de la asignación vigente creada por la trayectoria. */
function trayectoria_asignacion(mysqli $conn, ?int $asignacionId): ?array
{
    if (!$asignacionId) return null;
    $a = $conn->query('SELECT * FROM rol_facilitacion WHERE id=' . (int) $asignacionId)->fetch_assoc();
    if (!$a) return null;
    $a['titulo'] = roles_programa_titulo($conn, $a['tipo'], (int) $a['ref_id']);
    return $a;
}

/** Grupos con acceso al programa (para elegir el alcance de la asignación). */
function trayectoria_grupos_de_programa(mysqli $conn, string $tipo, int $id): array
{
    $s = $conn->prepare('SELECT g.id, g.nombre FROM grupos g JOIN grupo_acceso_contenido a ON a.grupo_id=g.id WHERE a.tipo_contenido=? AND a.contenido_id=? AND g.activo=1 ORDER BY g.nombre');
    $s->bind_param('si', $tipo, $id);
    $s->execute();
    $r = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $r;
}

/** Reconocimiento automático de participación al marcar todas las sesiones (opción por evento). */
function trayectoria_reconocimiento_auto(mysqli $conn, int $usuarioId, int $eventoId): void
{
    // Consulta directa (sin crear el esquema): si la tabla aún no existe, no hay nada que emitir.
    try {
        $p = $conn->query("SELECT reconocimiento_auto FROM trayectoria_programas WHERE programa_tipo='evento' AND programa_id=" . (int) $eventoId)->fetch_row();
    } catch (Throwable $e) {
        return;
    }
    if (!$p || !(int) $p[0]) return;
    $lecciones = trayectoria_lecciones($conn, 'evento', $eventoId);
    if (!$lecciones) return;
    $s = $conn->prepare('SELECT COUNT(DISTINCT p.leccion_id) FROM progreso p JOIN lecciones l ON l.id=p.leccion_id AND l.estado_publicacion=\'publicado\' WHERE p.usuario_id=? AND p.evento_id=? AND p.completado=1');
    $s->bind_param('ii', $usuarioId, $eventoId);
    $s->execute();
    $n = (int) $s->get_result()->fetch_row()[0];
    $s->close();
    if ($n < count($lecciones)) return;
    if (!trayectoria_tiene_acceso($conn, $usuarioId, 'evento', $eventoId)) return;
    require_once __DIR__ . '/certificados.php';
    verificar_y_emitir_reconocimiento_evento($usuarioId, $eventoId);
}

/** Para el panel de Facilitación: Líneas de meta públicas en retos de sus programas que aún no se corroboran. */
function trayectoria_por_corroborar(mysqli $conn, int $facilitadorId): array
{
    trayectoria_asegurar_esquema($conn);
    $out = [];
    foreach (roles_mis_facilitaciones($conn, $facilitadorId) as $a) {
        if (!in_array($a['tipo'], ['curso', 'evento'], true)) continue;
        $p = trayectoria_programa($conn, $a['tipo'], (int) $a['ref_id']);
        if (!$p || !(int) $p['habilitado']) continue;
        $col = $a['tipo'] === 'evento' ? 'evento_id' : 'curso_id';
        $ref = (int) $a['ref_id'];
        $rows = $conn->query("SELECT x.tipo, x.id, x.usuario_id, x.titulo, x.tema_id, x.leccion_titulo FROM (
              SELECT 'foro_tema' tipo, t.id, t.usuario_id, t.titulo, t.id tema_id, l.titulo leccion_titulo, t.created_at FROM foro_temas t JOIN lecciones l ON l.id=t.leccion_id
               WHERE l.$col=$ref AND l.reto_trayectoria='linea_meta' AND t.visibilidad='publico' AND t.oculto=0 AND TRIM(t.contenido)<>'' -- sin el tema ancla (nace vacío)
              UNION ALL
              SELECT 'foro_respuesta', r.id, r.usuario_id, t.titulo, t.id, l.titulo, r.created_at FROM foro_respuestas r JOIN foro_temas t ON t.id=r.tema_id JOIN lecciones l ON l.id=t.leccion_id
               WHERE l.$col=$ref AND l.reto_trayectoria='linea_meta' AND r.eliminado_en IS NULL AND t.visibilidad='publico' AND t.oculto=0
            ) x WHERE x.usuario_id<>$facilitadorId AND NOT EXISTS (SELECT 1 FROM evidencias e WHERE e.usuario_id=x.usuario_id AND e.origen_clave=CONCAT(x.tipo, ':', x.id) AND e.estado<>'rechazada')
            ORDER BY x.created_at DESC LIMIT 50")->fetch_all(MYSQLI_ASSOC);
        foreach ($rows as $r) {
            $r['autora'] = evidencias_nombre($conn, (int) $r['usuario_id']);
            $r['programa'] = $a['titulo'];
            $r['url'] = (defined('BASE_URL') ? BASE_URL : '') . '/foro/tema.php?id=' . (int) $r['tema_id'] . ($r['tipo'] === 'foro_respuesta' ? '#respuesta-' . (int) $r['id'] : '');
            $out[] = $r;
        }
    }
    return $out;
}

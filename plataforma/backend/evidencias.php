<?php
/**
 * Repositorio «Experiencias y aprendizajes» (3a Actualización v1.4 §5).
 *
 * Cuatro categorías: líneas de meta (publicaciones del foro propuestas por un
 * facilitador y aceptadas por la estudiante), evaluaciones (subtipo «Examen
 * formal» = quizzes existentes; «Revisión» = revisión con criterio enlazada a
 * la publicación o actividad), evidencias de Wizards y resultados de
 * instrumentos interactivos.
 *
 * - Todo Wizard/instrumento completado registra participación. Solo es
 *   «evidencia de aprendizaje» con objetivo + criterio + resultado validado.
 * - Las respuestas de origen no se duplican: se enlaza la sesión. Excepción:
 *   el instrumento borra sus respuestas al «empezar uno nuevo», así que su
 *   registro guarda una instantánea legible para no perder la fuente.
 * - Permiso por par evidencia–destinatario, desactivado por defecto,
 *   revocable; destinatarios solo de asignaciones vigentes pertinentes.
 * - Perfil trazable: cada afirmación guarda los IDs de evidencias que la
 *   sostienen. Diagnóstico: solo a solicitud, sobre evidencias elegidas.
 */
require_once __DIR__ . '/wizard_funciones.php';

const EVIDENCIAS_CATEGORIAS = [
    'linea_meta' => 'Líneas de meta',
    'evaluacion' => 'Evaluaciones',
    'wizard' => 'Evidencias de Wizards',
    'instrumento' => 'Resultados de instrumentos interactivos',
];
const EVIDENCIAS_RESULTADOS = [
    'participacion' => 'Participación',
    'pendiente' => 'Pendiente de evaluación',
    'logrado' => 'Logrado',
    'parcial' => 'Parcial',
    'no_demostrado' => 'No demostrado',
];
const EVIDENCIAS_METODOS = [
    'automatica' => 'Regla automática',
    'autoevaluacion' => 'Autoevaluación explícita',
    'revision' => 'Revisión de una persona asignada',
    'examen' => 'Examen formal',
];

function evidencias_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    $listo = true;
    wizard_funciones_asegurar_esquema($conn);
    $conn->query("CREATE TABLE IF NOT EXISTS evidencias (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        usuario_id INT UNSIGNED NOT NULL,
        categoria ENUM('linea_meta','evaluacion','wizard','instrumento') NOT NULL,
        subtipo VARCHAR(20) DEFAULT NULL,
        origen_tipo VARCHAR(20) NOT NULL,
        origen_id INT UNSIGNED NOT NULL,
        origen_clave VARCHAR(80) NOT NULL,
        recurso_id INT UNSIGNED DEFAULT NULL,
        recurso_version INT UNSIGNED DEFAULT NULL,
        programa_tipo ENUM('curso','evento') DEFAULT NULL,
        programa_id INT UNSIGNED DEFAULT NULL,
        leccion_id INT UNSIGNED DEFAULT NULL,
        titulo VARCHAR(255) NOT NULL,
        resumen TEXT DEFAULT NULL,
        contenido_json MEDIUMTEXT DEFAULT NULL,
        objetivo TEXT DEFAULT NULL,
        criterio TEXT DEFAULT NULL,
        metodo VARCHAR(20) DEFAULT NULL,
        resultado ENUM('participacion','pendiente','logrado','parcial','no_demostrado') NOT NULL DEFAULT 'participacion',
        validado_por INT UNSIGNED DEFAULT NULL,
        validado_at DATETIME DEFAULT NULL,
        validacion_nota TEXT DEFAULT NULL,
        proceso_id INT UNSIGNED DEFAULT NULL,
        accion_id INT UNSIGNED DEFAULT NULL,
        area VARCHAR(180) DEFAULT NULL,
        funciones_json VARCHAR(500) DEFAULT NULL,
        estado ENUM('activa','propuesta','rechazada') NOT NULL DEFAULT 'activa',
        propuesta_por INT UNSIGNED DEFAULT NULL,
        aceptada_at DATETIME DEFAULT NULL,
        fecha DATETIME NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_ev_origen (usuario_id, origen_clave),
        KEY idx_ev_usuario (usuario_id, estado),
        CONSTRAINT fk_ev_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->query("CREATE TABLE IF NOT EXISTS evidencia_permisos (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        evidencia_id INT UNSIGNED NOT NULL,
        destinatario_id INT UNSIGNED NOT NULL,
        concedido_por INT UNSIGNED NOT NULL,
        alcance VARCHAR(20) NOT NULL DEFAULT 'ver',
        estado ENUM('activo','revocado') NOT NULL DEFAULT 'activo',
        concedido_at DATETIME NOT NULL,
        revocado_at DATETIME DEFAULT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_ep (evidencia_id, destinatario_id),
        KEY idx_ep_dest (destinatario_id, estado),
        CONSTRAINT fk_ep_evidencia FOREIGN KEY (evidencia_id) REFERENCES evidencias (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->query("CREATE TABLE IF NOT EXISTS perfil_afirmaciones (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        usuario_id INT UNSIGNED NOT NULL,
        tipo ENUM('sintesis','diagnostico') NOT NULL,
        diagnostico_id INT UNSIGNED DEFAULT NULL,
        texto TEXT NOT NULL,
        evidencias_json VARCHAR(1000) NOT NULL,
        calculo_version VARCHAR(20) NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_pa_usuario (usuario_id, tipo),
        CONSTRAINT fk_pa_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->query("CREATE TABLE IF NOT EXISTS evidencia_diagnosticos (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        usuario_id INT UNSIGNED NOT NULL,
        evidencias_json VARCHAR(2000) NOT NULL,
        estado ENUM('procesando','completado','error') NOT NULL DEFAULT 'procesando',
        alcance TEXT DEFAULT NULL,
        error VARCHAR(500) DEFAULT NULL,
        modelo VARCHAR(100) DEFAULT NULL,
        solicitado_at DATETIME NOT NULL,
        completado_at DATETIME DEFAULT NULL,
        PRIMARY KEY (id),
        KEY idx_ed_usuario (usuario_id),
        CONSTRAINT fk_ed_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/* ───────────── Clasificación ───────────── */

/** Solo es aprendizaje con objetivo, criterio y un resultado validado. */
function evidencias_es_aprendizaje(array $e): bool
{
    return trim((string) $e['objetivo']) !== '' && trim((string) $e['criterio']) !== ''
        && !empty($e['validado_at']) && in_array($e['resultado'], ['logrado', 'parcial', 'no_demostrado'], true);
}

function evidencias_clasificacion(array $e): string
{
    if ($e['estado'] === 'propuesta') return 'Propuesta pendiente';
    if (evidencias_es_aprendizaje($e)) return 'Evidencia de aprendizaje';
    return $e['resultado'] === 'pendiente' ? 'Pendiente de evaluación' : 'Participación';
}

/** Resultado inicial según objetivo/criterio/método configurados en el recurso. */
function evidencias_resultado_inicial(?string $objetivo, ?string $criterio, ?string $metodo): array
{
    if (trim((string) $objetivo) === '' || trim((string) $criterio) === '') return ['participacion', null, null];
    if ($metodo === 'automatica') return ['logrado', 'automatica', date('Y-m-d H:i:s')];
    return ['pendiente', in_array($metodo, ['autoevaluacion', 'revision'], true) ? $metodo : null, null];
}

/* ───────────── Registro desde las fuentes ───────────── */

function evidencias_programa_de_leccion(mysqli $conn, ?int $leccionId): array
{
    if (!$leccionId) return [null, null];
    $s = $conn->prepare('SELECT curso_id, evento_id FROM lecciones WHERE id=?');
    $s->bind_param('i', $leccionId);
    $s->execute();
    $l = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$l) return [null, null];
    return $l['curso_id'] !== null ? ['curso', (int) $l['curso_id']] : ($l['evento_id'] !== null ? ['evento', (int) $l['evento_id']] : [null, null]);
}

function evidencias_insertar(mysqli $conn, array $d): int
{
    evidencias_asegurar_esquema($conn);
    $campos = ['usuario_id', 'categoria', 'subtipo', 'origen_tipo', 'origen_id', 'origen_clave', 'recurso_id', 'recurso_version', 'programa_tipo', 'programa_id', 'leccion_id', 'titulo', 'resumen', 'contenido_json', 'objetivo', 'criterio', 'metodo', 'resultado', 'validado_por', 'validado_at', 'validacion_nota', 'proceso_id', 'accion_id', 'area', 'funciones_json', 'estado', 'propuesta_por', 'fecha'];
    $valores = [];
    foreach ($campos as $c) $valores[] = $d[$c] ?? null;
    $sql = 'INSERT INTO evidencias (' . implode(',', $campos) . ') VALUES (' . implode(',', array_fill(0, count($campos), '?')) . ')
        ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)';
    $s = $conn->prepare($sql);
    $s->bind_param(str_repeat('s', count($campos)), ...$valores);
    $s->execute();
    $id = (int) $conn->insert_id;
    $s->close();
    return $id;
}

/** Registra (una vez) la evidencia de una sesión de Wizard completada. */
function evidencias_registrar_wizard(mysqli $conn, int $sesionId): ?int
{
    evidencias_asegurar_esquema($conn);
    $s = $conn->prepare("SELECT s.*, q.titulo FROM quiz_dinamico_sesiones s JOIN quiz_dinamico q ON q.id=s.quiz_id WHERE s.id=? AND s.estado='completada' AND s.es_preview=0");
    $s->bind_param('i', $sesionId);
    $s->execute();
    $ses = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$ses) return null;
    // Solo la configuración que tenía la sesión al iniciar (instantánea); las
    // sesiones antiguas sin instantánea quedan como participación.
    $cfg = json_decode((string) ($ses['config_json'] ?? ''), true) ?: [];
    [$resultado, $metodo, $validadoAt] = evidencias_resultado_inicial($cfg['objetivo'] ?? null, $cfg['criterio'] ?? null, $cfg['metodo'] ?? null);
    [$pTipo, $pId] = evidencias_programa_de_leccion($conn, $ses['leccion_id'] ? (int) $ses['leccion_id'] : null);
    $funciones = $cfg['funciones'] ?? recurso_funciones_de($conn, 'wizard', (int) $ses['quiz_id']);
    return evidencias_insertar($conn, [
        'usuario_id' => $ses['usuario_id'], 'categoria' => 'wizard', 'origen_tipo' => 'wizard_sesion', 'origen_id' => $sesionId,
        'origen_clave' => 'wizard_sesion:' . $sesionId, 'recurso_id' => $ses['quiz_id'], 'recurso_version' => $ses['quiz_version'] ?: 1,
        'programa_tipo' => $pTipo, 'programa_id' => $pId, 'leccion_id' => $ses['leccion_id'],
        'titulo' => $ses['titulo'], 'resumen' => $ses['ia_resumen'] ? mb_strimwidth((string) $ses['ia_resumen'], 0, 1200, '…') : null,
        'objetivo' => $cfg['objetivo'] ?? null, 'criterio' => $cfg['criterio'] ?? null, 'metodo' => $metodo, 'resultado' => $resultado, 'validado_at' => $validadoAt,
        'proceso_id' => $ses['proceso_id'], 'accion_id' => $ses['accion_id'] ?? null,
        'funciones_json' => json_encode(array_values(array_filter(array_merge([$funciones['principal'] ?? null], $funciones['secundarias'] ?? []))) ?: null),
        'estado' => 'activa', 'fecha' => $ses['completada_at'] ?: date('Y-m-d H:i:s'),
    ]);
}

/** Registra el resultado de un instrumento recién completado (siempre, aunque quede pendiente). */
function evidencias_registrar_instrumento(mysqli $conn, int $instrumentoId, int $usuarioId): ?int
{
    evidencias_asegurar_esquema($conn);
    require_once __DIR__ . '/leccion_instrumento.php';
    $s = $conn->prepare('SELECT i.*, e.completado_at, e.mi_proceso_proceso_id FROM leccion_instrumentos i JOIN leccion_instrumento_estado e ON e.instrumento_id=i.id AND e.usuario_id=? WHERE i.id=? AND e.completado_at IS NOT NULL');
    $s->bind_param('ii', $usuarioId, $instrumentoId);
    $s->execute();
    $i = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$i) return null;
    $documento = json_decode((string) $i['documento_json'], true) ?: [];
    $valores = leccion_instrumento_valores_usuario($conn, $instrumentoId, $usuarioId);
    $respuestas = [];
    foreach (($documento['paginas'] ?? []) as $pagina) {
        foreach (($pagina['campos'] ?? []) as $campo) {
            $v = $valores[$campo['key']] ?? null;
            if (leccion_instrumento_valor_vacio($v)) continue;
            $respuestas[] = ['pregunta' => (string) ($campo['etiqueta'] ?? $campo['key']), 'respuesta' => leccion_instrumento_texto_respuesta($campo, $v)];
        }
    }
    [$resultado, $metodo, $validadoAt] = evidencias_resultado_inicial($i['objetivo_pedagogico'] ?? null, $i['criterio_observable'] ?? null, $i['metodo_validacion'] ?? null);
    [$pTipo, $pId] = evidencias_programa_de_leccion($conn, (int) $i['leccion_id']);
    $f = recurso_funciones_de($conn, 'instrumento', $instrumentoId);
    return evidencias_insertar($conn, [
        'usuario_id' => $usuarioId, 'categoria' => 'instrumento', 'origen_tipo' => 'instrumento', 'origen_id' => $instrumentoId,
        'origen_clave' => 'instrumento:' . $instrumentoId . ':' . $i['completado_at'], 'recurso_id' => $instrumentoId, 'recurso_version' => $i['version'] ?? 1,
        'programa_tipo' => $pTipo, 'programa_id' => $pId, 'leccion_id' => $i['leccion_id'],
        'titulo' => (string) ($documento['titulo'] ?? 'Instrumento interactivo'),
        'contenido_json' => json_encode($respuestas, JSON_UNESCAPED_UNICODE),
        'objetivo' => $i['objetivo_pedagogico'] ?? null, 'criterio' => $i['criterio_observable'] ?? null, 'metodo' => $metodo, 'resultado' => $resultado, 'validado_at' => $validadoAt,
        'funciones_json' => json_encode(array_values(array_filter(array_merge([$f['principal']], $f['secundarias'])))) ?: null,
        'estado' => 'activa', 'fecha' => $i['completado_at'],
    ]);
}

/** Examen formal (quizzes existentes) → Evaluación, subtipo examen_formal. */
function evidencias_registrar_examen(mysqli $conn, int $intentoId): ?int
{
    evidencias_asegurar_esquema($conn);
    $s = $conn->prepare('SELECT i.*, q.titulo, q.leccion_id, q.puntaje_minimo_aprobar FROM quiz_intentos i JOIN quizzes q ON q.id=i.quiz_id WHERE i.id=?');
    $s->bind_param('i', $intentoId);
    $s->execute();
    $i = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$i) return null;
    [$pTipo, $pId] = evidencias_programa_de_leccion($conn, $i['leccion_id'] ? (int) $i['leccion_id'] : null);
    return evidencias_insertar($conn, [
        'usuario_id' => $i['usuario_id'], 'categoria' => 'evaluacion', 'subtipo' => 'examen_formal', 'origen_tipo' => 'quiz_intento', 'origen_id' => $intentoId,
        'origen_clave' => 'quiz_intento:' . $intentoId, 'recurso_id' => $i['quiz_id'],
        'programa_tipo' => $pTipo, 'programa_id' => $pId, 'leccion_id' => $i['leccion_id'],
        'titulo' => $i['titulo'], 'resumen' => 'Resultado: ' . (int) $i['puntaje'] . ' de ' . (int) $i['total_preguntas'] . ($i['aprobado'] ? ' · aprobado' : ' · no aprobado'),
        'objetivo' => 'Aprobar el examen «' . $i['titulo'] . '».', 'criterio' => 'Puntaje mínimo para aprobar: ' . (int) $i['puntaje_minimo_aprobar'] . '%.',
        'metodo' => 'examen', 'resultado' => $i['aprobado'] ? 'logrado' : 'no_demostrado', 'validado_at' => $i['created_at'],
        'estado' => 'activa', 'fecha' => $i['created_at'],
    ]);
}

/** Lleva al repositorio lo ya registrado en las fuentes y aún no reflejado (sin inferir contexto). */
function evidencias_sincronizar_usuario(mysqli $conn, int $usuarioId): void
{
    evidencias_asegurar_esquema($conn);
    $s = $conn->prepare("SELECT s.id FROM quiz_dinamico_sesiones s LEFT JOIN evidencias e ON e.usuario_id=s.usuario_id AND e.origen_clave=CONCAT('wizard_sesion:', s.id)
        WHERE s.usuario_id=? AND s.estado='completada' AND s.es_preview=0 AND e.id IS NULL");
    $s->bind_param('i', $usuarioId);
    $s->execute();
    foreach ($s->get_result()->fetch_all() as [$id]) evidencias_registrar_wizard($conn, (int) $id);
    $s->close();
    if ($conn->query("SHOW TABLES LIKE 'quiz_intentos'")->num_rows) {
        $s = $conn->prepare("SELECT i.id FROM quiz_intentos i LEFT JOIN evidencias e ON e.usuario_id=i.usuario_id AND e.origen_clave=CONCAT('quiz_intento:', i.id) WHERE i.usuario_id=? AND e.id IS NULL");
        $s->bind_param('i', $usuarioId);
        $s->execute();
        foreach ($s->get_result()->fetch_all() as [$id]) evidencias_registrar_examen($conn, (int) $id);
        $s->close();
    }
    if ($conn->query("SHOW TABLES LIKE 'leccion_instrumento_estado'")->num_rows) {
        $s = $conn->prepare("SELECT x.instrumento_id FROM leccion_instrumento_estado x LEFT JOIN evidencias e ON e.usuario_id=x.usuario_id AND e.origen_clave=CONCAT('instrumento:', x.instrumento_id, ':', x.completado_at)
            WHERE x.usuario_id=? AND x.completado_at IS NOT NULL AND e.id IS NULL");
        $s->bind_param('i', $usuarioId);
        $s->execute();
        foreach ($s->get_result()->fetch_all() as [$id]) evidencias_registrar_instrumento($conn, (int) $id, $usuarioId);
        $s->close();
    }
}

/* ───────────── Consulta ───────────── */

function evidencias_programa_titulo(mysqli $conn, ?string $tipo, ?int $id): string
{
    static $cache = [];
    if (!$tipo || !$id) return '';
    $k = $tipo . $id;
    if (!isset($cache[$k])) {
        $s = $conn->prepare($tipo === 'evento' ? 'SELECT titulo FROM eventos WHERE id=?' : 'SELECT titulo FROM cursos WHERE id=?');
        $s->bind_param('i', $id);
        $s->execute();
        $cache[$k] = (string) ($s->get_result()->fetch_row()[0] ?? '');
        $s->close();
    }
    return $cache[$k];
}

function evidencias_enriquecer(mysqli $conn, array $e): array
{
    $e['programa_titulo'] = evidencias_programa_titulo($conn, $e['programa_tipo'], $e['programa_id'] ? (int) $e['programa_id'] : null);
    $e['funciones'] = array_map('intval', json_decode((string) ($e['funciones_json'] ?? ''), true) ?: []);
    $e['clasificacion'] = evidencias_clasificacion($e);
    $e['es_aprendizaje'] = evidencias_es_aprendizaje($e);
    $e['leccion_titulo'] = '';
    if ($e['leccion_id']) {
        $s = $conn->prepare('SELECT titulo FROM lecciones WHERE id=?');
        $s->bind_param('i', $e['leccion_id']);
        $s->execute();
        $e['leccion_titulo'] = (string) ($s->get_result()->fetch_row()[0] ?? '');
        $s->close();
    }
    if ($e['proceso_id']) {
        $s = $conn->prepare('SELECT cambio FROM usuario_wizard_procesos WHERE id=? AND usuario_id=?');
        $s->bind_param('ii', $e['proceso_id'], $e['usuario_id']);
        $s->execute();
        $e['cambio'] = (string) ($s->get_result()->fetch_row()[0] ?? '');
        $s->close();
    }
    if ($e['accion_id']) {
        $s = $conn->prepare('SELECT a.descripcion FROM usuario_wizard_acciones a JOIN usuario_wizard_procesos p ON p.id=a.proceso_id WHERE a.id=? AND p.usuario_id=?');
        $s->bind_param('ii', $e['accion_id'], $e['usuario_id']);
        $s->execute();
        $e['accion'] = (string) ($s->get_result()->fetch_row()[0] ?? '');
        $s->close();
    }
    if ($e['propuesta_por']) $e['propuesta_por_nombre'] = evidencias_nombre($conn, (int) $e['propuesta_por']);
    if ($e['validado_por']) $e['validado_por_nombre'] = evidencias_nombre($conn, (int) $e['validado_por']);
    $e['origen_url'] = evidencias_origen_url($conn, $e);
    return $e;
}

function evidencias_nombre(mysqli $conn, int $usuarioId): string
{
    $s = $conn->prepare('SELECT username_cache FROM usuarios_perfil WHERE id=?');
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $n = (string) ($s->get_result()->fetch_row()[0] ?? '');
    $s->close();
    return $n !== '' ? $n : '#' . $usuarioId;
}

function evidencias_origen_url(mysqli $conn, array $e): string
{
    $base = defined('BASE_URL') ? BASE_URL : '';
    switch ($e['origen_tipo']) {
        case 'wizard_sesion': return $base . '/panel/dashboard.php?action=mis_quizzes&sesion=' . (int) $e['origen_id'];
        case 'instrumento':
        case 'quiz_intento': return $e['leccion_id'] ? $base . '/index.php?action=leccion&id=' . (int) $e['leccion_id'] : '';
        case 'foro_tema':
        case 'foro_respuesta':
            $temaId = (int) $e['origen_id'];
            if ($e['origen_tipo'] === 'foro_respuesta') {
                $s = $conn->prepare('SELECT tema_id FROM foro_respuestas WHERE id=?');
                $s->bind_param('i', $temaId);
                $s->execute();
                $temaId = (int) ($s->get_result()->fetch_row()[0] ?? 0);
                $s->close();
            }
            return $temaId ? $base . '/foro/tema.php?id=' . $temaId . ($e['origen_tipo'] === 'foro_respuesta' ? '#respuesta-' . (int) $e['origen_id'] : '') : '';
    }
    return '';
}

/** Evidencias de la persona (activas y propuestas pendientes), más recientes primero. */
function evidencias_usuario(mysqli $conn, int $usuarioId): array
{
    evidencias_sincronizar_usuario($conn, $usuarioId);
    $s = $conn->prepare("SELECT * FROM evidencias WHERE usuario_id=? AND estado IN ('activa','propuesta') ORDER BY estado='propuesta' DESC, fecha DESC, id DESC");
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $filas = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return array_map(static fn($e) => evidencias_enriquecer($conn, $e), $filas);
}

function evidencias_propia(mysqli $conn, int $id, int $usuarioId): ?array
{
    evidencias_asegurar_esquema($conn);
    $s = $conn->prepare('SELECT * FROM evidencias WHERE id=? AND usuario_id=?');
    $s->bind_param('ii', $id, $usuarioId);
    $s->execute();
    $e = $s->get_result()->fetch_assoc();
    $s->close();
    return $e ?: null;
}

/* ───────────── Acciones de la estudiante ───────────── */

function evidencias_autoevaluar(mysqli $conn, int $id, int $usuarioId, string $resultado): void
{
    $e = evidencias_propia($conn, $id, $usuarioId);
    if (!$e || $e['estado'] !== 'activa') throw new RuntimeException('Evidencia no encontrada.');
    if ($e['metodo'] !== 'autoevaluacion') throw new RuntimeException('Esta evidencia no se valida por autoevaluación.');
    if (!in_array($resultado, ['logrado', 'parcial', 'no_demostrado', 'pendiente'], true)) throw new RuntimeException('Resultado no válido.');
    $validado = $resultado === 'pendiente' ? null : date('Y-m-d H:i:s');
    $por = $resultado === 'pendiente' ? null : $usuarioId;
    $s = $conn->prepare('UPDATE evidencias SET resultado=?, validado_at=?, validado_por=? WHERE id=?');
    $s->bind_param('ssii', $resultado, $validado, $por, $id);
    $s->execute();
    $s->close();
}

/** Vínculo opcional y explícito con Mi proceso (no crea ni modifica cambios/acciones). */
function evidencias_vincular_proceso(mysqli $conn, int $id, int $usuarioId, string $tipo, int $refId, string $area = ''): void
{
    $e = evidencias_propia($conn, $id, $usuarioId);
    if (!$e || $e['estado'] !== 'activa') throw new RuntimeException('Evidencia no encontrada.');
    $proceso = $accion = null;
    $areaTxt = null;
    if ($tipo === 'cambio' || $tipo === 'accion') {
        $sql = $tipo === 'cambio'
            ? 'SELECT p.id, NULL FROM usuario_wizard_procesos p WHERE p.id=? AND p.usuario_id=? AND p.estado<>\'archivado\''
            : 'SELECT p.id, a.id FROM usuario_wizard_acciones a JOIN usuario_wizard_procesos p ON p.id=a.proceso_id WHERE a.id=? AND p.usuario_id=?';
        $s = $conn->prepare($sql);
        $s->bind_param('ii', $refId, $usuarioId);
        $s->execute();
        $f = $s->get_result()->fetch_row();
        $s->close();
        if (!$f) throw new RuntimeException('Elige uno de tus cambios o acciones.');
        [$proceso, $accion] = [(int) $f[0], $f[1] !== null ? (int) $f[1] : null];
    } elseif ($tipo === 'area') {
        $areaTxt = mb_substr(trim($area), 0, 180);
        if ($areaTxt === '') throw new RuntimeException('Elige un área de vida.');
    } elseif ($tipo !== 'ninguno') {
        throw new RuntimeException('Vínculo no válido.');
    }
    $s = $conn->prepare('UPDATE evidencias SET proceso_id=?, accion_id=?, area=? WHERE id=?');
    $s->bind_param('iisi', $proceso, $accion, $areaTxt, $id);
    $s->execute();
    $s->close();
}

function evidencias_responder_propuesta(mysqli $conn, int $id, int $usuarioId, bool $aceptar): void
{
    $e = evidencias_propia($conn, $id, $usuarioId);
    if (!$e || $e['estado'] !== 'propuesta') throw new RuntimeException('Propuesta no encontrada.');
    // Aceptar la añade al repositorio propio; NO concede permisos para compartirla.
    $s = $conn->prepare($aceptar ? "UPDATE evidencias SET estado='activa', aceptada_at=NOW() WHERE id=?" : "UPDATE evidencias SET estado='rechazada' WHERE id=?");
    $s->bind_param('i', $id);
    $s->execute();
    $s->close();
}

/* ───────────── Propuestas desde el foro ───────────── */

/** Publicación del foro (tema o respuesta) con su autor y curso/evento. */
function evidencias_publicacion_foro(mysqli $conn, string $tipo, int $id): ?array
{
    $sql = $tipo === 'foro_respuesta'
        ? 'SELECT r.id, r.usuario_id, r.contenido, t.titulo, t.curso_id, t.evento_id, t.leccion_id, t.id AS tema_id FROM foro_respuestas r JOIN foro_temas t ON t.id=r.tema_id WHERE r.id=? AND r.eliminado_en IS NULL'
        : 'SELECT t.id, t.usuario_id, t.contenido, t.titulo, t.curso_id, t.evento_id, t.leccion_id, t.id AS tema_id FROM foro_temas t WHERE t.id=?';
    $s = $conn->prepare($sql);
    $s->bind_param('i', $id);
    $s->execute();
    $p = $s->get_result()->fetch_assoc();
    $s->close();
    return $p ?: null;
}

/** ¿Tiene esta persona una asignación de facilitación pertinente para la publicación? */
function evidencias_puede_proponer(mysqli $conn, int $facilitadorId, array $pub): bool
{
    if ((int) $pub['usuario_id'] === $facilitadorId) return false;
    require_once __DIR__ . '/roles_arjuna.php';
    if ($pub['curso_id'] && roles_facilita($conn, $facilitadorId, 'curso', (int) $pub['curso_id'])) return true;
    if ($pub['evento_id'] && roles_facilita($conn, $facilitadorId, 'evento', (int) $pub['evento_id'])) return true;
    // Facilitación de un grupo al que pertenece la autora.
    $s = $conn->prepare("SELECT 1 FROM rol_facilitacion f JOIN grupo_usuarios g ON g.grupo_id=f.ref_id AND g.usuario_id=?
        WHERE f.facilitador_id=? AND f.tipo='grupo' AND f.estado='vigente' AND (f.hasta IS NULL OR f.hasta>=CURDATE()) LIMIT 1");
    $s->bind_param('ii', $pub['usuario_id'], $facilitadorId);
    $s->execute();
    $ok = (bool) $s->get_result()->fetch_row();
    $s->close();
    return $ok && roles_tiene($conn, $facilitadorId, 'facilitador');
}

function evidencias_proponer_foro(mysqli $conn, int $facilitadorId, string $tipo, int $id, string $categoria, string $criterio, string $resultado, string $nota): int
{
    evidencias_asegurar_esquema($conn);
    if (!in_array($tipo, ['foro_tema', 'foro_respuesta'], true)) throw new RuntimeException('Publicación no válida.');
    $pub = evidencias_publicacion_foro($conn, $tipo, $id);
    if (!$pub) throw new RuntimeException('No encontramos esa publicación.');
    if (!evidencias_puede_proponer($conn, $facilitadorId, $pub)) throw new RuntimeException('Solo una persona facilitadora asignada a este curso, evento o grupo puede proponer esta publicación.');
    if (!in_array($categoria, ['linea_meta', 'revision'], true)) throw new RuntimeException('Elige el tipo de evidencia.');
    $criterio = trim(mb_substr($criterio, 0, 1000));
    if ($criterio === '') throw new RuntimeException('Escribe el criterio con que la revisaste.');
    if (!in_array($resultado, ['pendiente', 'logrado', 'parcial', 'no_demostrado'], true)) $resultado = 'pendiente';
    $texto = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $pub['contenido']), ENT_QUOTES, 'UTF-8')));
    $validado = $resultado === 'pendiente' ? null : date('Y-m-d H:i:s');
    $esRevision = $categoria === 'revision';
    $existente = $conn->prepare('SELECT id, estado FROM evidencias WHERE usuario_id=? AND origen_clave=?');
    $clave = $tipo . ':' . $id;
    $existente->bind_param('is', $pub['usuario_id'], $clave);
    $existente->execute();
    $ya = $existente->get_result()->fetch_assoc();
    $existente->close();
    if ($ya && $ya['estado'] === 'activa') throw new RuntimeException('La estudiante ya tiene esta publicación en sus evidencias.');
    if ($ya) $conn->query('DELETE FROM evidencias WHERE id=' . (int) $ya['id']); // propuesta anterior o rechazada: se reemplaza
    [$pTipo, $pId] = $pub['curso_id'] ? ['curso', (int) $pub['curso_id']] : ($pub['evento_id'] ? ['evento', (int) $pub['evento_id']] : [null, null]);
    return evidencias_insertar($conn, [
        'usuario_id' => $pub['usuario_id'], 'categoria' => $esRevision ? 'evaluacion' : 'linea_meta', 'subtipo' => $esRevision ? 'revision' : null,
        'origen_tipo' => $tipo, 'origen_id' => $id, 'origen_clave' => $clave,
        'programa_tipo' => $pTipo, 'programa_id' => $pId, 'leccion_id' => $pub['leccion_id'],
        'titulo' => (string) $pub['titulo'], 'resumen' => mb_strimwidth($texto, 0, 600, '…'),
        'criterio' => $criterio, 'metodo' => 'revision', 'resultado' => $resultado, 'validado_por' => $validado ? $facilitadorId : null, 'validado_at' => $validado,
        'validacion_nota' => trim(mb_substr($nota, 0, 1000)) ?: null,
        'estado' => 'propuesta', 'propuesta_por' => $facilitadorId, 'fecha' => date('Y-m-d H:i:s'),
    ]);
}

/* ───────────── Permisos para compartir ───────────── */

/** Personas con asignación vigente pertinente que pueden recibir esta evidencia. */
function evidencias_destinatarios(mysqli $conn, array $e): array
{
    require_once __DIR__ . '/roles_arjuna.php';
    roles_asegurar_esquema($conn);
    $usuarioId = (int) $e['usuario_id'];
    $out = [];
    $vigente = "estado='vigente' AND (hasta IS NULL OR hasta>=CURDATE())";
    if ($e['programa_tipo'] && $e['programa_id']) {
        $s = $conn->prepare("SELECT DISTINCT facilitador_id FROM rol_facilitacion WHERE tipo=? AND ref_id=? AND $vigente");
        $s->bind_param('si', $e['programa_tipo'], $e['programa_id']);
        $s->execute();
        foreach ($s->get_result()->fetch_all() as [$id]) $out[(int) $id] = 'Facilitador(a) de ' . evidencias_programa_titulo($conn, $e['programa_tipo'], (int) $e['programa_id']);
        $s->close();
    }
    $s = $conn->prepare("SELECT DISTINCT f.facilitador_id, f.ref_id FROM rol_facilitacion f JOIN grupo_usuarios g ON g.grupo_id=f.ref_id AND g.usuario_id=? WHERE f.tipo='grupo' AND f.$vigente");
    $s->bind_param('i', $usuarioId);
    $s->execute();
    foreach ($s->get_result()->fetch_all() as [$id, $grupo]) $out[(int) $id] ??= 'Facilitador(a) de tu grupo';
    $s->close();
    // Mentoría formativa: vigente, con consentimiento y del mismo programa (o de una ruta/grupo).
    $s = $conn->prepare("SELECT mentor_id, suplente_id, programa_tipo, programa_id FROM rol_mentoria WHERE participante_id=? AND consentimiento='aceptado' AND $vigente");
    $s->bind_param('i', $usuarioId);
    $s->execute();
    foreach ($s->get_result()->fetch_all(MYSQLI_ASSOC) as $m) {
        $pertinente = in_array($m['programa_tipo'], ['ruta', 'grupo'], true) || !$e['programa_id']
            || ($m['programa_tipo'] === $e['programa_tipo'] && (int) $m['programa_id'] === (int) $e['programa_id']);
        if (!$pertinente) continue;
        foreach ([$m['mentor_id'], $m['suplente_id']] as $id) if ($id) $out[(int) $id] ??= 'Mentor(a) Arjuna';
    }
    $s->close();
    unset($out[$usuarioId]);
    $lista = [];
    foreach ($out as $id => $papel) $lista[] = ['id' => $id, 'nombre' => evidencias_nombre($conn, $id), 'papel' => $papel];
    return $lista;
}

function evidencias_permisos_de(mysqli $conn, int $evidenciaId): array
{
    $s = $conn->prepare('SELECT * FROM evidencia_permisos WHERE evidencia_id=?');
    $s->bind_param('i', $evidenciaId);
    $s->execute();
    $out = [];
    foreach ($s->get_result()->fetch_all(MYSQLI_ASSOC) as $p) $out[(int) $p['destinatario_id']] = $p;
    $s->close();
    return $out;
}

function evidencias_permiso_cambiar(mysqli $conn, int $evidenciaId, int $usuarioId, int $destinatarioId, bool $conceder): void
{
    $e = evidencias_propia($conn, $evidenciaId, $usuarioId);
    if (!$e || $e['estado'] !== 'activa') throw new RuntimeException('Evidencia no encontrada.');
    if ($conceder) {
        if (!in_array($destinatarioId, array_column(evidencias_destinatarios($conn, $e), 'id'), true)) {
            throw new RuntimeException('Esa persona no tiene una asignación vigente para esta evidencia.');
        }
        $s = $conn->prepare("INSERT INTO evidencia_permisos (evidencia_id, destinatario_id, concedido_por, estado, concedido_at) VALUES (?,?,?,'activo',NOW())
            ON DUPLICATE KEY UPDATE estado='activo', concedido_at=NOW(), revocado_at=NULL, concedido_por=VALUES(concedido_por)");
        $s->bind_param('iii', $evidenciaId, $destinatarioId, $usuarioId);
    } else {
        $s = $conn->prepare("UPDATE evidencia_permisos SET estado='revocado', revocado_at=NOW() WHERE evidencia_id=? AND destinatario_id=?");
        $s->bind_param('ii', $evidenciaId, $destinatarioId);
    }
    $s->execute();
    $s->close();
}

/**
 * ¿Puede el destinatario ver la evidencia? Permiso activo + asignación aún
 * vigente (si la asignación terminó, el acceso se retira aunque no se revoque).
 */
function evidencias_puede_ver(mysqli $conn, array $e, int $destinatarioId): bool
{
    $s = $conn->prepare("SELECT 1 FROM evidencia_permisos WHERE evidencia_id=? AND destinatario_id=? AND estado='activo'");
    $s->bind_param('ii', $e['id'], $destinatarioId);
    $s->execute();
    $ok = (bool) $s->get_result()->fetch_row();
    $s->close();
    return $ok && in_array($destinatarioId, array_column(evidencias_destinatarios($conn, $e), 'id'), true);
}

/** Evidencias compartidas con esta persona (para su panel de facilitación o mentoría). */
function evidencias_compartidas_con(mysqli $conn, int $destinatarioId): array
{
    evidencias_asegurar_esquema($conn);
    $s = $conn->prepare("SELECT e.* FROM evidencia_permisos p JOIN evidencias e ON e.id=p.evidencia_id AND e.estado='activa'
        WHERE p.destinatario_id=? AND p.estado='activo' ORDER BY p.concedido_at DESC");
    $s->bind_param('i', $destinatarioId);
    $s->execute();
    $filas = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    $out = [];
    foreach ($filas as $e) {
        if (!evidencias_puede_ver($conn, $e, $destinatarioId)) continue;
        $e = evidencias_enriquecer($conn, $e);
        $e['autora'] = evidencias_nombre($conn, (int) $e['usuario_id']);
        $out[] = $e;
    }
    return $out;
}

/** Revisión por una persona asignada con permiso (método «revision»). */
function evidencias_revisar(mysqli $conn, int $evidenciaId, int $revisorId, string $resultado, string $nota): void
{
    evidencias_asegurar_esquema($conn);
    $s = $conn->prepare("SELECT * FROM evidencias WHERE id=? AND estado='activa'");
    $s->bind_param('i', $evidenciaId);
    $s->execute();
    $e = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$e || !evidencias_puede_ver($conn, $e, $revisorId)) throw new RuntimeException('No tienes acceso a esta evidencia.');
    if ($e['metodo'] !== 'revision') throw new RuntimeException('Esta evidencia no se valida por revisión.');
    if (!in_array($resultado, ['logrado', 'parcial', 'no_demostrado'], true)) throw new RuntimeException('Elige un resultado.');
    $nota = trim(mb_substr($nota, 0, 1000)) ?: null;
    $s = $conn->prepare('UPDATE evidencias SET resultado=?, validado_por=?, validado_at=NOW(), validacion_nota=? WHERE id=?');
    $s->bind_param('sisi', $resultado, $revisorId, $nota, $evidenciaId);
    $s->execute();
    $s->close();
}

/* ───────────── Perfil trazable ───────────── */

const EVIDENCIAS_PERFIL_VERSION = 'sintesis-1';

/**
 * Síntesis determinista del perfil: cada afirmación sale de registros
 * concretos y guarda sus IDs. Se recalcula y persiste al consultarla.
 */
function evidencias_perfil_sintesis(mysqli $conn, int $usuarioId, array $evidencias): array
{
    $activas = array_values(array_filter($evidencias, static fn($e) => $e['estado'] === 'activa'));
    $afirmaciones = [];
    $aprendizaje = array_values(array_filter($activas, static fn($e) => $e['es_aprendizaje']));
    foreach (['logrado' => 'logrado', 'parcial' => 'parcial', 'no_demostrado' => 'no demostrado'] as $res => $txt) {
        $grupo = array_values(array_filter($aprendizaje, static fn($e) => $e['resultado'] === $res));
        if ($grupo) {
            $afirmaciones[] = ['texto' => count($grupo) === 1
                ? 'Un registro con objetivo y criterio tiene resultado validado «' . $txt . '»: «' . $grupo[0]['titulo'] . '».'
                : count($grupo) . ' registros con objetivo y criterio tienen resultado validado «' . $txt . '».', 'ids' => array_column($grupo, 'id')];
        }
    }
    $examenes = array_values(array_filter($activas, static fn($e) => $e['subtipo'] === 'examen_formal'));
    foreach ($examenes as $x) $afirmaciones[] = ['texto' => 'Una evaluación formal registra: ' . $x['resumen'] . ' («' . $x['titulo'] . '»).', 'ids' => [$x['id']]];
    $catalogo = array_column(wizard_funciones_catalogo($conn, true), 'nombre_publico', 'id');
    $porFuncion = [];
    foreach ($activas as $e) foreach ($e['funciones'] as $f) $porFuncion[$f][] = $e['id'];
    arsort($porFuncion);
    foreach (array_slice($porFuncion, 0, 3, true) as $f => $ids) {
        if (count($ids) < 2 || !isset($catalogo[$f])) continue;
        $afirmaciones[] = ['texto' => count($ids) . ' registros trabajan la función «' . $catalogo[$f] . '».', 'ids' => $ids];
    }
    $participacion = array_values(array_filter($activas, static fn($e) => in_array($e['categoria'], ['wizard', 'instrumento'], true) && !$e['es_aprendizaje']));
    if ($participacion) {
        $afirmaciones[] = ['texto' => count($participacion) . ' recorridos o instrumentos completados cuentan como participación (aún sin resultado validado).', 'ids' => array_column($participacion, 'id')];
    }
    // Persistir texto, versión de cálculo e IDs que la sostienen.
    $conn->query("DELETE FROM perfil_afirmaciones WHERE usuario_id=" . (int) $usuarioId . " AND tipo='sintesis'");
    $s = $conn->prepare("INSERT INTO perfil_afirmaciones (usuario_id, tipo, texto, evidencias_json, calculo_version) VALUES (?, 'sintesis', ?, ?, ?)");
    $version = EVIDENCIAS_PERFIL_VERSION;
    foreach ($afirmaciones as $a) {
        $ids = json_encode(array_map('intval', $a['ids']));
        $s->bind_param('isss', $usuarioId, $a['texto'], $ids, $version);
        $s->execute();
    }
    $s->close();
    return $afirmaciones;
}

/* ───────────── Diagnóstico opcional (Asistente Arjuna) ───────────── */

function evidencias_diagnosticos(mysqli $conn, int $usuarioId): array
{
    evidencias_asegurar_esquema($conn);
    $s = $conn->prepare('SELECT * FROM evidencia_diagnosticos WHERE usuario_id=? ORDER BY id DESC LIMIT 5');
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $diag = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    foreach ($diag as &$d) {
        $s = $conn->prepare("SELECT texto, evidencias_json FROM perfil_afirmaciones WHERE usuario_id=? AND tipo='diagnostico' AND diagnostico_id=? ORDER BY id");
        $s->bind_param('ii', $usuarioId, $d['id']);
        $s->execute();
        $d['inferencias'] = array_map(static fn($r) => ['texto' => $r['texto'], 'ids' => json_decode($r['evidencias_json'], true) ?: []], $s->get_result()->fetch_all(MYSQLI_ASSOC));
        $s->close();
    }
    return $diag;
}

/** Genera el diagnóstico SOLO a solicitud y SOLO con las evidencias elegidas. */
function evidencias_diagnostico_solicitar(mysqli $conn, int $usuarioId, array $ids): int
{
    evidencias_asegurar_esquema($conn);
    require_once __DIR__ . '/wizard_ia.php';
    require_once __DIR__ . '/asistente_arjuna.php';
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) throw new RuntimeException('Elige al menos una evidencia.');
    if (count($ids) > 30) throw new RuntimeException('Elige como máximo 30 evidencias.');
    $elegidas = [];
    foreach ($ids as $id) {
        $e = evidencias_propia($conn, $id, $usuarioId);
        if (!$e || $e['estado'] !== 'activa') throw new RuntimeException('Una de las evidencias elegidas no es tuya o no está disponible.');
        $e = evidencias_enriquecer($conn, $e);
        $item = ['id' => (int) $e['id'], 'tipo' => EVIDENCIAS_CATEGORIAS[$e['categoria']], 'titulo' => $e['titulo'], 'curso_o_evento' => $e['programa_titulo'],
            'resumen' => (string) $e['resumen'], 'objetivo' => (string) $e['objetivo'], 'criterio' => (string) $e['criterio'],
            'resultado' => EVIDENCIAS_RESULTADOS[$e['resultado']], 'clasificacion' => $e['clasificacion']];
        if ($e['categoria'] === 'wizard') {
            $s = $conn->prepare('SELECT p.enunciado, COALESCE(NULLIF(r.texto_respuesta,\'\'), o.texto) v FROM quiz_dinamico_respuestas r JOIN quiz_dinamico_preguntas p ON p.id=r.pregunta_id LEFT JOIN quiz_dinamico_opciones o ON o.id=r.opcion_id WHERE r.sesion_id=? ORDER BY r.id LIMIT 30');
            $s->bind_param('i', $e['origen_id']);
            $s->execute();
            $item['respuestas'] = array_map(static fn($r) => ['pregunta' => $r[0], 'respuesta' => mb_strimwidth((string) $r[1], 0, 800, '…')], $s->get_result()->fetch_all());
            $s->close();
        } elseif ($e['contenido_json']) {
            $item['respuestas'] = json_decode($e['contenido_json'], true) ?: [];
        }
        $elegidas[] = $item;
    }
    $idsJson = json_encode($ids);
    $s = $conn->prepare("INSERT INTO evidencia_diagnosticos (usuario_id, evidencias_json, estado, solicitado_at) VALUES (?, ?, 'procesando', NOW())");
    $s->bind_param('is', $usuarioId, $idsJson);
    $s->execute();
    $diagId = (int) $s->insert_id;
    $s->close();
    try {
        if (!wizard_ia_esta_lista()) throw new RuntimeException('El Asistente Arjuna no está configurado en este entorno.');
        $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['alcance', 'inferencias'], 'properties' => [
            'alcance' => ['type' => 'string'],
            'inferencias' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['texto', 'evidencias'], 'properties' => [
                'texto' => ['type' => 'string'], 'evidencias' => ['type' => 'array', 'items' => ['type' => 'integer']]]]],
        ]];
        $instrucciones = asistente_arjuna_system_prompt($conn) . "\n\nTarea: prepara un diagnóstico de APRENDIZAJE solo a partir de las evidencias recibidas. "
            . 'Cada inferencia debe citar en "evidencias" los id exactos de los registros que la respaldan (solo ids recibidos). '
            . 'No valides aprendizajes por tu cuenta: distingue lo validado de la participación o lo pendiente. '
            . 'No hagas valoraciones psicológicas, médicas ni de personalidad. Máximo 6 inferencias breves, en español, en segunda persona. '
            . '"alcance" describe en una frase qué registros se analizaron.';
        $r = wizard_ia_solicitar_estructura(['evidencias' => $elegidas], $schema, 'diagnostico_aprendizaje', $instrucciones, 1200);
        $s = $conn->prepare("INSERT INTO perfil_afirmaciones (usuario_id, tipo, diagnostico_id, texto, evidencias_json, calculo_version) VALUES (?, 'diagnostico', ?, ?, ?, ?)");
        $modelo = defined('OPENAI_MODEL') ? (string) OPENAI_MODEL : 'ia';
        foreach (($r['inferencias'] ?? []) as $inf) {
            $respaldo = array_values(array_intersect(array_map('intval', $inf['evidencias'] ?? []), $ids));
            if (!$respaldo || trim((string) $inf['texto']) === '') continue; // toda inferencia enlaza sus respaldos
            $t = mb_substr(trim((string) $inf['texto']), 0, 1000);
            $j = json_encode($respaldo);
            $s->bind_param('iisss', $usuarioId, $diagId, $t, $j, $modelo);
            $s->execute();
        }
        $s->close();
        $alcance = mb_substr((string) ($r['alcance'] ?? ''), 0, 1000);
        $s = $conn->prepare("UPDATE evidencia_diagnosticos SET estado='completado', alcance=?, modelo=?, completado_at=NOW() WHERE id=?");
        $s->bind_param('ssi', $alcance, $modelo, $diagId);
        $s->execute();
        $s->close();
    } catch (Throwable $ex) {
        $msg = mb_substr($ex->getMessage(), 0, 480);
        $s = $conn->prepare("UPDATE evidencia_diagnosticos SET estado='error', error=? WHERE id=?");
        $s->bind_param('si', $msg, $diagId);
        $s->execute();
        $s->close();
    }
    return $diagId;
}

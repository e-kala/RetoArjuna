<?php
/**
 * Cadenas por cambio y configuración de conexión del Wizard
 * (3a Actualización Wizards y mis evidencias v1.4 §1 y §3).
 *
 * Cadena = estudiante + curso/evento (su ID estable hace de edición) + cambio.
 * Cada paso conserva lección/sesión, orden, Wizard y versión, sesión, fechas y
 * estado. Un mismo cambio en otro curso/evento crea otra cadena. Las sesiones
 * antiguas NO se asignan a cadenas por inferencia: solo se encadena una sesión
 * que ya trae lección de origen (inequívoca) y cambio elegido.
 *
 * Configuración del Wizard (capas separadas de la función):
 *  - menús: área (al crear un cambio / al inicio), cambio (actual u otro,
 *    existente, permitir nuevo) y acciones del cambio (existentes / + agregar);
 *  - operación: contexto, para qué, asociar a acción, agregar acción, crear
 *    cambio — toda escritura se confirma explícitamente;
 *  - objetivo pedagógico, criterio observable y método de validación.
 * Al iniciar, la sesión guarda una instantánea (config_json).
 */
require_once __DIR__ . '/quiz_dinamico.php';
require_once __DIR__ . '/wizard_ubicaciones.php';

const WIZARD_MENU_AREA = ['ninguno' => 'No mostrar', 'al_crear' => 'Al crear un cambio nuevo', 'inicio' => 'Al inicio del recorrido'];
const WIZARD_MENU_CAMBIO = ['ninguno' => 'No mostrar', 'actual_u_otro' => 'Continuar con el cambio actual o elegir otro', 'existente' => 'Elegir un cambio existente', 'permitir_nuevo' => 'Permitir definir un cambio nuevo'];
const WIZARD_MENU_ACCIONES = ['ninguno' => 'No mostrar', 'existentes' => 'Mostrar acciones existentes del cambio', 'existentes_y_agregar' => 'Mostrar acciones existentes y permitir agregar tras confirmación'];
const WIZARD_OPERACIONES = [
    'contexto' => 'Usar el cambio solo como contexto; no escribir en Mi proceso',
    'para_que' => 'Guardar o actualizar el para qué del cambio',
    'asociar_accion' => 'Relacionar el resultado con una acción existente',
    'agregar_accion' => 'Agregar una acción, después de confirmación',
    'crear_cambio' => 'Crear un cambio con área y formulación, después de confirmación',
];
const WIZARD_METODOS_VALIDACION = [
    'pendiente' => 'Pendiente de evaluación',
    'automatica' => 'Regla automática (completar el recorrido)',
    'autoevaluacion' => 'Autoevaluación explícita',
    'revision' => 'Revisión de una persona con asignación pertinente',
];

function wizard_cadenas_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    $listo = true;
    wizard_ubicaciones_asegurar_esquema($conn);
    $columnas = [
        ['quiz_dinamico', 'menu_area', "ALTER TABLE quiz_dinamico ADD COLUMN menu_area VARCHAR(20) NOT NULL DEFAULT 'ninguno'"],
        ['quiz_dinamico', 'menu_cambio', "ALTER TABLE quiz_dinamico ADD COLUMN menu_cambio VARCHAR(20) NOT NULL DEFAULT 'ninguno'"],
        ['quiz_dinamico', 'menu_acciones', "ALTER TABLE quiz_dinamico ADD COLUMN menu_acciones VARCHAR(24) NOT NULL DEFAULT 'ninguno'"],
        ['quiz_dinamico', 'operacion', "ALTER TABLE quiz_dinamico ADD COLUMN operacion VARCHAR(20) NOT NULL DEFAULT 'contexto'"],
        ['quiz_dinamico', 'operacion_pregunta_id', "ALTER TABLE quiz_dinamico ADD COLUMN operacion_pregunta_id INT UNSIGNED DEFAULT NULL"],
        ['quiz_dinamico', 'objetivo_pedagogico', "ALTER TABLE quiz_dinamico ADD COLUMN objetivo_pedagogico TEXT DEFAULT NULL"],
        ['quiz_dinamico', 'criterio_observable', "ALTER TABLE quiz_dinamico ADD COLUMN criterio_observable TEXT DEFAULT NULL"],
        ['quiz_dinamico', 'metodo_validacion', "ALTER TABLE quiz_dinamico ADD COLUMN metodo_validacion VARCHAR(20) NOT NULL DEFAULT 'pendiente'"],
        ['quiz_dinamico', 'config_definida_at', "ALTER TABLE quiz_dinamico ADD COLUMN config_definida_at DATETIME DEFAULT NULL"],
        ['quiz_dinamico_sesiones', 'accion_id', "ALTER TABLE quiz_dinamico_sesiones ADD COLUMN accion_id INT UNSIGNED DEFAULT NULL"],
        ['quiz_dinamico_sesiones', 'area_elegida', "ALTER TABLE quiz_dinamico_sesiones ADD COLUMN area_elegida VARCHAR(180) DEFAULT NULL"],
        ['quiz_dinamico_sesiones', 'config_json', "ALTER TABLE quiz_dinamico_sesiones ADD COLUMN config_json MEDIUMTEXT DEFAULT NULL"],
        ['quiz_dinamico_sesiones', 'operacion_estado', "ALTER TABLE quiz_dinamico_sesiones ADD COLUMN operacion_estado VARCHAR(12) NOT NULL DEFAULT 'no_aplica'"],
        ['quiz_dinamico_sesiones', 'cadena_id', "ALTER TABLE quiz_dinamico_sesiones ADD COLUMN cadena_id INT UNSIGNED DEFAULT NULL"],
    ];
    foreach ($columnas as [$tabla, $col, $sql]) {
        $r = $conn->query("SHOW COLUMNS FROM `$tabla` LIKE '$col'");
        if ($r && $r->num_rows === 0) $conn->query($sql);
    }
    // El preset existente de «para qué» es la operación para_que con su pregunta.
    $conn->query("UPDATE quiz_dinamico SET operacion='para_que', operacion_pregunta_id=pregunta_para_que_id,
        menu_cambio=IF(menu_cambio='ninguno','permitir_nuevo',menu_cambio), menu_area=IF(menu_area='ninguno','al_crear',menu_area)
        WHERE pregunta_para_que_id IS NOT NULL AND operacion='contexto' AND config_definida_at IS NULL");
    $conn->query("CREATE TABLE IF NOT EXISTS wizard_cadenas (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        usuario_id INT UNSIGNED NOT NULL,
        programa_tipo ENUM('curso','evento') NOT NULL,
        programa_id INT UNSIGNED NOT NULL,
        proceso_id INT UNSIGNED NOT NULL,
        estado ENUM('en_curso','completada') NOT NULL DEFAULT 'en_curso',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_wc (usuario_id, programa_tipo, programa_id, proceso_id),
        CONSTRAINT fk_wc_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->query("CREATE TABLE IF NOT EXISTS wizard_cadena_pasos (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        cadena_id INT UNSIGNED NOT NULL,
        leccion_id INT UNSIGNED NOT NULL,
        orden INT NOT NULL DEFAULT 0,
        quiz_id INT UNSIGNED NOT NULL,
        quiz_version INT UNSIGNED NOT NULL DEFAULT 1,
        sesion_id INT UNSIGNED NOT NULL,
        estado ENUM('en_curso','completado') NOT NULL DEFAULT 'en_curso',
        iniciado_at DATETIME NOT NULL,
        completado_at DATETIME DEFAULT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_wcp (cadena_id, leccion_id),
        KEY idx_wcp_sesion (sesion_id),
        CONSTRAINT fk_wcp_cadena FOREIGN KEY (cadena_id) REFERENCES wizard_cadenas (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** ¿El Wizard pide elegir un cambio al empezar? (preset de para qué o menú de cambio). */
function wizard_usa_selector_cambio(array $quiz): bool
{
    return !empty($quiz['pregunta_para_que_id']) || (($quiz['menu_cambio'] ?? 'ninguno') !== 'ninguno');
}

/** Instantánea de la configuración vigente que se guarda en cada sesión al iniciar. */
function wizard_config_instantanea(mysqli $conn, int $quizId): array
{
    wizard_cadenas_asegurar_esquema($conn);
    $s = $conn->prepare('SELECT version, presentacion, menu_area, menu_cambio, menu_acciones, operacion, operacion_pregunta_id, pregunta_para_que_id, objetivo_pedagogico, criterio_observable, metodo_validacion FROM quiz_dinamico WHERE id=?');
    $s->bind_param('i', $quizId);
    $s->execute();
    $q = $s->get_result()->fetch_assoc() ?: [];
    $s->close();
    $f = recurso_funciones_de($conn, 'wizard', $quizId);
    $s = $conn->prepare("SELECT MAX(catalogo_version) FROM recurso_funciones WHERE recurso_tipo='wizard' AND recurso_id=?");
    $s->bind_param('i', $quizId);
    $s->execute();
    $catalogo = $s->get_result()->fetch_row()[0] ?? null;
    $s->close();
    return [
        'quiz_version' => (int) ($q['version'] ?? 1),
        // W02: la sesión conserva la modalidad con la que empezó.
        'presentacion' => $q['presentacion'] ?? 'formulario',
        'funciones' => ['principal' => $f['principal'], 'secundarias' => $f['secundarias'], 'catalogo_version' => $catalogo],
        'menus' => ['area' => $q['menu_area'] ?? 'ninguno', 'cambio' => $q['menu_cambio'] ?? 'ninguno', 'acciones' => $q['menu_acciones'] ?? 'ninguno'],
        'operacion' => $q['operacion'] ?? 'contexto',
        'operacion_pregunta_id' => $q['operacion'] === 'para_que' ? ($q['pregunta_para_que_id'] ?? null) : ($q['operacion_pregunta_id'] ?? null),
        'objetivo' => $q['objetivo_pedagogico'] ?? null,
        'criterio' => $q['criterio_observable'] ?? null,
        'metodo' => $q['metodo_validacion'] ?? 'pendiente',
    ];
}

/** Lecciones publicadas del curso/evento que tienen Wizard vigente, en orden. */
function wizard_programa_secuencia(mysqli $conn, string $tipo, int $programaId): array
{
    $col = $tipo === 'evento' ? 'evento_id' : 'curso_id';
    $s = $conn->prepare("SELECT l.id AS leccion_id, l.titulo AS leccion_titulo, l.orden, q.id AS quiz_id, q.titulo AS quiz_titulo, q.version
        FROM lecciones l JOIN quiz_dinamico_contenidos qc ON qc.tipo_contenido='leccion' AND qc.contenido_id=l.id
        JOIN quiz_dinamico q ON q.id=qc.quiz_id AND q.estado='publicado'
        WHERE l.$col=? AND (l.estado_publicacion IS NULL OR l.estado_publicacion='publicado')
        ORDER BY l.orden, l.id");
    $s->bind_param('i', $programaId);
    $s->execute();
    $filas = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    $vistas = [];
    $n = 0;
    foreach ($filas as $f) {
        if (isset($vistas[$f['leccion_id']])) continue; // un Wizard vigente por lección
        $vistas[$f['leccion_id']] = true;
        $f['numero'] = ++$n;
        $out[] = $f;
    }
    return $out ?? [];
}

/** Registra/actualiza la cadena y el paso de una sesión (idempotente). Devuelve cadena_id o null. */
function wizard_cadena_sincronizar(mysqli $conn, int $sesionId): ?int
{
    wizard_cadenas_asegurar_esquema($conn);
    $s = $conn->prepare('SELECT id, usuario_id, quiz_id, quiz_version, leccion_id, proceso_id, estado, es_preview, iniciada_at, completada_at FROM quiz_dinamico_sesiones WHERE id=?');
    $s->bind_param('i', $sesionId);
    $s->execute();
    $ses = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$ses || (int) $ses['es_preview'] === 1 || empty($ses['leccion_id']) || empty($ses['proceso_id'])) return null;
    $padre = wizard_padre_de_leccion($conn, (int) $ses['leccion_id']);
    if (!$padre || !$padre['id']) return null;
    $usuarioId = (int) $ses['usuario_id'];
    $procesoId = (int) $ses['proceso_id'];
    $s = $conn->prepare('INSERT INTO wizard_cadenas (usuario_id, programa_tipo, programa_id, proceso_id) VALUES (?,?,?,?)
        ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id), updated_at=NOW()');
    $s->bind_param('isii', $usuarioId, $padre['tipo'], $padre['id'], $procesoId);
    $s->execute();
    $cadenaId = (int) $conn->insert_id;
    $s->close();
    $s = $conn->prepare('SELECT orden FROM lecciones WHERE id=?');
    $s->bind_param('i', $ses['leccion_id']);
    $s->execute();
    $orden = (int) ($s->get_result()->fetch_row()[0] ?? 0);
    $s->close();
    $estado = $ses['estado'] === 'completada' ? 'completado' : 'en_curso';
    $version = (int) ($ses['quiz_version'] ?: 1);
    // Un recorrido nuevo de la misma lección reemplaza al paso solo si el
    // anterior no estaba completado o si el nuevo también lo está.
    $s = $conn->prepare("INSERT INTO wizard_cadena_pasos (cadena_id, leccion_id, orden, quiz_id, quiz_version, sesion_id, estado, iniciado_at, completado_at)
        VALUES (?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE
          quiz_id=IF(estado='completado' AND VALUES(estado)<>'completado', quiz_id, VALUES(quiz_id)),
          quiz_version=IF(estado='completado' AND VALUES(estado)<>'completado', quiz_version, VALUES(quiz_version)),
          sesion_id=IF(estado='completado' AND VALUES(estado)<>'completado', sesion_id, VALUES(sesion_id)),
          iniciado_at=IF(estado='completado' AND VALUES(estado)<>'completado', iniciado_at, VALUES(iniciado_at)),
          completado_at=IF(estado='completado' AND VALUES(estado)<>'completado', completado_at, VALUES(completado_at)),
          orden=VALUES(orden),
          estado=IF(estado='completado', 'completado', VALUES(estado))");
    $s->bind_param('iiiiiisss', $cadenaId, $ses['leccion_id'], $orden, $ses['quiz_id'], $version, $sesionId, $estado, $ses['iniciada_at'], $ses['completada_at']);
    $s->execute();
    $s->close();
    $s = $conn->prepare('UPDATE quiz_dinamico_sesiones SET cadena_id=? WHERE id=?');
    $s->bind_param('ii', $cadenaId, $sesionId);
    $s->execute();
    $s->close();
    // ¿Completó todos los Wizards de su curso/evento?
    $siguiente = wizard_cadena_siguiente($conn, $cadenaId);
    $estadoCadena = $siguiente ? 'en_curso' : 'completada';
    $s = $conn->prepare('UPDATE wizard_cadenas SET estado=?, updated_at=NOW() WHERE id=?');
    $s->bind_param('si', $estadoCadena, $cadenaId);
    $s->execute();
    $s->close();
    return $cadenaId;
}

/** Pasos registrados de una cadena, indexados por lección. */
function wizard_cadena_pasos(mysqli $conn, int $cadenaId): array
{
    $s = $conn->prepare('SELECT * FROM wizard_cadena_pasos WHERE cadena_id=? ORDER BY orden, id');
    $s->bind_param('i', $cadenaId);
    $s->execute();
    $out = [];
    foreach ($s->get_result()->fetch_all(MYSQLI_ASSOC) as $p) $out[(int) $p['leccion_id']] = $p;
    $s->close();
    return $out;
}

/** Siguiente punto de una cadena: el primer Wizard de la secuencia sin completar (o null si terminó). */
function wizard_cadena_siguiente(mysqli $conn, int $cadenaId): ?array
{
    $s = $conn->prepare('SELECT * FROM wizard_cadenas WHERE id=?');
    $s->bind_param('i', $cadenaId);
    $s->execute();
    $c = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$c) return null;
    $pasos = wizard_cadena_pasos($conn, $cadenaId);
    foreach (wizard_programa_secuencia($conn, $c['programa_tipo'], (int) $c['programa_id']) as $item) {
        $paso = $pasos[(int) $item['leccion_id']] ?? null;
        if (!$paso || $paso['estado'] !== 'completado') {
            $item['en_curso'] = $paso && $paso['estado'] === 'en_curso';
            $item['sesion_id'] = $paso['sesion_id'] ?? null;
            return $item;
        }
    }
    return null;
}

/** Título del curso/evento. */
function wizard_programa_titulo(mysqli $conn, string $tipo, int $id): string
{
    $s = $conn->prepare($tipo === 'evento' ? 'SELECT titulo FROM eventos WHERE id=?' : 'SELECT titulo FROM cursos WHERE id=?');
    $s->bind_param('i', $id);
    $s->execute();
    $t = (string) ($s->get_result()->fetch_row()[0] ?? '');
    $s->close();
    return $t;
}

/** Cadenas del usuario con su avance y siguiente punto (más recientes primero). */
function wizard_cadenas_usuario(mysqli $conn, int $usuarioId): array
{
    wizard_cadenas_asegurar_esquema($conn);
    $s = $conn->prepare("SELECT c.*, p.cambio, p.area FROM wizard_cadenas c JOIN usuario_wizard_procesos p ON p.id=c.proceso_id
        WHERE c.usuario_id=? AND p.estado<>'archivado' ORDER BY c.updated_at DESC, c.id DESC");
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $cadenas = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    $secuencias = [];
    foreach ($cadenas as &$c) {
        $clave = $c['programa_tipo'] . ':' . $c['programa_id'];
        $secuencias[$clave] ??= wizard_programa_secuencia($conn, $c['programa_tipo'], (int) $c['programa_id']);
        $c['programa_titulo'] = wizard_programa_titulo($conn, $c['programa_tipo'], (int) $c['programa_id']);
        $pasos = wizard_cadena_pasos($conn, (int) $c['id']);
        $c['pasos'] = $pasos;
        $c['total'] = count($secuencias[$clave]);
        $c['completados'] = count(array_filter($pasos, static fn($p) => $p['estado'] === 'completado'));
        $c['siguiente'] = wizard_cadena_siguiente($conn, (int) $c['id']);
        $quizIds = array_unique(array_merge(array_column($pasos, 'quiz_id'), array_column($secuencias[$clave], 'quiz_id')));
        $c['funciones'] = wizard_funciones_de_recursos($conn, 'wizard', $quizIds);
    }
    unset($c);
    return $cadenas;
}

/** IDs de función (principal y secundarias) de un conjunto de recursos. */
function wizard_funciones_de_recursos(mysqli $conn, string $tipo, array $ids): array
{
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) return [];
    $r = $conn->query("SELECT DISTINCT funcion_id FROM recurso_funciones WHERE recurso_tipo='" . $conn->real_escape_string($tipo) . "' AND recurso_id IN (" . implode(',', $ids) . ')');
    return array_map('intval', array_column($r->fetch_all(), 0));
}

/**
 * Opciones del selector «¿Con qué cambio quieres continuar?» en un curso/evento:
 * cada cambio activo con su destino (retomar su cadena o empezar por el primer Wizard).
 */
function wizard_selector_cambios(mysqli $conn, int $usuarioId, string $tipo, int $programaId): array
{
    wizard_cadenas_asegurar_esquema($conn);
    $secuencia = wizard_programa_secuencia($conn, $tipo, $programaId);
    $primero = $secuencia[0] ?? null;
    $s = $conn->prepare('SELECT id, proceso_id FROM wizard_cadenas WHERE usuario_id=? AND programa_tipo=? AND programa_id=?');
    $s->bind_param('isi', $usuarioId, $tipo, $programaId);
    $s->execute();
    $cadenas = array_column($s->get_result()->fetch_all(MYSQLI_ASSOC), 'id', 'proceso_id');
    $s->close();
    $opciones = [];
    foreach (wizard_procesos_usuario($conn, $usuarioId) as $p) {
        if ($p['estado'] !== 'activo') continue;
        $cadenaId = $cadenas[(int) $p['id']] ?? null;
        $destino = $cadenaId ? wizard_cadena_siguiente($conn, (int) $cadenaId) : $primero;
        $opciones[] = [
            'proceso_id' => (int) $p['id'], 'cambio' => $p['cambio'], 'area' => $p['area'],
            'cadena_id' => $cadenaId ? (int) $cadenaId : null,
            'destino' => $destino,
            'completada' => $cadenaId && !$destino,
        ];
    }
    return $opciones;
}

/** URL de la lección destino con el cambio elegido (abre el Wizard). */
function wizard_url_leccion_cambio(int $leccionId, int $procesoId): string
{
    return BASE_URL . '/index.php?action=leccion&id=' . $leccionId . '&cambio=' . $procesoId . '&abrir_wizard=1#pfWizardTarjeta';
}

/** Texto para la persona del destino de un cambio en el selector. */
function wizard_selector_texto(array $op): string
{
    if ($op['completada']) return 'Ya completaste los Wizards de este curso con este cambio.';
    $d = $op['destino'];
    if (!$d) return 'Este curso todavía no tiene Wizards disponibles.';
    return $op['cadena_id']
        ? 'Ya tiene una cadena aquí. Retomarás el Wizard ID ' . (int) $d['quiz_id'] . ' en la lección ' . (int) $d['numero'] . ' · ' . $d['leccion_titulo'] . '.'
        : 'No tiene recorrido previo aquí. Empezará por el primer Wizard disponible, en la lección ' . (int) $d['numero'] . ' · ' . $d['leccion_titulo'] . '.';
}

/**
 * Propuesta de escritura en Mi proceso que la operación del Wizard ofrece al
 * terminar (siempre requiere confirmación). null si no aplica.
 * Devuelve ['tipo', 'texto', 'valor', 'cambio', 'accion', 'pide_area'].
 */
function wizard_operacion_propuesta(mysqli $conn, array $sesion): ?array
{
    $cfg = json_decode((string) ($sesion['config_json'] ?? ''), true) ?: [];
    $op = $cfg['operacion'] ?? 'contexto';
    if (($sesion['operacion_estado'] ?? '') !== 'pendiente' || !in_array($op, ['asociar_accion', 'agregar_accion', 'crear_cambio', 'para_que'], true)) return null;
    $usuarioId = (int) $sesion['usuario_id'];
    $valor = '';
    // El «para qué» toma la respuesta de su pregunta (la de la sesión).
    if ($op === 'para_que') $cfg['operacion_pregunta_id'] = (int) ($sesion['pregunta_para_que_id'] ?? 0) ?: (int) ($cfg['pregunta_para_que_id'] ?? 0);
    if (!empty($cfg['operacion_pregunta_id'])) {
        $s = $conn->prepare('SELECT r.id, COALESCE(NULLIF(r.texto_respuesta,\'\'), o.texto) AS valor FROM quiz_dinamico_respuestas r LEFT JOIN quiz_dinamico_opciones o ON o.id=r.opcion_id WHERE r.sesion_id=? AND r.pregunta_id=? ORDER BY r.id DESC LIMIT 1');
        $s->bind_param('ii', $sesion['id'], $cfg['operacion_pregunta_id']);
        $s->execute();
        $r = $s->get_result()->fetch_assoc();
        $s->close();
        $valor = trim((string) ($r['valor'] ?? ''));
        $respuestaId = $r['id'] ?? null;
    }
    $cambio = !empty($sesion['proceso_id']) ? quiz_dinamico_cambio_propio($conn, $usuarioId, (int) $sesion['proceso_id']) : null;
    $accion = null;
    if (!empty($sesion['accion_id']) && $cambio) {
        $s = $conn->prepare('SELECT id, descripcion FROM usuario_wizard_acciones WHERE id=? AND proceso_id=?');
        $s->bind_param('ii', $sesion['accion_id'], $cambio['id']);
        $s->execute();
        $accion = $s->get_result()->fetch_assoc();
        $s->close();
    }
    $base = ['tipo' => $op, 'valor' => $valor, 'cambio' => $cambio, 'accion' => $accion, 'respuesta_id' => $respuestaId ?? null, 'pide_area' => false];
    if ($op === 'asociar_accion') {
        if (!$accion) return null;
        return $base + ['texto' => 'Relacionar el resultado de este recorrido con tu acción «' . $accion['descripcion'] . '».'];
    }
    if ($op === 'para_que') {
        if (!$cambio || $valor === '') return null;
        return $base + ['texto' => 'Guardar «' . mb_strimwidth($valor, 0, 300, '…') . '» como el para qué de tu cambio «' . $cambio['cambio'] . '».'];
    }
    if ($op === 'agregar_accion') {
        if (!$cambio || $valor === '') return null;
        return $base + ['texto' => 'Agregar la acción «' . mb_strimwidth($valor, 0, 300, '…') . '» a tu cambio «' . $cambio['cambio'] . '».'];
    }
    if ($valor === '') return null;
    $base['pide_area'] = trim((string) ($sesion['area_elegida'] ?? '')) === '';
    return $base + ['texto' => 'Crear en Mi proceso el cambio «' . mb_strimwidth($valor, 0, 300, '…') . '»' . (!$base['pide_area'] ? ' en el área «' . $sesion['area_elegida'] . '»' : '') . '.'];
}

/** Al completar una sesión: cadena, operación pendiente y registro en el repositorio. */
function wizard_sesion_al_completar(mysqli $conn, int $sesionId): void
{
    wizard_cadenas_asegurar_esquema($conn);
    $s = $conn->prepare('SELECT * FROM quiz_dinamico_sesiones WHERE id=?');
    $s->bind_param('i', $sesionId);
    $s->execute();
    $ses = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$ses || (int) $ses['es_preview'] === 1) return;
    $cfg = json_decode((string) ($ses['config_json'] ?? ''), true) ?: [];
    // «Para qué» con IA: no pasó por la ruta del preset, se confirma al terminar.
    $paraQueConIa = ($cfg['operacion'] ?? '') === 'para_que' && ($ses['ia_estado'] ?? 'no_aplica') !== 'no_aplica'
        && !empty($ses['proceso_id']) && !empty($ses['pregunta_para_que_id']);
    if (($paraQueConIa || in_array($cfg['operacion'] ?? '', ['asociar_accion', 'agregar_accion', 'crear_cambio'], true)) && $ses['operacion_estado'] === 'no_aplica') {
        $conn->query("UPDATE quiz_dinamico_sesiones SET operacion_estado='pendiente' WHERE id=" . (int) $sesionId);
    }
    wizard_cadena_sincronizar($conn, $sesionId);
    if (is_file(__DIR__ . '/evidencias.php')) {
        require_once __DIR__ . '/evidencias.php';
        evidencias_registrar_wizard($conn, $sesionId);
    }
}

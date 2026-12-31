<?php
// Quiz dinámico: cuestionario con ramificación real (cualquier opción puede
// apuntar a cualquier otra pregunta del mismo quiz). Distinto del sistema
// `quizzes` (evaluación con puntaje, 1-a-1 con una lección) — este es
// reflexión/acompañamiento repetible, anexable a lecciones individuales.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/wizard_procesos.php';
require_once __DIR__ . '/wizard_recorrido.php';
require_once __DIR__ . '/wizard_ensayo.php';

/**
 * Crea el módulo en instalaciones que todavía no lo tienen y amplía la
 * asociación polimórfica para aceptar lecciones. Se llama solo desde las
 * superficies del propio módulo, no durante cada página general del sitio.
 */
function quiz_dinamico_asegurar_esquema(mysqli $conn): void
{
    static $preparado = false;
    if ($preparado) return;

    $sentencias = [
        "CREATE TABLE IF NOT EXISTS quiz_dinamico (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          titulo VARCHAR(180) NOT NULL,
          descripcion TEXT DEFAULT NULL,
          pregunta_inicial_id INT UNSIGNED DEFAULT NULL,
          estado ENUM('borrador','publicado') NOT NULL DEFAULT 'borrador',
          ia_activa TINYINT(1) NOT NULL DEFAULT 0,
          ia_objetivo TEXT DEFAULT NULL,
          ia_reglas MEDIUMTEXT DEFAULT NULL,
          ia_max_preguntas SMALLINT UNSIGNED NOT NULL DEFAULT 6,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS quiz_dinamico_preguntas (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          quiz_id INT UNSIGNED NOT NULL,
          tipo ENUM('opcion_unica','opcion_multiple','lista','texto_corto','texto_libre','numero','fecha') NOT NULL DEFAULT 'opcion_unica',
          enunciado TEXT NOT NULL,
          ayuda TEXT DEFAULT NULL,
          orden INT NOT NULL DEFAULT 0,
          siguiente_pregunta_id INT UNSIGNED DEFAULT NULL,
          sesion_id INT UNSIGNED DEFAULT NULL,
          pregunta_origen_id INT UNSIGNED DEFAULT NULL,
          es_generada_ia TINYINT(1) NOT NULL DEFAULT 0,
          ia_adaptativa TINYINT(1) NOT NULL DEFAULT 0,
          ia_instrucciones TEXT DEFAULT NULL,
          PRIMARY KEY (id), KEY idx_qdp_quiz (quiz_id), KEY idx_qdp_sesion (sesion_id),
          CONSTRAINT fk_qdp_quiz FOREIGN KEY (quiz_id) REFERENCES quiz_dinamico (id) ON DELETE CASCADE,
          CONSTRAINT fk_qdp_siguiente FOREIGN KEY (siguiente_pregunta_id) REFERENCES quiz_dinamico_preguntas (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS quiz_dinamico_opciones (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          pregunta_id INT UNSIGNED NOT NULL,
          texto VARCHAR(500) NOT NULL,
          orden INT NOT NULL DEFAULT 0,
          siguiente_pregunta_id INT UNSIGNED DEFAULT NULL,
          PRIMARY KEY (id), KEY idx_qdo_pregunta (pregunta_id),
          CONSTRAINT fk_qdo_pregunta FOREIGN KEY (pregunta_id) REFERENCES quiz_dinamico_preguntas (id) ON DELETE CASCADE,
          CONSTRAINT fk_qdo_siguiente FOREIGN KEY (siguiente_pregunta_id) REFERENCES quiz_dinamico_preguntas (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS quiz_dinamico_contenidos (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          quiz_id INT UNSIGNED NOT NULL,
          tipo_contenido ENUM('curso','evento','leccion') NOT NULL,
          contenido_id INT UNSIGNED NOT NULL,
          PRIMARY KEY (id),
          UNIQUE KEY uq_qdc (quiz_id,tipo_contenido,contenido_id),
          KEY idx_qdc_contenido (tipo_contenido,contenido_id),
          CONSTRAINT fk_qdc_quiz FOREIGN KEY (quiz_id) REFERENCES quiz_dinamico (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS quiz_dinamico_sesiones (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          usuario_id INT UNSIGNED NOT NULL,
          quiz_id INT UNSIGNED NOT NULL,
          pregunta_actual_id INT UNSIGNED DEFAULT NULL,
          estado ENUM('en_progreso','completada') NOT NULL DEFAULT 'en_progreso',
          es_preview TINYINT(1) NOT NULL DEFAULT 0,
          iniciada_at DATETIME NOT NULL,
          completada_at DATETIME DEFAULT NULL,
          consentimiento_ia_at DATETIME DEFAULT NULL,
          ia_estado ENUM('no_aplica','pendiente','procesando','completada','error','no_configurada') NOT NULL DEFAULT 'no_aplica',
          ia_resumen MEDIUMTEXT DEFAULT NULL,
          ia_preguntas_json LONGTEXT DEFAULT NULL,
          ia_modelo VARCHAR(100) DEFAULT NULL,
          ia_error VARCHAR(500) DEFAULT NULL,
          ia_paso_pendiente_json MEDIUMTEXT DEFAULT NULL,
          ia_variables_json MEDIUMTEXT DEFAULT NULL,
          PRIMARY KEY (id), KEY idx_qds_usuario_quiz (usuario_id,quiz_id),
          CONSTRAINT fk_qds_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil (id) ON DELETE CASCADE,
          CONSTRAINT fk_qds_quiz FOREIGN KEY (quiz_id) REFERENCES quiz_dinamico (id) ON DELETE CASCADE,
          CONSTRAINT fk_qds_pregunta FOREIGN KEY (pregunta_actual_id) REFERENCES quiz_dinamico_preguntas (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS quiz_dinamico_respuestas (
          id INT UNSIGNED NOT NULL AUTO_INCREMENT,
          sesion_id INT UNSIGNED NOT NULL,
          pregunta_id INT UNSIGNED NOT NULL,
          opcion_id INT UNSIGNED DEFAULT NULL,
          opciones_json LONGTEXT DEFAULT NULL,
          texto_respuesta TEXT DEFAULT NULL,
          texto_reformulado TEXT DEFAULT NULL,
          ia_variables_antes_json MEDIUMTEXT DEFAULT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id), KEY idx_qdr_sesion (sesion_id),
          CONSTRAINT fk_qdr_sesion FOREIGN KEY (sesion_id) REFERENCES quiz_dinamico_sesiones (id) ON DELETE CASCADE,
          CONSTRAINT fk_qdr_pregunta FOREIGN KEY (pregunta_id) REFERENCES quiz_dinamico_preguntas (id) ON DELETE CASCADE,
          CONSTRAINT fk_qdr_opcion FOREIGN KEY (opcion_id) REFERENCES quiz_dinamico_opciones (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS usuario_wizard_perfil (
          usuario_id INT UNSIGNED NOT NULL,
          resumen MEDIUMTEXT DEFAULT NULL,
          logros_json LONGTEXT DEFAULT NULL,
          motivaciones_json LONGTEXT DEFAULT NULL,
          enfoques_json LONGTEXT DEFAULT NULL,
          preguntas_json LONGTEXT DEFAULT NULL,
          sesiones_procesadas INT UNSIGNED NOT NULL DEFAULT 0,
          updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (usuario_id),
          CONSTRAINT fk_uwp_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
    foreach ($sentencias as $sql) {
        if (!$conn->query($sql)) {
            throw new RuntimeException('No se pudo preparar el módulo de quizzes dinámicos: ' . $conn->error);
        }
    }

    $columnasNuevas = [
        ['quiz_dinamico', 'pregunta_para_que_id', 'ALTER TABLE quiz_dinamico ADD COLUMN IF NOT EXISTS pregunta_para_que_id INT UNSIGNED DEFAULT NULL'],
        ['quiz_dinamico_sesiones', 'proceso_id', 'ALTER TABLE quiz_dinamico_sesiones ADD COLUMN IF NOT EXISTS proceso_id INT UNSIGNED DEFAULT NULL'],
        ['quiz_dinamico_sesiones', 'pregunta_para_que_id', 'ALTER TABLE quiz_dinamico_sesiones ADD COLUMN IF NOT EXISTS pregunta_para_que_id INT UNSIGNED DEFAULT NULL'],
        // «Editar mis respuestas»: sesión terminada de la que se precargan las respuestas.
        ['quiz_dinamico_sesiones', 'sesion_base_id', 'ALTER TABLE quiz_dinamico_sesiones ADD COLUMN IF NOT EXISTS sesion_base_id INT UNSIGNED DEFAULT NULL'],
        ['quiz_dinamico', 'ia_activa', "ALTER TABLE quiz_dinamico ADD COLUMN ia_activa TINYINT(1) NOT NULL DEFAULT 0 AFTER estado"],
        ['quiz_dinamico', 'ia_objetivo', "ALTER TABLE quiz_dinamico ADD COLUMN ia_objetivo TEXT DEFAULT NULL AFTER ia_activa"],
        ['quiz_dinamico', 'ia_reglas', "ALTER TABLE quiz_dinamico ADD COLUMN ia_reglas MEDIUMTEXT DEFAULT NULL AFTER ia_objetivo"],
        ['quiz_dinamico', 'ia_max_preguntas', "ALTER TABLE quiz_dinamico ADD COLUMN ia_max_preguntas SMALLINT UNSIGNED NOT NULL DEFAULT 6 AFTER ia_reglas"],
        ['quiz_dinamico_preguntas', 'sesion_id', "ALTER TABLE quiz_dinamico_preguntas ADD COLUMN sesion_id INT UNSIGNED DEFAULT NULL AFTER siguiente_pregunta_id, ADD KEY idx_qdp_sesion (sesion_id)"],
        ['quiz_dinamico_preguntas', 'pregunta_origen_id', "ALTER TABLE quiz_dinamico_preguntas ADD COLUMN pregunta_origen_id INT UNSIGNED DEFAULT NULL AFTER sesion_id"],
        ['quiz_dinamico_preguntas', 'es_generada_ia', "ALTER TABLE quiz_dinamico_preguntas ADD COLUMN es_generada_ia TINYINT(1) NOT NULL DEFAULT 0 AFTER pregunta_origen_id"],
        ['quiz_dinamico_preguntas', 'ia_adaptativa', "ALTER TABLE quiz_dinamico_preguntas ADD COLUMN ia_adaptativa TINYINT(1) NOT NULL DEFAULT 0 AFTER es_generada_ia"],
        ['quiz_dinamico_preguntas', 'ia_instrucciones', "ALTER TABLE quiz_dinamico_preguntas ADD COLUMN ia_instrucciones TEXT DEFAULT NULL AFTER ia_adaptativa"],
        ['quiz_dinamico_preguntas', 'narrar_pregunta', "ALTER TABLE quiz_dinamico_preguntas ADD COLUMN narrar_pregunta TINYINT(1) NOT NULL DEFAULT 0 AFTER ia_instrucciones"],
        ['quiz_dinamico_preguntas', 'narracion_texto', "ALTER TABLE quiz_dinamico_preguntas ADD COLUMN narracion_texto TEXT DEFAULT NULL AFTER narrar_pregunta"],
        ['quiz_dinamico_preguntas', 'orientar_pregunta', "ALTER TABLE quiz_dinamico_preguntas ADD COLUMN orientar_pregunta TINYINT(1) NOT NULL DEFAULT 0 AFTER narracion_texto"],
        // Muestra al usuario la lista de sus cambios (con «Agregar más cambios») en esta pregunta.
        ['quiz_dinamico_preguntas', 'mostrar_cambios', "ALTER TABLE quiz_dinamico_preguntas ADD COLUMN IF NOT EXISTS mostrar_cambios TINYINT(1) NOT NULL DEFAULT 0"],
        // Muestra las acciones de todos sus cambios (con «Agregar una acción nueva» vinculada a un cambio).
        ['quiz_dinamico_preguntas', 'mostrar_acciones', "ALTER TABLE quiz_dinamico_preguntas ADD COLUMN IF NOT EXISTS mostrar_acciones TINYINT(1) NOT NULL DEFAULT 0 AFTER mostrar_cambios"],
        // 3a Actualización: identidad y versión. Una sesión fija el Wizard, la
        // versión y la lección/sesión donde empezó; un clon recuerda su origen.
        ['quiz_dinamico', 'version', "ALTER TABLE quiz_dinamico ADD COLUMN IF NOT EXISTS version INT UNSIGNED NOT NULL DEFAULT 1"],
        ['quiz_dinamico', 'clonado_de_id', "ALTER TABLE quiz_dinamico ADD COLUMN IF NOT EXISTS clonado_de_id INT UNSIGNED DEFAULT NULL"],
        ['quiz_dinamico_sesiones', 'quiz_version', "ALTER TABLE quiz_dinamico_sesiones ADD COLUMN IF NOT EXISTS quiz_version INT UNSIGNED DEFAULT NULL"],
        ['quiz_dinamico_sesiones', 'leccion_id', "ALTER TABLE quiz_dinamico_sesiones ADD COLUMN IF NOT EXISTS leccion_id INT UNSIGNED DEFAULT NULL"],
        ['quiz_dinamico_preguntas', 'orientacion_texto', "ALTER TABLE quiz_dinamico_preguntas ADD COLUMN orientacion_texto TEXT DEFAULT NULL AFTER orientar_pregunta"],
        ['quiz_dinamico_sesiones', 'consentimiento_ia_at', "ALTER TABLE quiz_dinamico_sesiones ADD COLUMN consentimiento_ia_at DATETIME DEFAULT NULL AFTER completada_at"],
        ['quiz_dinamico_sesiones', 'es_preview', "ALTER TABLE quiz_dinamico_sesiones ADD COLUMN es_preview TINYINT(1) NOT NULL DEFAULT 0 AFTER estado"],
        ['quiz_dinamico_sesiones', 'ia_estado', "ALTER TABLE quiz_dinamico_sesiones ADD COLUMN ia_estado ENUM('no_aplica','pendiente','procesando','completada','error','no_configurada') NOT NULL DEFAULT 'no_aplica' AFTER consentimiento_ia_at"],
        ['quiz_dinamico_sesiones', 'ia_resumen', "ALTER TABLE quiz_dinamico_sesiones ADD COLUMN ia_resumen MEDIUMTEXT DEFAULT NULL AFTER ia_estado"],
        ['quiz_dinamico_sesiones', 'ia_preguntas_json', "ALTER TABLE quiz_dinamico_sesiones ADD COLUMN ia_preguntas_json LONGTEXT DEFAULT NULL AFTER ia_resumen"],
        ['quiz_dinamico_sesiones', 'ia_modelo', "ALTER TABLE quiz_dinamico_sesiones ADD COLUMN ia_modelo VARCHAR(100) DEFAULT NULL AFTER ia_preguntas_json"],
        ['quiz_dinamico_sesiones', 'ia_error', "ALTER TABLE quiz_dinamico_sesiones ADD COLUMN ia_error VARCHAR(500) DEFAULT NULL AFTER ia_modelo"],
        ['quiz_dinamico_sesiones', 'ia_paso_pendiente_json', "ALTER TABLE quiz_dinamico_sesiones ADD COLUMN ia_paso_pendiente_json MEDIUMTEXT DEFAULT NULL AFTER ia_error"],
        ['quiz_dinamico_sesiones', 'ia_variables_json', "ALTER TABLE quiz_dinamico_sesiones ADD COLUMN ia_variables_json MEDIUMTEXT DEFAULT NULL AFTER ia_paso_pendiente_json"],
        ['quiz_dinamico', 'ia_generar_resumen', "ALTER TABLE quiz_dinamico ADD COLUMN IF NOT EXISTS ia_generar_resumen TINYINT(1) NOT NULL DEFAULT 1 AFTER ia_max_preguntas"],
        ['quiz_dinamico', 'ia_generar_preguntas', "ALTER TABLE quiz_dinamico ADD COLUMN IF NOT EXISTS ia_generar_preguntas TINYINT(1) NOT NULL DEFAULT 1 AFTER ia_generar_resumen"],
        ['quiz_dinamico', 'mostrar_respuestas', "ALTER TABLE quiz_dinamico ADD COLUMN IF NOT EXISTS mostrar_respuestas TINYINT(1) NOT NULL DEFAULT 1 AFTER ia_generar_preguntas"],
        ['quiz_dinamico_preguntas', 'permite_omitir', "ALTER TABLE quiz_dinamico_preguntas ADD COLUMN IF NOT EXISTS permite_omitir TINYINT(1) NOT NULL DEFAULT 0 AFTER mostrar_acciones"],
        ['quiz_dinamico_respuestas', 'omitida', "ALTER TABLE quiz_dinamico_respuestas ADD COLUMN IF NOT EXISTS omitida TINYINT(1) NOT NULL DEFAULT 0 AFTER texto_respuesta"],
        ['quiz_dinamico_sesiones', 'ia_propuesta_json', "ALTER TABLE quiz_dinamico_sesiones ADD COLUMN IF NOT EXISTS ia_propuesta_json MEDIUMTEXT NULL AFTER ia_preguntas_json"],
        ['quiz_dinamico_sesiones', 'ia_propuesta_estado', "ALTER TABLE quiz_dinamico_sesiones ADD COLUMN IF NOT EXISTS ia_propuesta_estado ENUM('no_aplica','pendiente','confirmada','descartada') NOT NULL DEFAULT 'no_aplica' AFTER ia_propuesta_json"],
        ['quiz_dinamico', 'presentacion', "ALTER TABLE quiz_dinamico ADD COLUMN IF NOT EXISTS presentacion ENUM('formulario','conversacion','hibrida') NOT NULL DEFAULT 'formulario' AFTER mostrar_respuestas"],
        ['quiz_dinamico_preguntas', 'narracion_modo', "ALTER TABLE quiz_dinamico_preguntas ADD COLUMN IF NOT EXISTS narracion_modo ENUM('esencia','literal') NOT NULL DEFAULT 'esencia' AFTER narracion_texto"],
        ['quiz_dinamico_preguntas', 'solo_informativa', "ALTER TABLE quiz_dinamico_preguntas ADD COLUMN IF NOT EXISTS solo_informativa TINYINT(1) NOT NULL DEFAULT 0 AFTER permite_omitir"],
        ['quiz_dinamico_preguntas', 'objetivo_bloque', "ALTER TABLE quiz_dinamico_preguntas ADD COLUMN IF NOT EXISTS objetivo_bloque TEXT NULL AFTER solo_informativa"],
        ['quiz_dinamico_preguntas', 'criterio_avance', "ALTER TABLE quiz_dinamico_preguntas ADD COLUMN IF NOT EXISTS criterio_avance TEXT NULL AFTER objetivo_bloque"],
        ['quiz_dinamico_preguntas', 'permite_cubierto', "ALTER TABLE quiz_dinamico_preguntas ADD COLUMN IF NOT EXISTS permite_cubierto TINYINT(1) NOT NULL DEFAULT 0 AFTER criterio_avance"],
        ['quiz_dinamico_preguntas', 'bloque_protegido', "ALTER TABLE quiz_dinamico_preguntas ADD COLUMN IF NOT EXISTS bloque_protegido TINYINT(1) NOT NULL DEFAULT 0 AFTER permite_cubierto"],
        ['quiz_dinamico_sesiones', 'pausa_texto_hash', "ALTER TABLE quiz_dinamico_sesiones ADD COLUMN IF NOT EXISTS pausa_texto_hash CHAR(64) NULL AFTER ia_propuesta_estado"],
        ['quiz_dinamico_sesiones', 'retoma_pendiente', "ALTER TABLE quiz_dinamico_sesiones ADD COLUMN IF NOT EXISTS retoma_pendiente TINYINT(1) NOT NULL DEFAULT 0 AFTER pausa_texto_hash"],
        ['quiz_dinamico_respuestas', 'texto_reformulado', "ALTER TABLE quiz_dinamico_respuestas ADD COLUMN texto_reformulado TEXT DEFAULT NULL AFTER texto_respuesta"],
        ['quiz_dinamico_respuestas', 'opciones_json', "ALTER TABLE quiz_dinamico_respuestas ADD COLUMN opciones_json LONGTEXT DEFAULT NULL AFTER opcion_id"],
        // Niveles de intervención de la IA por bloque (NULL = se deduce de ia_adaptativa), etapa terminal,
        // tarjeta comparativa y las tarjetas ya armadas/corregidas de cada sesión.
        ['quiz_dinamico_preguntas', 'ia_nivel', "ALTER TABLE quiz_dinamico_preguntas ADD COLUMN IF NOT EXISTS ia_nivel ENUM('protegido','personalizado','conversacion','bifurcacion') NULL DEFAULT NULL AFTER ia_adaptativa"],
        ['quiz_dinamico_preguntas', 'etapa_terminal', "ALTER TABLE quiz_dinamico_preguntas ADD COLUMN IF NOT EXISTS etapa_terminal TINYINT(1) NOT NULL DEFAULT 0 AFTER bloque_protegido"],
        ['quiz_dinamico_preguntas', 'comparar_json', "ALTER TABLE quiz_dinamico_preguntas ADD COLUMN IF NOT EXISTS comparar_json TEXT NULL AFTER etapa_terminal"],
        ['quiz_dinamico_sesiones', 'tarjetas_json', "ALTER TABLE quiz_dinamico_sesiones ADD COLUMN IF NOT EXISTS tarjetas_json MEDIUMTEXT NULL AFTER retoma_pendiente"],
        ['quiz_dinamico_respuestas', 'ia_variables_antes_json', "ALTER TABLE quiz_dinamico_respuestas ADD COLUMN ia_variables_antes_json MEDIUMTEXT DEFAULT NULL AFTER texto_reformulado"],
    ];
    foreach ($columnasNuevas as [$tabla, $columnaNueva, $alter]) {
        $columnaExiste = $conn->query("SHOW COLUMNS FROM `$tabla` LIKE '" . $conn->real_escape_string($columnaNueva) . "'");
        if (!$columnaExiste || $columnaExiste->num_rows === 0) {
            if (!$conn->query($alter)) {
                throw new RuntimeException('No se pudo ampliar el esquema de Wizards: ' . $conn->error);
            }
        }
    }

    $columna = $conn->query("SHOW COLUMNS FROM quiz_dinamico_contenidos LIKE 'tipo_contenido'")->fetch_assoc();
    if (!$columna || !str_contains((string) $columna['Type'], "'leccion'")) {
        if (!$conn->query("ALTER TABLE quiz_dinamico_contenidos MODIFY tipo_contenido ENUM('curso','evento','leccion') NOT NULL")) {
            throw new RuntimeException('No se pudo habilitar quizzes por lección: ' . $conn->error);
        }
    }
    $columnaTipoPregunta = $conn->query("SHOW COLUMNS FROM quiz_dinamico_preguntas LIKE 'tipo'")->fetch_assoc();
    if (!$columnaTipoPregunta || !str_contains((string) $columnaTipoPregunta['Type'], "'opcion_multiple'")) {
        if (!$conn->query("ALTER TABLE quiz_dinamico_preguntas MODIFY tipo ENUM('opcion_unica','opcion_multiple','lista','texto_corto','texto_libre','numero','fecha') NOT NULL DEFAULT 'opcion_unica'")) {
            throw new RuntimeException('No se pudieron habilitar los nuevos tipos de pregunta: ' . $conn->error);
        }
    }
    // El registro transversal forma parte del mismo modulo y debe quedar
    // migrado antes de que un Wizard intente leer o escribir su contexto.
    wizard_procesos_asegurar_esquema($conn);
    $preparado = true;
}

function quiz_dinamico_de_contenido(mysqli $conn, string $tipo, int $contenidoId): array
{
    $stmt = $conn->prepare(
        "SELECT q.* FROM quiz_dinamico_contenidos qc
         JOIN quiz_dinamico q ON q.id = qc.quiz_id
         WHERE qc.tipo_contenido = ? AND qc.contenido_id = ? AND q.estado = 'publicado'
         ORDER BY q.titulo"
    );
    $stmt->bind_param('si', $tipo, $contenidoId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/** Los Wizards vinculados a un cambio conservan el acceso del contenido donde se publicaron. */
function quiz_dinamico_acceso_cambio(mysqli $conn, int $quizId, array $usuario): bool
{
    require_once __DIR__ . '/leccion_instrumento.php';
    // También cuentan las lecciones donde este Wizard fue sustituido: quien ya
    // lo había iniciado puede terminarlo (3a Actualización, sustitución).
    $sustituciones = $conn->query("SHOW TABLES LIKE 'quiz_dinamico_sustituciones'")->num_rows > 0;
    $stmt = $conn->prepare("SELECT qc.tipo_contenido, qc.contenido_id FROM quiz_dinamico_contenidos qc
        JOIN quiz_dinamico q ON q.id=qc.quiz_id AND q.estado='publicado' WHERE qc.quiz_id=?"
        . ($sustituciones ? " UNION SELECT 'leccion', x.leccion_id FROM quiz_dinamico_sustituciones x JOIN quiz_dinamico q2 ON q2.id=x.quiz_anterior_id AND q2.estado='publicado' WHERE x.quiz_anterior_id=" . (int) $quizId : ''));
    $stmt->bind_param('i', $quizId);
    $stmt->execute();
    $contenidos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($contenidos as $contenido) {
        $id = (int) $contenido['contenido_id'];
        $acceso = match ($contenido['tipo_contenido']) {
            'leccion' => leccion_instrumento_usuario_puede($conn, $id, $usuario, false),
            'curso' => usuario_tiene_acceso_curso((int) $usuario['id'], $id),
            'evento' => usuario_esta_inscrito_evento((int) $usuario['id'], $id),
            default => false,
        };
        if ($acceso) return true;
    }
    return false;
}

/**
 * Modalidad del recorrido (W02): Chat = 'conversacion', Bloques = 'formulario';
 * 'hibrida' solo la conservan Wizards anteriores. Una sesión iniciada usa la
 * de su instantánea (config_json); si no la tiene, la vigente del Wizard.
 */
function wizard_modalidades(): array
{
    return ['conversacion' => 'Chat', 'formulario' => 'Bloques', 'hibrida' => 'Híbrida (versión anterior)'];
}

function wizard_presentacion_sesion(?string $configJson, ?string $vigente): string
{
    $cfg = json_decode((string) $configJson, true);
    $valor = is_array($cfg) ? (string) ($cfg['presentacion'] ?? '') : '';
    if (!array_key_exists($valor, wizard_modalidades())) $valor = (string) $vigente;
    return array_key_exists($valor, wizard_modalidades()) ? $valor : 'formulario';
}

/**
 * W02: ¿la sesión tiene permiso de escribir en un cambio (vínculo)? Solo si el
 * Wizard pidió elegir el cambio al empezar (menú de cambio o «para qué») o si
 * su operación al terminar escribe en un cambio (agregar/asociar acción). Sin
 * vínculo, lo que se elija dentro de una pregunta es una referencia temporal:
 * no mueve la cadena, no cambia proceso_id ni pide altas al cerrar.
 */
function wizard_sesion_con_vinculo(mysqli $conn, array $sesion): bool
{
    if (!empty($sesion['pregunta_para_que_id'])) return true;
    $escribeEnCambio = static fn ($op) => in_array((string) $op, ['asociar_accion', 'agregar_accion', 'para_que'], true);
    $cfg = json_decode((string) ($sesion['config_json'] ?? ''), true);
    if (is_array($cfg) && isset($cfg['menus']['cambio'])) return $cfg['menus']['cambio'] !== 'ninguno' || $escribeEnCambio($cfg['operacion'] ?? '');
    require_once __DIR__ . '/wizard_cadenas.php';
    $stmt = $conn->prepare('SELECT pregunta_para_que_id, menu_cambio, operacion FROM quiz_dinamico WHERE id=?');
    $quizId = (int) ($sesion['quiz_id'] ?? 0);
    $stmt->bind_param('i', $quizId);
    $stmt->execute();
    $quiz = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();
    return $quiz && (wizard_usa_selector_cambio($quiz) || $escribeEnCambio($quiz['operacion'] ?? ''));
}

/** Referencia temporal elegida en la sesión: ['cambio_id' => int, 'accion_id' => ?int] o null. */
function wizard_sesion_referencia(array $sesion): ?array
{
    $cfg = json_decode((string) ($sesion['config_json'] ?? ''), true);
    $ref = is_array($cfg) ? ($cfg['referencia'] ?? null) : null;
    return is_array($ref) && !empty($ref['cambio_id']) ? ['cambio_id' => (int) $ref['cambio_id'], 'accion_id' => !empty($ref['accion_id']) ? (int) $ref['accion_id'] : null] : null;
}

function wizard_sesion_guardar_referencia(mysqli $conn, int $sesionId, int $usuarioId, ?string $configJson, int $cambioId, ?int $accionId): void
{
    $cfg = json_decode((string) $configJson, true);
    if (!is_array($cfg)) $cfg = [];
    $cfg['referencia'] = ['cambio_id' => $cambioId, 'accion_id' => $accionId];
    $json = json_encode($cfg, JSON_UNESCAPED_UNICODE);
    $stmt = $conn->prepare('UPDATE quiz_dinamico_sesiones SET config_json=? WHERE id=? AND usuario_id=?');
    $stmt->bind_param('sii', $json, $sesionId, $usuarioId);
    $stmt->execute();
    $stmt->close();
}

/** URL para pasar a otra práctica (cambio) del mismo Wizard: la actual queda en pausa. */
function wizard_url_otra_practica(int $quizId, bool $preview, int $cambioId): string
{
    return '?action=quiz_dinamico&id=' . $quizId . ($preview ? '&preview=1' : '') . '&cambio=' . $cambioId;
}

function quiz_dinamico_cambio_propio(mysqli $conn, int $usuarioId, int $procesoId, bool $bloquear = false): ?array
{
    // Vista previa: un cambio agregado durante la prueba vive solo en la sesión (W08).
    if (wizard_ensayo_es_id($procesoId)) return wizard_ensayo_cambio($procesoId);
    $sql = "SELECT id,cambio,area,motivacion FROM usuario_wizard_procesos WHERE id=? AND usuario_id=? AND estado<>'archivado'";
    $stmt = $conn->prepare($sql . ($bloquear ? ' FOR UPDATE' : ''));
    $stmt->bind_param('ii', $procesoId, $usuarioId);
    $stmt->execute();
    $cambio = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $cambio;
}

/** Un borrador vinculado solo se reanuda para el mismo cambio. */
function quiz_dinamico_sesion_activa(mysqli $conn, int $quizId, int $usuarioId, bool $preview, ?int $procesoId = null): ?array
{
    $esPreview = (int) $preview;
    $stmt = $conn->prepare("SELECT s.id,s.pregunta_actual_id,s.proceso_id,s.retoma_pendiente FROM quiz_dinamico_sesiones s
        JOIN quiz_dinamico_preguntas p ON p.id=s.pregunta_actual_id AND p.quiz_id=s.quiz_id
        WHERE s.usuario_id=? AND s.quiz_id=? AND s.estado='en_progreso' AND s.es_preview=?
          AND s.proceso_id <=> ? ORDER BY s.id DESC LIMIT 1");
    $stmt->bind_param('iiii', $usuarioId, $quizId, $esPreview, $procesoId);
    $stmt->execute();
    $sesion = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $sesion;
}

function quiz_dinamico_enlaces_para_que(mysqli $conn, array $usuario, int $procesoId): array
{
    $enlaces = [];
    $filas = $conn->query("SELECT id,titulo FROM quiz_dinamico WHERE estado='publicado' AND pregunta_para_que_id IS NOT NULL ORDER BY titulo");
    foreach ($filas as $quiz) {
        $id = (int) $quiz['id'];
        if (!quiz_dinamico_acceso_cambio($conn, $id, $usuario)) continue;
        $enlaces[] = ['titulo' => $quiz['titulo'], 'url' => BASE_URL . '/index.php?action=quiz_dinamico&id=' . $id . '&cambio=' . $procesoId];
    }
    return $enlaces;
}

function quiz_dinamico_preguntas(mysqli $conn, int $quizId): array
{
    // El constructor solo debe ver las preguntas maestras. Las preguntas
    // generadas/renderizadas para una sesión conservan el mismo quiz_id pero
    // tienen sesion_id y forman parte del historial inmutable del usuario.
    $stmt = $conn->prepare('SELECT * FROM quiz_dinamico_preguntas WHERE quiz_id = ? AND sesion_id IS NULL ORDER BY orden, id');
    $stmt->bind_param('i', $quizId);
    $stmt->execute();
    $preguntas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    if (!$preguntas) return [];

    $ids = array_column($preguntas, 'id');
    $marcadores = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $conn->prepare("SELECT * FROM quiz_dinamico_opciones WHERE pregunta_id IN ($marcadores) ORDER BY orden, id");
    $tipos = str_repeat('i', count($ids));
    $stmt->bind_param($tipos, ...$ids);
    $stmt->execute();
    $opciones = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $opcionesPorPregunta = [];
    foreach ($opciones as $op) {
        $opcionesPorPregunta[(int) $op['pregunta_id']][] = $op;
    }
    foreach ($preguntas as &$p) {
        $p['opciones'] = $opcionesPorPregunta[(int) $p['id']] ?? [];
    }
    return $preguntas;
}

/**
 * Nivel de intervención de la IA en un bloque:
 *  protegido     → se presenta tal cual y después no interviene la IA;
 *  personalizado → puede contextualizarse con respuestas anteriores; después sigue la ruta;
 *  conversacion  → además puede pedir aclaraciones (preguntas nuevas) antes de seguir la ruta;
 *  bifurcacion   → además puede saltar a etapas autorizadas o terminar.
 * Sin nivel guardado se deduce del interruptor anterior (IA activa = bifurcación, que era su comportamiento).
 */
function wizard_ia_nivel(array $pregunta): string
{
    $nivel = (string) ($pregunta['ia_nivel'] ?? '');
    if (in_array($nivel, ['protegido', 'personalizado', 'conversacion', 'bifurcacion'], true)) return $nivel;
    return (int) ($pregunta['ia_adaptativa'] ?? 0) === 1 ? 'bifurcacion' : 'protegido';
}

/** Opciones del selector «Intervención de Arjuna» del editor. */
function wizard_ia_niveles(): array
{
    return [
        'protegido' => ['Texto protegido', 'Arjuna presenta exactamente lo que escribiste y no interviene después de la respuesta.'],
        'personalizado' => ['Personalización controlada', 'Arjuna puede adaptar este bloque con las respuestas anteriores, conservando su propósito y su destino.'],
        'conversacion' => ['Conversación adaptativa', 'Además, después de la respuesta puede pedir una aclaración o profundizar antes de seguir la ruta.'],
        'bifurcacion' => ['Bifurcación autorizada', 'Además, puede saltar a una etapa marcada como opcional o terminar si no quedan etapas obligatorias.'],
    ];
}

/** Opciones del selector «Tipo de etapa». */
function wizard_etapas(): array
{
    return [
        'normal' => ['Normal', 'Sigue la ruta prevista.'],
        'informativa' => ['Informativa', 'Se lee o se narra y se continúa sin pedir respuesta.'],
        'opcional' => ['Opcional', 'Se puede saltar si su objetivo ya quedó cubierto (solo en bifurcación autorizada).'],
        'obligatoria' => ['Obligatoria', 'Siempre se presenta: la IA no puede saltarla ni terminar antes de ella.'],
        'terminal' => ['Terminal', 'Al responderla termina el recorrido, aunque tenga una ruta guardada.'],
    ];
}

function wizard_etapa_de(array $p): string
{
    if ((int) ($p['etapa_terminal'] ?? 0) === 1) return 'terminal';
    if ((int) ($p['solo_informativa'] ?? 0) === 1) return 'informativa';
    if ((int) ($p['bloque_protegido'] ?? 0) === 1) return 'obligatoria';
    if ((int) ($p['permite_cubierto'] ?? 0) === 1) return 'opcional';
    return 'normal';
}

/**
 * Normaliza la configuración de la tarjeta comparativa que manda el editor.
 * $fuente traduce cada referencia (id real o temporal) a un id real, o null si no vale.
 */
function wizard_comparar_normalizar(?string $json, callable $fuente): ?string
{
    $c = json_decode((string) $json, true);
    if (!is_array($c) || empty($c['activa'])) return null;
    $campos = [];
    foreach ((array) ($c['campos'] ?? []) as $campo) {
        $campo = mb_substr(trim((string) $campo), 0, 80);
        if ($campo !== '' && count($campos) < 8) $campos[] = $campo;
    }
    $perspectivas = [];
    foreach ((array) ($c['perspectivas'] ?? []) as $per) {
        if (!is_array($per) || count($perspectivas) >= 4) continue;
        $ids = [];
        foreach ((array) ($per['fuentes'] ?? []) as $f) {
            $real = $fuente((string) $f);
            if ($real && !in_array($real, $ids, true)) $ids[] = $real;
        }
        $titulo = mb_substr(trim((string) ($per['titulo'] ?? '')), 0, 80);
        if (!$ids) continue;
        $perspectivas[] = ['titulo' => $titulo !== '' ? $titulo : 'Perspectiva ' . (count($perspectivas) + 1), 'fuentes' => $ids];
    }
    if (count($perspectivas) < 1) return null;
    return json_encode(['activa' => 1, 'campos' => $campos, 'perspectivas' => $perspectivas, 'esquema' => !empty($c['esquema']) ? 1 : 0], JSON_UNESCAPED_UNICODE);
}

function quiz_dinamico_siguiente_predefinida(mysqli $conn, int $preguntaId, ?int $opcionId): ?int
{
    // Una etapa terminal cierra el recorrido aunque tenga una ruta guardada.
    $stmt = $conn->prepare('SELECT etapa_terminal FROM quiz_dinamico_preguntas WHERE id = ?');
    $stmt->bind_param('i', $preguntaId);
    $stmt->execute();
    $terminal = (int) ($stmt->get_result()->fetch_row()[0] ?? 0) === 1;
    $stmt->close();
    if ($terminal) return null;
    if ($opcionId !== null) {
        $stmt = $conn->prepare('SELECT siguiente_pregunta_id FROM quiz_dinamico_opciones WHERE id = ? AND pregunta_id = ?');
        $stmt->bind_param('ii', $opcionId, $preguntaId);
    } else {
        $stmt = $conn->prepare('SELECT siguiente_pregunta_id FROM quiz_dinamico_preguntas WHERE id = ?');
        $stmt->bind_param('i', $preguntaId);
    }
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return isset($fila['siguiente_pregunta_id']) ? (int) $fila['siguiente_pregunta_id'] : null;
}

function quiz_dinamico_opciones_seleccionadas(mysqli $conn, int $preguntaId, array $opcionIds): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $opcionIds), static fn ($id) => $id > 0)));
    if (!$ids) return [];
    $marcadores = implode(',', array_fill(0, count($ids), '?'));
    $tipos = str_repeat('i', count($ids) + 1);
    $parametros = array_merge([$preguntaId], $ids);
    $stmt = $conn->prepare("SELECT id,texto FROM quiz_dinamico_opciones WHERE pregunta_id=? AND id IN ($marcadores) ORDER BY orden,id");
    $stmt->bind_param($tipos, ...$parametros);
    $stmt->execute();
    $opciones = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return array_map(static fn ($op) => ['id' => (int)$op['id'], 'texto' => (string)$op['texto']], $opciones);
}

function quiz_dinamico_valor_respuesta(mysqli $conn, int $preguntaId, ?int $opcionId, ?string $texto, array $opcionIds = []): string
{
    if ($opcionIds) {
        $opciones = quiz_dinamico_opciones_seleccionadas($conn, $preguntaId, $opcionIds);
        return implode(', ', array_column($opciones, 'texto'));
    }
    if ($opcionId === null) return trim((string) $texto);
    $stmt = $conn->prepare('SELECT texto FROM quiz_dinamico_opciones WHERE id = ? AND pregunta_id = ?');
    $stmt->bind_param('ii', $opcionId, $preguntaId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return trim((string) ($fila['texto'] ?? ''));
}

/** Guarda la respuesta y mueve atómicamente la sesión al destino indicado. */
function quiz_dinamico_guardar_respuesta_y_avanzar(
    mysqli $conn,
    int $sesionId,
    int $preguntaId,
    ?int $opcionId,
    ?string $texto,
    ?int $siguienteId,
    array $opcionIds = [],
    ?string $iaVariablesAntesJson = null,
    int $omitida = 0
): ?int {
    $opciones = quiz_dinamico_opciones_seleccionadas($conn, $preguntaId, $opcionIds);
    $opcionesJson = $opciones ? json_encode($opciones, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
    if ($opciones && trim((string)$texto) === '') $texto = implode(', ', array_column($opciones, 'texto'));
    if ($omitida === 1) $texto = null;
    $stmt = $conn->prepare('INSERT INTO quiz_dinamico_respuestas (sesion_id, pregunta_id, opcion_id, opciones_json, texto_respuesta, omitida, ia_variables_antes_json) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $stmt->bind_param('iiissis', $sesionId, $preguntaId, $opcionId, $opcionesJson, $texto, $omitida, $iaVariablesAntesJson);
    $stmt->execute();
    $stmt->close();

    if ($siguienteId === null) {
        $stmt = $conn->prepare("UPDATE quiz_dinamico_sesiones SET pregunta_actual_id = NULL, estado = 'completada', completada_at = NOW(), ia_paso_pendiente_json=NULL WHERE id = ?");
        $stmt->bind_param('i', $sesionId);
    } else {
        $stmt = $conn->prepare('UPDATE quiz_dinamico_sesiones SET pregunta_actual_id = ?, ia_paso_pendiente_json=NULL WHERE id = ?');
        $stmt->bind_param('ii', $siguienteId, $sesionId);
    }
    $stmt->execute();
    $stmt->close();
    if ($siguienteId === null) {
        // Cadena por cambio, operación pendiente de confirmar y registro en
        // «Experiencias y aprendizajes» (3a Actualización).
        require_once __DIR__ . '/wizard_cadenas.php';
        wizard_sesion_al_completar($conn, $sesionId);
    }
    return $siguienteId;
}

// Recorrido DFS con pila de "en curso" para detectar ciclos reales (A->B->A),
// y validación de que cada `siguiente_pregunta_id` apunte a una pregunta que
// exista en este mismo quiz. $preguntas ya debe incluir 'opciones' (ver
// quiz_dinamico_preguntas()). Devuelve null si el grafo es válido, o un
// mensaje describiendo el problema.
function quiz_dinamico_validar_grafo(array $preguntas, ?int $preguntaInicialId): ?string
{
    $idsValidos = array_map(static fn ($p) => (int) $p['id'], $preguntas);
    $idsValidos = array_flip($idsValidos);
    $etiquetas = [];
    foreach ($preguntas as $p) {
        $etiquetas[(int) $p['id']] = mb_strimwidth((string) $p['enunciado'], 0, 40, '…');
    }

    if ($preguntaInicialId !== null && !isset($idsValidos[$preguntaInicialId])) {
        return 'La pregunta inicial seleccionada no existe en este quiz.';
    }

    $siguientes = [];
    foreach ($preguntas as $p) {
        $destinos = [];
        if (in_array($p['tipo'], ['texto_corto','texto_libre','numero','fecha','opcion_multiple'], true)) {
            if ($p['siguiente_pregunta_id'] !== null) {
                $destinos[] = (int) $p['siguiente_pregunta_id'];
            }
        } else {
            foreach ($p['opciones'] as $op) {
                if ($op['siguiente_pregunta_id'] !== null) {
                    $destinos[] = (int) $op['siguiente_pregunta_id'];
                }
            }
        }
        foreach ($destinos as $d) {
            if (!isset($idsValidos[$d])) {
                return 'La pregunta "' . mb_strimwidth((string) $p['enunciado'], 0, 40, '…') . '" tiene un salto a una pregunta que no existe.';
            }
        }
        $siguientes[(int) $p['id']] = $destinos;
    }

    $estado = []; // 0=no visitado, 1=en la pila actual, 2=resuelto sin ciclos
    $pila = [];
    $dfs = function (int $id) use (&$dfs, &$estado, &$siguientes, &$pila, &$etiquetas): ?string {
        $estado[$id] = 1;
        $pila[] = $id;
        foreach ($siguientes[$id] ?? [] as $destino) {
            if (($estado[$destino] ?? 0) === 1) {
                $ciclo = implode(' → ', array_map(static fn ($pid) => $etiquetas[$pid] ?? "#$pid", array_merge($pila, [$destino])));
                return "Se detectó un ciclo infinito entre preguntas: $ciclo.";
            }
            if (($estado[$destino] ?? 0) === 0) {
                $err = $dfs($destino);
                if ($err !== null) return $err;
            }
        }
        array_pop($pila);
        $estado[$id] = 2;
        return null;
    };

    foreach (array_keys($siguientes) as $id) {
        if (($estado[$id] ?? 0) === 0) {
            $err = $dfs($id);
            if ($err !== null) return $err;
        }
    }
    return null;
}

/** Elimina sesiones de vista previa y cualquier pregunta IA ligada a ellas. */
function quiz_dinamico_limpiar_previews(mysqli $conn, int $quizId, ?int $usuarioId = null, bool $soloMismoCambio = false, ?int $procesoId = null): void
{
    if ($usuarioId !== null && $soloMismoCambio) {
        // W02: la prueba de otro cambio queda en pausa; solo se reemplaza la del mismo.
        $stmt = $conn->prepare('SELECT id FROM quiz_dinamico_sesiones WHERE usuario_id=? AND quiz_id=? AND es_preview=1 AND proceso_id <=> ?');
        $stmt->bind_param('iii', $usuarioId, $quizId, $procesoId);
    } elseif ($usuarioId !== null) {
        $stmt = $conn->prepare('SELECT id FROM quiz_dinamico_sesiones WHERE usuario_id=? AND quiz_id=? AND es_preview=1');
        $stmt->bind_param('ii', $usuarioId, $quizId);
    } else {
        $stmt = $conn->prepare('SELECT id FROM quiz_dinamico_sesiones WHERE quiz_id=? AND es_preview=1');
        $stmt->bind_param('i', $quizId);
    }
    $stmt->execute();
    $previews = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'id'));
    $stmt->close();
    if (!$previews) return;

    $marcadores = implode(',', array_fill(0, count($previews), '?'));
    $tipos = str_repeat('i', count($previews));
    $stmt = $conn->prepare("DELETE FROM quiz_dinamico_preguntas WHERE sesion_id IN ($marcadores)");
    $stmt->bind_param($tipos, ...$previews); $stmt->execute(); $stmt->close();
    $stmt = $conn->prepare("DELETE FROM quiz_dinamico_sesiones WHERE id IN ($marcadores)");
    $stmt->bind_param($tipos, ...$previews); $stmt->execute(); $stmt->close();
}

function quiz_dinamico_iniciar_sesion(mysqli $conn, int $usuarioId, int $quizId, bool $consentimientoIa = false, bool $esPreview = false, ?int $procesoId = null, ?int $sesionBaseId = null): int
{
    $stmt = $conn->prepare('SELECT pregunta_inicial_id, ia_activa, pregunta_para_que_id, version FROM quiz_dinamico WHERE id = ?');
    $stmt->bind_param('i', $quizId);
    $stmt->execute();
    $configuracion = $stmt->get_result()->fetch_assoc() ?: [];
    $preguntaInicial = $configuracion['pregunta_inicial_id'] ?? null;
    $iaActiva = (int) ($configuracion['ia_activa'] ?? 0) === 1;
    $stmt->close();
    if ($iaActiva && !$consentimientoIa) {
        throw new InvalidArgumentException('Se requiere consentimiento para iniciar este Wizard con IA.');
    }

    if ($esPreview) {
        // Una nueva prueba reemplaza las anteriores del mismo admin/Wizard.
        // Primero se eliminan preguntas materializadas por IA para no dejar
        // registros de sesión huérfanos.
        quiz_dinamico_limpiar_previews($conn, $quizId, $usuarioId, true, $procesoId);
    }

    $iaEstado = $iaActiva ? 'pendiente' : 'no_aplica';
    $consentimientoSql = ($iaActiva && $consentimientoIa) ? date('Y-m-d H:i:s') : null;
    $previewValor = $esPreview ? 1 : 0;
    $preguntaParaQue = $procesoId ? $configuracion['pregunta_para_que_id'] : null;
    $stmt = $conn->prepare("INSERT INTO quiz_dinamico_sesiones (usuario_id, quiz_id, pregunta_actual_id, estado, es_preview, iniciada_at, consentimiento_ia_at, ia_estado, proceso_id, pregunta_para_que_id) VALUES (?, ?, ?, 'en_progreso', ?, NOW(), ?, ?, ?, ?)");
    $stmt->bind_param('iiiissii', $usuarioId, $quizId, $preguntaInicial, $previewValor, $consentimientoSql, $iaEstado, $procesoId, $preguntaParaQue);
    $stmt->execute();
    $sesionId = $stmt->insert_id;
    $stmt->close();
    // Versión del Wizard y lección/sesión de origen: la lección solo se
    // guarda si es inequívoca (el Wizard está vigente en una sola lección).
    $versionQuiz = (int) ($configuracion['version'] ?? 1);
    $stmt = $conn->prepare("SELECT MIN(contenido_id), COUNT(*) FROM quiz_dinamico_contenidos WHERE quiz_id=? AND tipo_contenido='leccion'");
    $stmt->bind_param('i', $quizId);
    $stmt->execute();
    [$leccionOrigen, $totalLecciones] = $stmt->get_result()->fetch_row();
    $stmt->close();
    $leccionOrigen = (int) $totalLecciones === 1 ? (int) $leccionOrigen : null;
    $stmt = $conn->prepare('UPDATE quiz_dinamico_sesiones SET quiz_version=?, leccion_id=? WHERE id=?');
    $stmt->bind_param('iii', $versionQuiz, $leccionOrigen, $sesionId);
    $stmt->execute();
    $stmt->close();
    // 3a Actualización: instantánea de función, menús, operación y criterio
    // con la que empieza la sesión (wizard_cadenas.php).
    require_once __DIR__ . '/wizard_cadenas.php';
    $configJson = json_encode(wizard_config_instantanea($conn, $quizId), JSON_UNESCAPED_UNICODE);
    $stmt = $conn->prepare('UPDATE quiz_dinamico_sesiones SET config_json=? WHERE id=?');
    $stmt->bind_param('si', $configJson, $sesionId);
    $stmt->execute();
    $stmt->close();
    if ($sesionBaseId) {
        $stmt = $conn->prepare('UPDATE quiz_dinamico_sesiones SET sesion_base_id=? WHERE id=?');
        $stmt->bind_param('ii', $sesionBaseId, $sesionId);
        $stmt->execute();
        $stmt->close();
    }
    return $sesionId;
}

// Registra la respuesta de la pregunta actual de la sesión, avanza
// pregunta_actual_id a la siguiente (según la opción elegida, o el
// siguiente_pregunta_id de la propia pregunta si es texto_libre), y marca la
// sesión como completada cuando no hay siguiente. Devuelve el id de la
// siguiente pregunta o null si el quiz terminó.
function quiz_dinamico_responder(mysqli $conn, int $sesionId, int $preguntaId, ?int $opcionId, ?string $texto, array $opcionIds = [], int $omitida = 0): ?int
{
    $siguienteId = quiz_dinamico_siguiente_predefinida($conn, $preguntaId, $opcionId);
    return quiz_dinamico_guardar_respuesta_y_avanzar($conn, $sesionId, $preguntaId, $opcionId, $texto, $siguienteId, $opcionIds, null, $omitida);
}

/** «paso» solo, escrito o dicho, pide omitir. Una frase que contiene la palabra no. */
function wizard_respuesta_es_paso(?string $texto): bool
{
    $limpio = mb_strtolower(trim((string) $texto));
    $limpio = preg_replace('/[.!¡¿?…]+$/u', '', $limpio) ?? $limpio;
    return $limpio === 'paso';
}

/** Sesión terminada del mismo usuario y Wizard que puede servir de base para «Editar mis respuestas». */
function quiz_dinamico_sesion_base_valida(mysqli $conn, int $sesionBaseId, int $usuarioId, int $quizId, bool $esPreview): ?array
{
    $preview = (int) $esPreview;
    $stmt = $conn->prepare("SELECT id,consentimiento_ia_at,proceso_id FROM quiz_dinamico_sesiones
        WHERE id=? AND usuario_id=? AND quiz_id=? AND estado='completada' AND es_preview=?");
    $stmt->bind_param('iiii', $sesionBaseId, $usuarioId, $quizId, $preview);
    $stmt->execute();
    $sesion = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $sesion ?: null;
}

/**
 * Respuesta anterior a la misma pregunta en la sesión base. Las preguntas que
 * la IA materializa tienen id nuevo en cada sesión: se emparejan por su
 * pregunta de origen y, si no tienen, por el mismo enunciado. Las opciones se
 * emparejan por texto por la misma razón.
 * @return array{texto: ?string, opciones: int[]}|null
 */
function quiz_dinamico_respuesta_base(mysqli $conn, int $sesionBaseId, array $pregunta, array $opciones): ?array
{
    $origen = (int) ($pregunta['pregunta_origen_id'] ?: $pregunta['id']);
    $stmt = $conn->prepare("SELECT r.texto_respuesta,r.opciones_json,o.texto AS opcion_texto
        FROM quiz_dinamico_respuestas r
        JOIN quiz_dinamico_preguntas p ON p.id=r.pregunta_id
        LEFT JOIN quiz_dinamico_opciones o ON o.id=r.opcion_id
        WHERE r.sesion_id=? AND (COALESCE(p.pregunta_origen_id,p.id)=? OR p.enunciado=?)
        ORDER BY (COALESCE(p.pregunta_origen_id,p.id)=?) DESC, r.id DESC LIMIT 1");
    $enunciado = (string) $pregunta['enunciado'];
    $stmt->bind_param('iisi', $sesionBaseId, $origen, $enunciado, $origen);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$fila) return null;
    $textosElegidos = [];
    if ($fila['opcion_texto'] !== null) $textosElegidos[] = (string) $fila['opcion_texto'];
    foreach ((array) json_decode((string) $fila['opciones_json'], true) as $op) {
        if (is_array($op) && isset($op['texto'])) $textosElegidos[] = (string) $op['texto'];
    }
    $ids = [];
    foreach ($opciones as $op) {
        if (in_array((string) $op['texto'], $textosElegidos, true)) $ids[] = (int) $op['id'];
    }
    return ['texto' => $fila['texto_respuesta'], 'opciones' => $ids];
}

/** El para qué se vuelca al completar, junto con su fuente y en la misma transacción. */
function quiz_dinamico_responder_cambio(mysqli $conn, int $sesionId, int $usuarioId, int $preguntaId, ?int $opcionId, ?string $texto, array $opcionIds, ?string $confirmado = null): array
{
    wizard_procesos_asegurar_esquema($conn);
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("SELECT s.proceso_id,s.pregunta_para_que_id,s.pregunta_actual_id,q.titulo
            FROM quiz_dinamico_sesiones s JOIN quiz_dinamico q ON q.id=s.quiz_id
            WHERE s.id=? AND s.usuario_id=? AND s.estado='en_progreso' AND s.es_preview=0 FOR UPDATE");
        $stmt->bind_param('ii', $sesionId, $usuarioId);
        $stmt->execute();
        $sesion = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$sesion || (int) $sesion['pregunta_actual_id'] !== $preguntaId) {
            throw new DomainException('Esta sesión ya no coincide con la pregunta actual.');
        }
        $procesoId = (int) $sesion['proceso_id'];
        $cambio = quiz_dinamico_cambio_propio($conn, $usuarioId, $procesoId, true);
        if (!$cambio) throw new DomainException('Este cambio ya no está disponible en Mi proceso.');
        $preguntaParaQue = (int) $sesion['pregunta_para_que_id'];
        if ($preguntaId === $preguntaParaQue && mb_strlen((string) $texto) > 2000) {
            throw new DomainException('Escribe un para qué de hasta 2000 caracteres.');
        }
        $siguiente = quiz_dinamico_siguiente_predefinida($conn, $preguntaId, $opcionId);
        $respuesta = null;
        $paraQue = '';
        if ($siguiente === null) {
            $stmt = $conn->prepare('SELECT id,texto_respuesta FROM quiz_dinamico_respuestas WHERE sesion_id=? AND pregunta_id=? ORDER BY id DESC LIMIT 1');
            $stmt->bind_param('ii', $sesionId, $preguntaParaQue);
            $stmt->execute();
            $respuesta = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $paraQue = trim((string) ($preguntaId === $preguntaParaQue ? $texto : ($respuesta['texto_respuesta'] ?? '')));
            if ($paraQue !== '' && $paraQue !== $confirmado) {
                $conn->commit();
                return ['confirmar_para_que' => $paraQue];
            }
        }
        quiz_dinamico_guardar_respuesta_y_avanzar($conn, $sesionId, $preguntaId, $opcionId, $texto, $siguiente, $opcionIds);
        if ($siguiente === null) {
            if ($paraQue !== '') {
                wizard_procesos_confirmar_para_que($conn, $procesoId, $usuarioId, $paraQue, $sesion['titulo'], $sesionId, null);
                if ($preguntaId === $preguntaParaQue) {
                    $stmt = $conn->prepare('SELECT id FROM quiz_dinamico_respuestas WHERE sesion_id=? AND pregunta_id=? ORDER BY id DESC LIMIT 1');
                    $stmt->bind_param('ii', $sesionId, $preguntaParaQue);
                    $stmt->execute();
                    $respuesta = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                }
                $origen = hash('sha256', 'wizard-para-que:' . $sesionId . ':' . $procesoId);
                $stmt = $conn->prepare("INSERT INTO usuario_wizard_fuentes(proceso_id,sesion_id,respuesta_id,aporte,origen_clave) VALUES (?,?,?,'motivacion',?)");
                $stmt->bind_param('iiis', $procesoId, $sesionId, $respuesta['id'], $origen);
                $stmt->execute();
                $stmt->close();
            }
        }
        $conn->commit();
        return ['siguiente_pregunta_id' => $siguiente, 'completado' => $siguiente === null, 'ia_estado' => 'no_aplica'];
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

/** Deshace el último paso de una sesión activa y devuelve la pregunta anterior. */
function quiz_dinamico_regresar_una_pregunta(mysqli $conn, int $sesionId, int $usuarioId): int
{
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("SELECT pregunta_actual_id FROM quiz_dinamico_sesiones WHERE id=? AND usuario_id=? AND estado='en_progreso' FOR UPDATE");
        $stmt->bind_param('ii', $sesionId, $usuarioId);
        $stmt->execute();
        $sesion = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$sesion) throw new RuntimeException('La sesión ya no está disponible.');

        $stmt = $conn->prepare('SELECT id,pregunta_id,ia_variables_antes_json FROM quiz_dinamico_respuestas WHERE sesion_id=? ORDER BY id DESC LIMIT 1');
        $stmt->bind_param('i', $sesionId);
        $stmt->execute();
        $respuesta = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$respuesta) throw new RuntimeException('Ya estás en la primera pregunta.');

        $preguntaAnteriorId = (int)$respuesta['pregunta_id'];
        $variablesAntes = $respuesta['ia_variables_antes_json'];
        if ($variablesAntes !== null) {
            $stmt = $conn->prepare("UPDATE quiz_dinamico_sesiones SET pregunta_actual_id=?,ia_paso_pendiente_json=NULL,ia_variables_json=?,ia_estado='pendiente' WHERE id=? AND usuario_id=?");
            $stmt->bind_param('isii', $preguntaAnteriorId, $variablesAntes, $sesionId, $usuarioId);
        } else {
            $stmt = $conn->prepare("UPDATE quiz_dinamico_sesiones SET pregunta_actual_id=?,ia_paso_pendiente_json=NULL WHERE id=? AND usuario_id=?");
            $stmt->bind_param('iii', $preguntaAnteriorId, $sesionId, $usuarioId);
        }
        $stmt->execute();
        $stmt->close();

        $respuestaId = (int)$respuesta['id'];
        $stmt = $conn->prepare('DELETE FROM quiz_dinamico_respuestas WHERE id=? AND sesion_id=?');
        $stmt->bind_param('ii', $respuestaId, $sesionId);
        $stmt->execute();
        $stmt->close();

        $preguntaActualId = (int)($sesion['pregunta_actual_id'] ?? 0);
        if ($preguntaActualId > 0 && $preguntaActualId !== $preguntaAnteriorId) {
            $stmt = $conn->prepare('DELETE FROM quiz_dinamico_preguntas WHERE id=? AND sesion_id=? AND es_generada_ia=1');
            $stmt->bind_param('ii', $preguntaActualId, $sesionId);
            $stmt->execute();
            $stmt->close();
        }

        $conn->commit();
        return $preguntaAnteriorId;
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

function quiz_dinamico_sesiones_usuario(mysqli $conn, int $usuarioId, int $limite = 10): array
{
    $stmt = $conn->prepare(
        "SELECT s.id,s.quiz_id,s.proceso_id,s.estado,s.ia_estado,s.iniciada_at,s.completada_at,q.estado AS quiz_estado,q.titulo AS quiz_titulo
         FROM quiz_dinamico_sesiones s JOIN quiz_dinamico q ON q.id = s.quiz_id
         WHERE s.usuario_id = ? AND s.es_preview=0 ORDER BY s.iniciada_at DESC LIMIT ?"
    );
    $stmt->bind_param('ii', $usuarioId, $limite);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function quiz_dinamico_sesion_detalle(mysqli $conn, int $sesionId, int $usuarioId): array
{
    $stmt = $conn->prepare("SELECT s.*, q.titulo AS quiz_titulo,q.pregunta_para_que_id IS NOT NULL AS usa_cambio,
        EXISTS (SELECT 1 FROM usuario_wizard_fuentes f WHERE f.sesion_id=s.id
            AND f.proceso_id=s.proceso_id AND f.aporte='motivacion') AS para_que_guardado
        FROM quiz_dinamico_sesiones s JOIN quiz_dinamico q ON q.id=s.quiz_id WHERE s.id=? AND s.usuario_id=?");
    $stmt->bind_param('ii', $sesionId, $usuarioId);
    $stmt->execute();
    $sesion = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$sesion) return [];

    $stmt = $conn->prepare(
        "SELECT r.id, r.texto_respuesta, r.omitida, r.texto_reformulado, r.opciones_json, p.enunciado AS pregunta_enunciado, p.solo_informativa, o.texto AS opcion_texto
         FROM quiz_dinamico_respuestas r
         JOIN quiz_dinamico_preguntas p ON p.id = r.pregunta_id
         LEFT JOIN quiz_dinamico_opciones o ON o.id = r.opcion_id
         WHERE r.sesion_id = ? ORDER BY r.id"
    );
    $stmt->bind_param('i', $sesionId);
    $stmt->execute();
    $respuestas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $sesion['respuestas'] = $respuestas;
    return $sesion;
}

function quiz_dinamico_perfil_usuario(mysqli $conn, int $usuarioId): array
{
    $stmt = $conn->prepare('SELECT * FROM usuario_wizard_perfil WHERE usuario_id = ?');
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $perfil = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();
    foreach (['logros_json', 'motivaciones_json', 'enfoques_json', 'preguntas_json'] as $campo) {
        $perfil[str_replace('_json', '', $campo)] = json_decode((string) ($perfil[$campo] ?? '[]'), true) ?: [];
    }
    return $perfil;
}

// Un quiz con al menos una sesión de un usuario real ya no puede tener su
// estructura de preguntas/opciones editada (el guardado hace DELETE+reinsert
// total, que dejaría huérfanas las respuestas históricas vía CASCADE) — solo
// título/descripción/estado permanecen editables desde ese punto.
function quiz_dinamico_tiene_sesiones(mysqli $conn, int $quizId): bool
{
    $stmt = $conn->prepare('SELECT 1 FROM quiz_dinamico_sesiones WHERE quiz_id = ? AND es_preview=0 LIMIT 1');
    $stmt->bind_param('i', $quizId);
    $stmt->execute();
    $existe = (bool) $stmt->get_result()->fetch_row();
    $stmt->close();
    return $existe;
}

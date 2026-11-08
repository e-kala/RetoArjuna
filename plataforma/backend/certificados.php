<?php
// Emisión de certificados. Se invoca tras marcar una lección o aprobar un quiz.

/** Columna para certificados subidos a mano por un admin (ver certificado_subir_manual()). */
function certificados_asegurar_esquema_archivo_externo(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;

    $columna = $conn->query("SHOW COLUMNS FROM certificados LIKE 'archivo_externo'");
    if (!$columna || $columna->num_rows === 0) {
        $conn->query(
            "ALTER TABLE certificados
             ADD COLUMN archivo_externo VARCHAR(255) DEFAULT NULL AFTER nombre_certificado"
        );
    }
    $listo = true;
}

/**
 * Da de alta un certificado/reconocimiento de un curso o evento que el
 * usuario tomó antes de que existiera la plataforma — el admin ya tiene el
 * PDF/imagen real y solo lo sube, sin pasar por la plantilla generada.
 * $tipo es 'curso' o 'evento'; $contenidoId es el curso_id o evento_id ya
 * existente en la plataforma. Lanza RuntimeException si ya existe un
 * certificado de ese usuario para ese curso/evento (misma unicidad que la
 * emisión automática).
 */
function certificado_subir_manual(mysqli $conn, int $usuarioId, string $tipo, int $contenidoId, string $rutaArchivo): int
{
    certificados_asegurar_esquema_archivo_externo($conn);

    $columna = $tipo === 'evento' ? 'evento_id' : 'curso_id';
    $stmt = $conn->prepare("SELECT id FROM certificados WHERE usuario_id = ? AND {$columna} = ? LIMIT 1");
    $stmt->bind_param('ii', $usuarioId, $contenidoId);
    $stmt->execute();
    if ($stmt->get_result()->fetch_assoc()) {
        $stmt->close();
        throw new RuntimeException('Este usuario ya tiene un certificado para ese curso/evento.');
    }
    $stmt->close();

    $codigo = strtoupper(bin2hex(random_bytes(6)));
    $stmt = $conn->prepare(
        "INSERT INTO certificados (usuario_id, {$columna}, tipo, codigo, archivo_externo) VALUES (?, ?, ?, ?, ?)"
    );
    $stmt->bind_param('iisss', $usuarioId, $contenidoId, $tipo, $codigo, $rutaArchivo);
    $stmt->execute();
    $id = $stmt->insert_id;
    $stmt->close();

    return $id;
}

/**
 * Configuración por curso para evitar que un curso todavía incompleto (por
 * ejemplo, una preventa con entregas progresivas) emita certificados solo
 * porque el alumno terminó todo lo publicado hasta ese momento.
 */
function certificados_asegurar_configuracion(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;

    $columnaModo = $conn->query("SHOW COLUMNS FROM cursos LIKE 'certificado_modo'");
    if (!$columnaModo || $columnaModo->num_rows === 0) {
        $conn->query(
            "ALTER TABLE cursos
             ADD COLUMN certificado_modo ENUM('automatico','pausado','fecha')
             NOT NULL DEFAULT 'pausado' AFTER mostrar_codigo_promocion"
        );
    } else {
        $definicionModo = $columnaModo->fetch_assoc();
        // Solo cambia el valor por defecto para cursos futuros; no altera el
        // estado elegido en ningún curso que ya exista.
        if (($definicionModo['Default'] ?? null) !== 'pausado') {
            $conn->query(
                "ALTER TABLE cursos
                 MODIFY COLUMN certificado_modo ENUM('automatico','pausado','fecha')
                 NOT NULL DEFAULT 'pausado'"
            );
        }
    }
    $columnaFecha = $conn->query("SHOW COLUMNS FROM cursos LIKE 'certificado_fecha'");
    if (!$columnaFecha || $columnaFecha->num_rows === 0) {
        $conn->query(
            "ALTER TABLE cursos
             ADD COLUMN certificado_fecha DATETIME NULL AFTER certificado_modo"
        );
    }
    $listo = true;
}

/**
 * Devuelve el estado público de la emisión. La comparación de fecha se hace
 * en MySQL para respetar exactamente la zona horaria activa de la plataforma.
 */
function certificado_configuracion_curso(int $cursoId): ?array
{
    global $conn;
    certificados_asegurar_configuracion($conn);
    $stmt = $conn->prepare(
        'SELECT titulo, certificado_modo, certificado_fecha,
                (certificado_fecha IS NOT NULL AND certificado_fecha <= NOW()) AS fecha_cumplida
         FROM cursos WHERE id = ? LIMIT 1'
    );
    $stmt->bind_param('i', $cursoId);
    $stmt->execute();
    $curso = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
    return $curso;
}

function certificado_emision_habilitada(array $curso): bool
{
    $modo = (string) ($curso['certificado_modo'] ?? 'automatico');
    return $modo === 'automatico' || ($modo === 'fecha' && (int) ($curso['fecha_cumplida'] ?? 0) === 1);
}

function verificar_y_emitir_certificado(int $usuarioPerfilId, int $cursoId): bool
{
    global $conn;

    $curso = certificado_configuracion_curso($cursoId);
    if (!$curso || !certificado_emision_habilitada($curso)) {
        return false;
    }

    $stmt = $conn->prepare('SELECT COUNT(*) AS total FROM lecciones WHERE curso_id = ?');
    $stmt->bind_param('i', $cursoId);
    $stmt->execute();
    $total = (int) $stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

    if ($total === 0) {
        return false;
    }

    $stmt = $conn->prepare(
        "SELECT COUNT(DISTINCT leccion_id) AS completadas FROM progreso
         WHERE usuario_id = ? AND curso_id = ? AND completado = 1"
    );
    $stmt->bind_param('ii', $usuarioPerfilId, $cursoId);
    $stmt->execute();
    $completadas = (int) $stmt->get_result()->fetch_assoc()['completadas'];
    $stmt->close();

    if ($completadas < $total) {
        return false;
    }

    $stmt = $conn->prepare('SELECT id FROM certificados WHERE usuario_id = ? AND curso_id = ? LIMIT 1');
    $stmt->bind_param('ii', $usuarioPerfilId, $cursoId);
    $stmt->execute();
    if ($stmt->get_result()->fetch_assoc()) {
        $stmt->close();
        return false;
    }
    $stmt->close();

    $codigo = strtoupper(bin2hex(random_bytes(6)));
    $stmt = $conn->prepare('INSERT INTO certificados (usuario_id, curso_id, codigo) VALUES (?, ?, ?)');
    $stmt->bind_param('iis', $usuarioPerfilId, $cursoId, $codigo);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare(
        'SELECT u.email_cache AS email FROM usuarios_perfil u WHERE u.id = ?'
    );
    $stmt->bind_param('i', $usuarioPerfilId);
    $stmt->execute();
    $info = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($info && $info['email']) {
        require_once __DIR__ . '/mailer.php';
        enviar_email_finalizacion(
            $usuarioPerfilId,
            $info['email'],
            $curso['titulo'],
            SITE_URL . '/certificado.php?codigo=' . urlencode($codigo)
        );
    }
    return true;
}

/** Emite los certificados pendientes de un curso al habilitarlo el admin. */
function emitir_certificados_pendientes_curso(int $cursoId): int
{
    global $conn;
    $curso = certificado_configuracion_curso($cursoId);
    if (!$curso || !certificado_emision_habilitada($curso)) return 0;

    $stmt = $conn->prepare(
        'SELECT p.usuario_id
         FROM progreso p
         WHERE p.curso_id = ? AND p.completado = 1
         GROUP BY p.usuario_id
         HAVING COUNT(DISTINCT p.leccion_id) >=
                (SELECT COUNT(*) FROM lecciones WHERE curso_id = ?)'
    );
    $stmt->bind_param('ii', $cursoId, $cursoId);
    $stmt->execute();
    $usuarios = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'usuario_id'));
    $stmt->close();

    $emitidos = 0;
    foreach ($usuarios as $usuarioId) {
        if (verificar_y_emitir_certificado($usuarioId, $cursoId)) $emitidos++;
    }
    return $emitidos;
}

/** Revisa fechas programadas cuando el alumno abre su área de cursos. */
function emitir_certificados_pendientes_usuario(int $usuarioPerfilId): int
{
    global $conn;
    certificados_asegurar_configuracion($conn);
    $stmt = $conn->prepare('SELECT DISTINCT curso_id FROM progreso WHERE usuario_id = ? AND curso_id IS NOT NULL');
    $stmt->bind_param('i', $usuarioPerfilId);
    $stmt->execute();
    $cursos = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'curso_id'));
    $stmt->close();

    $emitidos = 0;
    foreach ($cursos as $cursoId) {
        if (verificar_y_emitir_certificado($usuarioPerfilId, $cursoId)) $emitidos++;
    }
    return $emitidos;
}

/**
 * Reconocimiento por asistencia a un evento (no hay "lecciones" que completar
 * aquí: el criterio es simplemente que el admin haya marcado la asistencia,
 * ver panel/admin/evento_inscritos.php). Mismo patrón idempotente que los
 * certificados de curso.
 */
function verificar_y_emitir_reconocimiento_evento(int $usuarioPerfilId, int $eventoId): void
{
    global $conn;

    $stmt = $conn->prepare('SELECT id FROM certificados WHERE usuario_id = ? AND evento_id = ? LIMIT 1');
    $stmt->bind_param('ii', $usuarioPerfilId, $eventoId);
    $stmt->execute();
    if ($stmt->get_result()->fetch_assoc()) {
        $stmt->close();
        return;
    }
    $stmt->close();

    $codigo = strtoupper(bin2hex(random_bytes(6)));
    $stmt = $conn->prepare("INSERT INTO certificados (usuario_id, evento_id, tipo, codigo) VALUES (?, ?, 'evento', ?)");
    $stmt->bind_param('iis', $usuarioPerfilId, $eventoId, $codigo);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare(
        'SELECT u.email_cache AS email, e.titulo FROM usuarios_perfil u, eventos e
         WHERE u.id = ? AND e.id = ?'
    );
    $stmt->bind_param('ii', $usuarioPerfilId, $eventoId);
    $stmt->execute();
    $info = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($info && $info['email']) {
        require_once __DIR__ . '/mailer.php';
        enviar_email_finalizacion(
            $usuarioPerfilId,
            $info['email'],
            $info['titulo'],
            SITE_URL . '/certificado.php?codigo=' . urlencode($codigo)
        );
    }
}

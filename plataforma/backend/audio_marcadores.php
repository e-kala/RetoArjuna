<?php

/**
 * Marcadores temporales de audio. Los publicos pertenecen a un admin y se
 * comparten con todos los usuarios que pueden abrir el audio; los personales
 * solo se consultan para su propietario.
 */
function audio_marcadores_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;

    $existe = $conn->query("SHOW TABLES LIKE 'audio_marcadores'");
    if ($existe && $existe->num_rows > 0) {
        $listo = true;
        return;
    }

    $conn->query(
        "CREATE TABLE IF NOT EXISTS audio_marcadores (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            audio_id INT UNSIGNED NOT NULL,
            usuario_id INT UNSIGNED NOT NULL,
            alcance ENUM('publico','personal') NOT NULL DEFAULT 'personal',
            posicion_seg INT UNSIGNED NOT NULL DEFAULT 0,
            titulo VARCHAR(120) NOT NULL,
            nota TEXT DEFAULT NULL,
            activo TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_audio_marcadores_audio (audio_id,alcance,activo,posicion_seg),
            KEY idx_audio_marcadores_usuario (usuario_id,audio_id),
            CONSTRAINT fk_audio_marcadores_audio FOREIGN KEY (audio_id) REFERENCES leccion_audios (id) ON DELETE CASCADE,
            CONSTRAINT fk_audio_marcadores_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $listo = true;
}

function audio_marcador_formatear_fila(array $fila, ?int $usuarioId, bool $esAdmin): array
{
    $esPropio = $usuarioId !== null && (int) $fila['usuario_id'] === $usuarioId;
    $esPublico = $fila['alcance'] === 'publico';
    return [
        'id' => (int) $fila['id'],
        'audio_id' => (int) $fila['audio_id'],
        'alcance' => $fila['alcance'],
        'posicion_seg' => (int) $fila['posicion_seg'],
        'titulo' => (string) $fila['titulo'],
        'nota' => (string) ($fila['nota'] ?? ''),
        'activo' => (int) $fila['activo'] === 1,
        'editable' => $esPublico ? $esAdmin : $esPropio,
        'puede_toggle' => $esPublico && $esAdmin,
    ];
}

function audio_marcadores_de_audio(mysqli $conn, int $audioId, ?int $usuarioId, bool $esAdmin): array
{
    audio_marcadores_asegurar_esquema($conn);
    $usuarioConsulta = $usuarioId ?? 0;
    $admin = $esAdmin ? 1 : 0;
    $stmt = $conn->prepare(
        "SELECT id,audio_id,usuario_id,alcance,posicion_seg,titulo,nota,activo
         FROM audio_marcadores
         WHERE audio_id = ?
           AND ((alcance = 'publico' AND (activo = 1 OR ? = 1))
                OR (alcance = 'personal' AND usuario_id = ?))
         ORDER BY posicion_seg, id"
    );
    $stmt->bind_param('iii', $audioId, $admin, $usuarioConsulta);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return array_map(
        static fn(array $fila): array => audio_marcador_formatear_fila($fila, $usuarioId, $esAdmin),
        $filas
    );
}

function audio_marcadores_de_leccion(mysqli $conn, int $leccionId, ?int $usuarioId, bool $esAdmin): array
{
    audio_marcadores_asegurar_esquema($conn);
    $usuarioConsulta = $usuarioId ?? 0;
    $admin = $esAdmin ? 1 : 0;
    $stmt = $conn->prepare(
        "SELECT m.id,m.audio_id,m.usuario_id,m.alcance,m.posicion_seg,m.titulo,m.nota,m.activo
         FROM audio_marcadores m
         JOIN leccion_audios a ON a.id = m.audio_id
         WHERE a.leccion_id = ?
           AND ((m.alcance = 'publico' AND (m.activo = 1 OR ? = 1))
                OR (m.alcance = 'personal' AND m.usuario_id = ?))
         ORDER BY m.audio_id, m.posicion_seg, m.id"
    );
    $stmt->bind_param('iii', $leccionId, $admin, $usuarioConsulta);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $resultado = [];
    foreach ($filas as $fila) {
        $audioId = (int) $fila['audio_id'];
        $resultado[$audioId][] = audio_marcador_formatear_fila($fila, $usuarioId, $esAdmin);
    }
    return $resultado;
}

/** Devuelve el audio y valida que la cuenta pueda consumirlo. */
function audio_marcadores_audio_permitido(mysqli $conn, int $audioId, array $usuario): ?array
{
    $stmt = $conn->prepare(
        'SELECT a.id,a.leccion_id,l.curso_id,l.evento_id,l.vista_previa,l.estado_publicacion
         FROM leccion_audios a
         JOIN lecciones l ON l.id = a.leccion_id
         WHERE a.id = ? LIMIT 1'
    );
    $stmt->bind_param('i', $audioId);
    $stmt->execute();
    $audio = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$audio) return null;
    if (($usuario['rol'] ?? '') === 'admin') return $audio;
    if ($audio['estado_publicacion'] !== 'publicado') return null;
    if ((int) $audio['vista_previa'] === 1) return $audio;

    $tieneAcceso = $audio['curso_id'] !== null
        ? usuario_tiene_acceso_curso((int) $usuario['id'], (int) $audio['curso_id'])
        : usuario_esta_inscrito_evento((int) $usuario['id'], (int) $audio['evento_id']);
    return $tieneAcceso ? $audio : null;
}

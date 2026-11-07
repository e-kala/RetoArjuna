<?php

/**
 * Posición de reproducción por usuario y por audio. Una lección puede tener
 * varios audios, por lo que `progreso.tiempo_visto_seg` no basta para retomar
 * el reproductor exacto.
 */
function audio_progreso_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;

    $existe = $conn->query("SHOW TABLES LIKE 'audio_progreso'");
    if ($existe && $existe->num_rows > 0) {
        $listo = true;
        return;
    }

    $conn->query(
        "CREATE TABLE IF NOT EXISTS audio_progreso (
            usuario_id int(10) unsigned NOT NULL,
            audio_id int(10) unsigned NOT NULL,
            posicion_seg int(10) unsigned NOT NULL DEFAULT 0,
            duracion_seg int(10) unsigned NOT NULL DEFAULT 0,
            finalizado tinyint(1) NOT NULL DEFAULT 0,
            updated_at timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
            created_at timestamp NOT NULL DEFAULT current_timestamp(),
            PRIMARY KEY (usuario_id,audio_id),
            KEY idx_audio_progreso_audio (audio_id),
            KEY idx_audio_progreso_actualizado (usuario_id,updated_at),
            CONSTRAINT fk_audio_progreso_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil (id) ON DELETE CASCADE,
            CONSTRAINT fk_audio_progreso_audio FOREIGN KEY (audio_id) REFERENCES leccion_audios (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $listo = true;
}

function audio_progreso_de_leccion(mysqli $conn, int $usuarioId, int $leccionId): array
{
    audio_progreso_asegurar_esquema($conn);
    $stmt = $conn->prepare(
        'SELECT ap.audio_id, ap.posicion_seg, ap.duracion_seg, ap.finalizado
         FROM audio_progreso ap
         JOIN leccion_audios a ON a.id = ap.audio_id
         WHERE ap.usuario_id = ? AND a.leccion_id = ?'
    );
    $stmt->bind_param('ii', $usuarioId, $leccionId);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $resultado = [];
    foreach ($filas as $fila) {
        $resultado[(int) $fila['audio_id']] = [
            'posicion_seg' => (int) $fila['posicion_seg'],
            'duracion_seg' => (int) $fila['duracion_seg'],
            'finalizado' => (int) $fila['finalizado'] === 1,
        ];
    }
    return $resultado;
}

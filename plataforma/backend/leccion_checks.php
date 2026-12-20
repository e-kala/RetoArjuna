<?php

/**
 * Colapsables con check («Ya lo revisé») dentro del contenido de una lección.
 * Cada colapsable lleva un data-pf-check estable que genera el editor
 * (assets/pf_editor.js, crearNodoColapsable) y aquí se guarda, por usuario,
 * cuáles marcó. Si el admin borra el colapsable, su marca queda huérfana y
 * simplemente deja de mostrarse.
 */
function leccion_checks_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    $conn->query(
        "CREATE TABLE IF NOT EXISTS leccion_checks (
            usuario_id int(10) unsigned NOT NULL,
            leccion_id int(10) unsigned NOT NULL,
            check_id varchar(40) NOT NULL,
            created_at timestamp NOT NULL DEFAULT current_timestamp(),
            PRIMARY KEY (usuario_id,leccion_id,check_id),
            KEY idx_leccion_checks_leccion (leccion_id),
            CONSTRAINT fk_leccion_checks_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil (id) ON DELETE CASCADE,
            CONSTRAINT fk_leccion_checks_leccion FOREIGN KEY (leccion_id) REFERENCES lecciones (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $listo = true;
}

function leccion_check_id_valido(string $checkId): bool
{
    return (bool) preg_match('~^[a-z0-9]{4,40}$~', $checkId);
}

/** IDs de colapsables que el usuario ya marcó en esta lección. */
function leccion_checks_de(mysqli $conn, int $usuarioId, int $leccionId): array
{
    leccion_checks_asegurar_esquema($conn);
    $stmt = $conn->prepare('SELECT check_id FROM leccion_checks WHERE usuario_id = ? AND leccion_id = ?');
    $stmt->bind_param('ii', $usuarioId, $leccionId);
    $stmt->execute();
    $ids = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'check_id');
    $stmt->close();
    return $ids;
}

function leccion_check_guardar(mysqli $conn, int $usuarioId, int $leccionId, string $checkId, bool $marcado): void
{
    leccion_checks_asegurar_esquema($conn);
    $stmt = $marcado
        ? $conn->prepare('INSERT IGNORE INTO leccion_checks (usuario_id, leccion_id, check_id) VALUES (?, ?, ?)')
        : $conn->prepare('DELETE FROM leccion_checks WHERE usuario_id = ? AND leccion_id = ? AND check_id = ?');
    $stmt->bind_param('iis', $usuarioId, $leccionId, $checkId);
    $stmt->execute();
    $stmt->close();
}

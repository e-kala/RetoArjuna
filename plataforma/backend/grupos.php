<?php

/** Grupos de usuarios con acceso compartido a cursos/eventos específicos, vía invitación por enlace. */
function grupos_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;

    $conn->query(
        "CREATE TABLE IF NOT EXISTS grupos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            nombre VARCHAR(150) NOT NULL,
            descripcion TEXT NULL,
            token_invitacion VARCHAR(40) NOT NULL,
            activo TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_grupos_token (token_invitacion)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $conn->query(
        "CREATE TABLE IF NOT EXISTS grupo_usuarios (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            grupo_id INT UNSIGNED NOT NULL,
            usuario_id INT UNSIGNED NOT NULL,
            agregado_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_grupo_usuario (grupo_id, usuario_id),
            KEY idx_gu_usuario (usuario_id),
            CONSTRAINT fk_gu_grupo FOREIGN KEY (grupo_id) REFERENCES grupos(id) ON DELETE CASCADE,
            CONSTRAINT fk_gu_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $conn->query(
        "CREATE TABLE IF NOT EXISTS grupo_acceso_contenido (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            grupo_id INT UNSIGNED NOT NULL,
            tipo_contenido ENUM('curso','evento') NOT NULL,
            contenido_id INT UNSIGNED NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_gac (grupo_id, tipo_contenido, contenido_id),
            KEY idx_gac_contenido (tipo_contenido, contenido_id),
            CONSTRAINT fk_gac_grupo FOREIGN KEY (grupo_id) REFERENCES grupos(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $listo = true;
}

function grupo_generar_token(): string
{
    return bin2hex(random_bytes(16));
}

/** true si algún grupo activo del que el usuario es miembro da acceso a este curso/evento. */
function usuario_tiene_acceso_por_grupo(mysqli $conn, int $usuarioId, string $tipo, int $contenidoId): bool
{
    grupos_asegurar_esquema($conn);
    $stmt = $conn->prepare(
        "SELECT 1 FROM grupo_usuarios gu
         JOIN grupos g ON g.id = gu.grupo_id AND g.activo = 1
         JOIN grupo_acceso_contenido gac ON gac.grupo_id = g.id
         WHERE gu.usuario_id = ? AND gac.tipo_contenido = ? AND gac.contenido_id = ?
         LIMIT 1"
    );
    $stmt->bind_param('isi', $usuarioId, $tipo, $contenidoId);
    $stmt->execute();
    $tiene = (bool) $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $tiene;
}

function grupos_listar(mysqli $conn): array
{
    grupos_asegurar_esquema($conn);
    return $conn->query(
        "SELECT g.*, COUNT(DISTINCT gu.id) total_miembros, COUNT(DISTINCT gac.id) total_contenidos
         FROM grupos g
         LEFT JOIN grupo_usuarios gu ON gu.grupo_id = g.id
         LEFT JOIN grupo_acceso_contenido gac ON gac.grupo_id = g.id
         GROUP BY g.id ORDER BY g.nombre"
    )->fetch_all(MYSQLI_ASSOC);
}

function grupo_obtener(mysqli $conn, int $grupoId): ?array
{
    grupos_asegurar_esquema($conn);
    $stmt = $conn->prepare('SELECT * FROM grupos WHERE id=?');
    $stmt->bind_param('i', $grupoId);
    $stmt->execute();
    $grupo = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
    return $grupo;
}

function grupo_obtener_por_token(mysqli $conn, string $token): ?array
{
    grupos_asegurar_esquema($conn);
    $stmt = $conn->prepare('SELECT * FROM grupos WHERE token_invitacion=? AND activo=1');
    $stmt->bind_param('s', $token);
    $stmt->execute();
    $grupo = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
    return $grupo;
}

function grupo_contenidos(mysqli $conn, int $grupoId): array
{
    grupos_asegurar_esquema($conn);
    $stmt = $conn->prepare('SELECT tipo_contenido, contenido_id FROM grupo_acceso_contenido WHERE grupo_id=?');
    $stmt->bind_param('i', $grupoId);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $filas;
}

function grupo_miembros(mysqli $conn, int $grupoId): array
{
    grupos_asegurar_esquema($conn);
    $stmt = $conn->prepare(
        "SELECT up.id, up.username_cache AS username, up.email_cache AS email, gu.agregado_at
         FROM grupo_usuarios gu JOIN usuarios_perfil up ON up.id = gu.usuario_id
         WHERE gu.grupo_id = ? ORDER BY gu.agregado_at DESC"
    );
    $stmt->bind_param('i', $grupoId);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $filas;
}

/** Crea o actualiza un grupo y su lista de contenidos con acceso (reemplazo completo, igual que ruta_aprendizaje_items). */
function grupo_guardar(mysqli $conn, int $grupoId, string $nombre, string $descripcion, bool $activo, array $contenidos): int
{
    grupos_asegurar_esquema($conn);
    $conn->begin_transaction();
    try {
        if ($grupoId) {
            $stmt = $conn->prepare('UPDATE grupos SET nombre=?, descripcion=?, activo=? WHERE id=?');
            $stmt->bind_param('ssii', $nombre, $descripcion, $activo, $grupoId);
            $stmt->execute();
            $stmt->close();
        } else {
            $token = grupo_generar_token();
            $stmt = $conn->prepare('INSERT INTO grupos(nombre, descripcion, token_invitacion, activo) VALUES(?,?,?,?)');
            $activoInt = (int) $activo;
            $stmt->bind_param('sssi', $nombre, $descripcion, $token, $activoInt);
            $stmt->execute();
            $grupoId = $stmt->insert_id;
            $stmt->close();
        }

        $stmt = $conn->prepare('DELETE FROM grupo_acceso_contenido WHERE grupo_id=?');
        $stmt->bind_param('i', $grupoId);
        $stmt->execute();
        $stmt->close();

        if ($contenidos) {
            $stmt = $conn->prepare('INSERT INTO grupo_acceso_contenido(grupo_id, tipo_contenido, contenido_id) VALUES(?,?,?)');
            foreach ($contenidos as $c) {
                $tipo = $c['tipo'] ?? '';
                $cid = (int) ($c['id'] ?? 0);
                if (!in_array($tipo, ['curso', 'evento'], true) || $cid < 1) continue;
                $stmt->bind_param('isi', $grupoId, $tipo, $cid);
                $stmt->execute();
            }
            $stmt->close();
        }

        $conn->commit();
        return $grupoId;
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

function grupo_regenerar_token(mysqli $conn, int $grupoId): string
{
    grupos_asegurar_esquema($conn);
    $token = grupo_generar_token();
    $stmt = $conn->prepare('UPDATE grupos SET token_invitacion=? WHERE id=?');
    $stmt->bind_param('si', $token, $grupoId);
    $stmt->execute();
    $stmt->close();
    return $token;
}

function grupo_eliminar(mysqli $conn, int $grupoId): void
{
    grupos_asegurar_esquema($conn);
    $stmt = $conn->prepare('DELETE FROM grupos WHERE id=?');
    $stmt->bind_param('i', $grupoId);
    $stmt->execute();
    $stmt->close();
}

function grupo_quitar_miembro(mysqli $conn, int $grupoId, int $usuarioId): void
{
    grupos_asegurar_esquema($conn);
    $stmt = $conn->prepare('DELETE FROM grupo_usuarios WHERE grupo_id=? AND usuario_id=?');
    $stmt->bind_param('ii', $grupoId, $usuarioId);
    $stmt->execute();
    $stmt->close();
}

/** Añade un usuario por email (debe existir la cuenta). Devuelve false si no se encontró el email. */
function grupo_agregar_miembro_por_email(mysqli $conn, int $grupoId, string $email): bool
{
    grupos_asegurar_esquema($conn);
    $stmt = $conn->prepare('SELECT id FROM usuarios_perfil WHERE email_cache=?');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$fila) return false;

    grupo_agregar_miembro($conn, $grupoId, (int) $fila['id']);
    return true;
}

function grupo_agregar_miembro(mysqli $conn, int $grupoId, int $usuarioId): void
{
    grupos_asegurar_esquema($conn);
    $stmt = $conn->prepare('INSERT IGNORE INTO grupo_usuarios(grupo_id, usuario_id) VALUES(?,?)');
    $stmt->bind_param('ii', $grupoId, $usuarioId);
    $stmt->execute();
    $stmt->close();
}

function usuario_pertenece_grupo(mysqli $conn, int $grupoId, int $usuarioId): bool
{
    grupos_asegurar_esquema($conn);
    $stmt = $conn->prepare('SELECT 1 FROM grupo_usuarios WHERE grupo_id=? AND usuario_id=? LIMIT 1');
    $stmt->bind_param('ii', $grupoId, $usuarioId);
    $stmt->execute();
    $existe = (bool) $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $existe;
}

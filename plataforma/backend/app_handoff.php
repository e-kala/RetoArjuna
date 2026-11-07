<?php

/** Puente de sesión de un solo uso: navegador externo -> app Android. */

function app_handoff_asegurar_esquema(): void
{
    static $listo = false;
    global $conn;
    if ($listo) return;
    $conn->query(
        "CREATE TABLE IF NOT EXISTS app_session_handoffs (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            usuario_id INT UNSIGNED NOT NULL,
            token_hash CHAR(64) NOT NULL,
            expira_at DATETIME NOT NULL,
            usado_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_app_handoff_hash (token_hash),
            KEY idx_app_handoff_expira (expira_at),
            CONSTRAINT fk_app_handoff_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $listo = true;
}

function app_handoff_crear(int $usuarioId): string
{
    global $conn;
    app_handoff_asegurar_esquema();
    $conn->query('DELETE FROM app_session_handoffs WHERE expira_at < NOW() OR usado_at IS NOT NULL');
    $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $hash = hash('sha256', $token);
    $stmt = $conn->prepare('INSERT INTO app_session_handoffs(usuario_id,token_hash,expira_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 5 MINUTE))');
    $stmt->bind_param('is', $usuarioId, $hash);
    $stmt->execute();
    $stmt->close();
    return $token;
}

function app_handoff_consumir(string $token): ?int
{
    global $conn;
    if (!preg_match('/^[A-Za-z0-9_-]{40,60}$/', $token)) return null;
    app_handoff_asegurar_esquema();
    $hash = hash('sha256', $token);
    $conn->begin_transaction();
    $stmt = $conn->prepare('SELECT id,usuario_id FROM app_session_handoffs WHERE token_hash=? AND usado_at IS NULL AND expira_at>=NOW() FOR UPDATE');
    $stmt->bind_param('s', $hash);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$fila) {
        $conn->rollback();
        return null;
    }
    $id = (int) $fila['id'];
    $stmt = $conn->prepare('UPDATE app_session_handoffs SET usado_at=NOW() WHERE id=? AND usado_at IS NULL');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $ok = $stmt->affected_rows === 1;
    $stmt->close();
    if (!$ok) {
        $conn->rollback();
        return null;
    }
    $conn->commit();
    return (int) $fila['usuario_id'];
}

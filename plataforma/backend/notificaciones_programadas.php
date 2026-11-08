<?php

/** Notificaciones manuales de admin con audiencia/canal/fecha configurables, enviadas por un disparador aparte (sin cron de sistema todavía, ver backend/cron_notificaciones_programadas.php). */
function notificaciones_programadas_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;

    $conn->query(
        "CREATE TABLE IF NOT EXISTS notificaciones_programadas (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            titulo VARCHAR(200) NOT NULL,
            mensaje VARCHAR(500) NULL,
            enlace VARCHAR(300) NOT NULL DEFAULT '',
            audiencia ENUM('registrados','app','miembros','inscritos') NOT NULL DEFAULT 'registrados',
            evento_id INT UNSIGNED NULL COMMENT 'solo relevante si audiencia=inscritos',
            canal_bandeja TINYINT(1) NOT NULL DEFAULT 1,
            canal_push TINYINT(1) NOT NULL DEFAULT 1,
            canal_whatsapp TINYINT(1) NOT NULL DEFAULT 0,
            enviar_en DATETIME NOT NULL,
            estado ENUM('pendiente','enviada','cancelada','error') NOT NULL DEFAULT 'pendiente',
            total_destinatarios INT UNSIGNED NOT NULL DEFAULT 0,
            error_mensaje VARCHAR(500) NULL,
            creado_por INT UNSIGNED NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            enviada_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY idx_notif_prog_pendientes (estado, enviar_en),
            CONSTRAINT fk_notif_prog_evento FOREIGN KEY (evento_id) REFERENCES eventos(id) ON DELETE SET NULL,
            CONSTRAINT fk_notif_prog_creado_por FOREIGN KEY (creado_por) REFERENCES usuarios_perfil(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $listo = true;
}

function notificaciones_programadas_audiencias(): array
{
    return [
        'registrados' => 'Todos los usuarios registrados',
        'app' => 'Solo usuarios con la app activa',
        'miembros' => 'Solo miembros con membresía activa',
        'inscritos' => 'Solo inscritos en un evento específico',
    ];
}

function notificacion_programada_crear(
    mysqli $conn,
    string $titulo,
    ?string $mensaje,
    string $enlace,
    string $audiencia,
    ?int $eventoId,
    bool $canalBandeja,
    bool $canalPush,
    bool $canalWhatsapp,
    string $enviarEn,
    int $creadoPor
): int {
    notificaciones_programadas_asegurar_esquema($conn);
    if (!in_array($audiencia, array_keys(notificaciones_programadas_audiencias()), true)) {
        $audiencia = 'registrados';
    }
    if ($audiencia !== 'inscritos') $eventoId = null;

    $stmt = $conn->prepare(
        'INSERT INTO notificaciones_programadas
            (titulo, mensaje, enlace, audiencia, evento_id, canal_bandeja, canal_push, canal_whatsapp, enviar_en, creado_por)
         VALUES (?,?,?,?,?,?,?,?,?,?)'
    );
    $canalBandejaInt = (int) $canalBandeja;
    $canalPushInt = (int) $canalPush;
    $canalWhatsappInt = (int) $canalWhatsapp;
    $stmt->bind_param(
        'ssssiiiisi',
        $titulo,
        $mensaje,
        $enlace,
        $audiencia,
        $eventoId,
        $canalBandejaInt,
        $canalPushInt,
        $canalWhatsappInt,
        $enviarEn,
        $creadoPor
    );
    $stmt->execute();
    $id = $stmt->insert_id;
    $stmt->close();
    return $id;
}

function notificaciones_programadas_listar(mysqli $conn, int $limite = 100): array
{
    notificaciones_programadas_asegurar_esquema($conn);
    $stmt = $conn->prepare(
        "SELECT np.*, e.titulo AS evento_titulo, u.username_cache AS creado_por_nombre
         FROM notificaciones_programadas np
         LEFT JOIN eventos e ON e.id = np.evento_id
         LEFT JOIN usuarios_perfil u ON u.id = np.creado_por
         ORDER BY (np.estado = 'pendiente') DESC, np.enviar_en DESC
         LIMIT ?"
    );
    $stmt->bind_param('i', $limite);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $filas;
}

function notificacion_programada_cancelar(mysqli $conn, int $id): void
{
    notificaciones_programadas_asegurar_esquema($conn);
    $stmt = $conn->prepare("UPDATE notificaciones_programadas SET estado='cancelada' WHERE id=? AND estado='pendiente'");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();
}

/**
 * Resuelve los IDs de usuario de una audiencia, sin depender de un evento
 * concreto salvo que la audiencia sea 'inscritos' — generaliza el criterio
 * ya usado en notificacion_difundir_evento_segmentada() (notificaciones.php)
 * para que cualquier notificación manual pueda segmentar igual.
 */
function notificaciones_resolver_audiencia(mysqli $conn, string $audiencia, ?int $eventoId): array
{
    if ($audiencia === 'app') {
        push_asegurar_esquema();
        $select = 'SELECT DISTINCT u.id FROM usuarios_perfil u JOIN push_dispositivos pd ON pd.usuario_id=u.id AND pd.activo=1';
    } elseif ($audiencia === 'miembros') {
        $select = "SELECT DISTINCT u.id FROM usuarios_perfil u JOIN membresia_suscripciones ms ON ms.usuario_id=u.id
                   WHERE (ms.estado='activa' AND (ms.periodo_actual_fin IS NULL OR ms.periodo_actual_fin >= NOW()))
                      OR (ms.estado='gracia' AND ms.periodo_actual_fin >= DATE_SUB(NOW(), INTERVAL 2 DAY))";
    } elseif ($audiencia === 'inscritos' && $eventoId) {
        $select = 'SELECT DISTINCT u.id FROM usuarios_perfil u JOIN evento_inscripciones ei ON ei.usuario_id=u.id
                   WHERE ei.evento_id=' . (int) $eventoId . " AND ei.estado <> 'cancelado'";
    } else {
        $select = 'SELECT id FROM usuarios_perfil';
    }
    return array_map('intval', array_column($conn->query($select)->fetch_all(MYSQLI_ASSOC), 'id'));
}

/**
 * Envía una notificación manual a una audiencia resuelta, respetando los
 * canales elegidos. A diferencia de notificacion_difundir_insertar() (que
 * siempre manda bandeja+push+WhatsApp), aquí cada canal es opcional — por
 * eso no reutiliza notificacion_crear() (que siempre manda push+WhatsApp)
 * sino que inserta la bandeja directo y dispara cada canal por separado.
 */
function notificaciones_enviar_segmentada_con_canales(
    mysqli $conn,
    string $titulo,
    ?string $mensaje,
    string $enlace,
    string $audiencia,
    ?int $eventoId,
    bool $canalBandeja,
    bool $canalPush,
    bool $canalWhatsapp,
    ?int $creadoPor
): int {
    $usuarios = notificaciones_resolver_audiencia($conn, $audiencia, $eventoId);
    if (!$usuarios) return 0;

    $difusionId = null;
    if ($canalBandeja) {
        $stmt = $conn->prepare("INSERT INTO notificaciones_difusiones (tipo, titulo, mensaje, enlace, creado_por) VALUES ('aviso_admin', ?, ?, ?, ?)");
        $stmt->bind_param('sssi', $titulo, $mensaje, $enlace, $creadoPor);
        $stmt->execute();
        $difusionId = $stmt->insert_id;
        $stmt->close();

        $stmt = $conn->prepare(
            "INSERT INTO notificaciones (usuario_id, tipo, titulo, mensaje, enlace, actor_usuario_id, difusion_id, leida, created_at)
             VALUES (?, 'aviso_admin', ?, ?, ?, NULL, ?, 0, NOW())"
        );
        foreach ($usuarios as $usuarioId) {
            $stmt->bind_param('isssi', $usuarioId, $titulo, $mensaje, $enlace, $difusionId);
            $stmt->execute();
        }
        $stmt->close();
    }

    if ($canalPush) {
        foreach ($usuarios as $usuarioId) {
            push_enviar_usuario($usuarioId, $titulo, $mensaje, $enlace);
        }
    }

    if ($canalWhatsapp && function_exists('whatsapp_notificar_tipo')) {
        foreach ($usuarios as $usuarioId) {
            whatsapp_notificar_tipo($usuarioId, 'aviso_admin', [$titulo, (string) $mensaje], null);
        }
    }

    $total = count($usuarios);
    if ($difusionId) {
        $stmt = $conn->prepare('UPDATE notificaciones_difusiones SET total_destinatarios=? WHERE id=?');
        $stmt->bind_param('ii', $total, $difusionId);
        $stmt->execute();
        $stmt->close();
    }
    return $total;
}

/**
 * Procesa toda notificación programada cuya fecha ya llegó. Se invoca desde
 * backend/cron_notificaciones_programadas.php (pensado para un cron job de
 * cPanel, ver instrucciones en notificaciones_config.php) y también desde un
 * chequeo barato en cada carga del panel admin, como respaldo mientras el
 * cron real no esté configurado — procesar de más nunca duplica envíos
 * porque cada fila pasa de 'pendiente' a 'enviada' antes de notificar.
 */
function notificaciones_programadas_procesar_pendientes(mysqli $conn): int
{
    notificaciones_programadas_asegurar_esquema($conn);
    $pendientes = $conn->query(
        "SELECT * FROM notificaciones_programadas WHERE estado='pendiente' AND enviar_en <= NOW() ORDER BY enviar_en ASC LIMIT 20"
    )->fetch_all(MYSQLI_ASSOC);

    $procesadas = 0;
    foreach ($pendientes as $prog) {
        // Se marca 'enviada' ANTES de notificar (no después) para que, si
        // dos procesos la toman casi al mismo tiempo, el segundo ya no
        // cumpla el WHERE estado='pendiente' de este UPDATE y no reenvíe.
        $stmt = $conn->prepare("UPDATE notificaciones_programadas SET estado='enviada', enviada_at=NOW() WHERE id=? AND estado='pendiente'");
        $stmt->bind_param('i', $prog['id']);
        $stmt->execute();
        $afectadas = $stmt->affected_rows;
        $stmt->close();
        if ($afectadas < 1) continue; // otro proceso ya la tomó

        try {
            $total = notificaciones_enviar_segmentada_con_canales(
                $conn,
                $prog['titulo'],
                $prog['mensaje'],
                $prog['enlace'],
                $prog['audiencia'],
                $prog['evento_id'] !== null ? (int) $prog['evento_id'] : null,
                (int) $prog['canal_bandeja'] === 1,
                (int) $prog['canal_push'] === 1,
                (int) $prog['canal_whatsapp'] === 1,
                $prog['creado_por'] !== null ? (int) $prog['creado_por'] : null
            );
            $stmt = $conn->prepare('UPDATE notificaciones_programadas SET total_destinatarios=? WHERE id=?');
            $stmt->bind_param('ii', $total, $prog['id']);
            $stmt->execute();
            $stmt->close();
            $procesadas++;
        } catch (Throwable $e) {
            $stmt = $conn->prepare("UPDATE notificaciones_programadas SET estado='error', error_mensaje=? WHERE id=?");
            $mensajeError = mb_strimwidth($e->getMessage(), 0, 500, '…');
            $stmt->bind_param('si', $mensajeError, $prog['id']);
            $stmt->execute();
            $stmt->close();
        }
    }
    return $procesadas;
}

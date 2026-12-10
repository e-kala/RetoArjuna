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
            mensaje VARCHAR(1000) NULL,
            mensaje_correo_html TEXT NULL COMMENT 'contenido propio del canal correo, si distinto del mensaje corto',
            enlace VARCHAR(300) NOT NULL DEFAULT '',
            audiencia VARCHAR(20) NOT NULL DEFAULT 'registrados',
            evento_id INT UNSIGNED NULL COMMENT 'solo relevante si audiencia=inscritos',
            condiciones_json TEXT NULL COMMENT 'solo relevante si audiencia=personalizado',
            canal_bandeja TINYINT(1) NOT NULL DEFAULT 1,
            canal_push TINYINT(1) NOT NULL DEFAULT 1,
            canal_whatsapp TINYINT(1) NOT NULL DEFAULT 0,
            canal_correo TINYINT(1) NOT NULL DEFAULT 0,
            diseno VARCHAR(40) DEFAULT 'clasico',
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

/**
 * Migración en caliente para instalaciones ya existentes (pruebas/producción)
 * con el esquema viejo de antes de la unificación con Campañas de correo:
 * audiencia era ENUM fijo (sin 'personalizado') y faltaban condiciones_json/
 * canal_correo/diseno. Sin esto, la primera notificación con audiencia
 * "Personalizado" o canal correo en un entorno viejo fallaría el INSERT.
 */
/** Largo máximo del mensaje corto (bandeja/push/WhatsApp); WhatsApp corta cerca de 1024. */
const NOTIFICACION_MENSAJE_MAX = 1000;

function notificaciones_unificacion_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    notificaciones_programadas_asegurar_esquema($conn);

    $tipoColumna = $conn->query("SHOW COLUMNS FROM notificaciones_programadas LIKE 'audiencia'")->fetch_assoc();
    if ($tipoColumna && stripos((string) $tipoColumna['Type'], 'enum') === 0) {
        $conn->query("ALTER TABLE notificaciones_programadas MODIFY COLUMN audiencia VARCHAR(20) NOT NULL DEFAULT 'registrados'");
    }
    $conn->query('ALTER TABLE notificaciones_programadas ADD COLUMN IF NOT EXISTS mensaje_correo_html TEXT DEFAULT NULL AFTER mensaje');
    // Mensaje corto de 500 a 1000 caracteres (2026-12-05) — solo si aún es
    // el tamaño viejo, para no correr un ALTER en cada carga.
    foreach (['notificaciones', 'notificaciones_difusiones', 'notificaciones_programadas'] as $tablaMensaje) {
        $col = $conn->query("SHOW COLUMNS FROM {$tablaMensaje} LIKE 'mensaje'")->fetch_assoc();
        if ($col && strtolower((string) $col['Type']) === 'varchar(500)') {
            $conn->query("ALTER TABLE {$tablaMensaje} MODIFY COLUMN mensaje VARCHAR(" . NOTIFICACION_MENSAJE_MAX . ') DEFAULT NULL');
        }
    }
    $conn->query('ALTER TABLE notificaciones_programadas ADD COLUMN IF NOT EXISTS condiciones_json TEXT DEFAULT NULL AFTER evento_id');
    $conn->query('ALTER TABLE notificaciones_programadas ADD COLUMN IF NOT EXISTS canal_correo TINYINT(1) NOT NULL DEFAULT 0 AFTER canal_whatsapp');
    $conn->query("ALTER TABLE notificaciones_programadas ADD COLUMN IF NOT EXISTS diseno VARCHAR(40) DEFAULT 'clasico' AFTER canal_correo");
    $conn->query('ALTER TABLE notificaciones_difusiones ADD COLUMN IF NOT EXISTS canal_correo TINYINT(1) NOT NULL DEFAULT 0 AFTER enlace');
    $listo = true;
}

function notificaciones_programadas_audiencias(): array
{
    // Todas excepto 'prueba' son cuentas reales: activas y sin marca de
    // prueba (ver notificaciones_resolver_audiencia()).
    return [
        'registrados' => 'Todos los usuarios registrados',
        'inactivos' => 'Sin conectarse desde hace un tiempo',
        'app' => 'Solo usuarios con la app activa',
        'miembros' => 'Solo miembros con membresía activa',
        'inscritos' => 'Solo inscritos en un evento específico',
        'personalizado' => 'Personalizado (combinar condiciones)',
        'prueba' => 'Solo cuentas de prueba (para ensayar el aviso)',
    ];
}

/** Audiencias cuyo "a quiénes" se guarda en condiciones_json. */
function notificaciones_audiencia_usa_condiciones(string $audiencia): bool
{
    return in_array($audiencia, ['personalizado', 'inactivos'], true);
}

/**
 * Lee "a quiénes" del POST del formulario (notificacion_difusion_form.php y
 * su contador notificacion_audiencia_contar.php) — un solo lugar, para que
 * lo que se cuenta sea exactamente lo que se envía.
 * Devuelve ['audiencia', 'evento_id', 'condiciones_json', 'error'].
 */
function notificaciones_audiencia_desde_post(array $post): array
{
    $audiencia = (string) ($post['audiencia'] ?? 'registrados');
    if (!array_key_exists($audiencia, notificaciones_programadas_audiencias())) {
        $audiencia = 'registrados';
    }
    $r = ['audiencia' => $audiencia, 'evento_id' => null, 'condiciones_json' => null, 'error' => ''];
    if ($audiencia === 'inscritos') {
        $r['evento_id'] = (int) ($post['evento_id'] ?? 0) ?: null;
        if (!$r['evento_id']) $r['error'] = 'Elige el evento para notificar solo a sus inscritos.';
    } elseif ($audiencia === 'inactivos') {
        // Mismo motor de condiciones que "Personalizado" (inactivo_mas =
        // días desde la última sesión, o desde el registro si nunca entró).
        $dias = max(1, min(3650, (int) ($post['dias_inactivo'] ?? 30)));
        $r['condiciones_json'] = json_encode(['operador_logico' => 'AND', 'condiciones' => [['campo' => 'inactivo_mas', 'valor' => $dias]]]);
    } elseif ($audiencia === 'personalizado') {
        [$condiciones, $operador] = email_condiciones_sanitizar($post);
        if (!$condiciones) {
            $r['error'] = 'Agrega al menos una condición válida para la audiencia personalizada.';
        } else {
            $r['condiciones_json'] = json_encode(['operador_logico' => $operador, 'condiciones' => $condiciones]);
        }
    }
    // «También enviar a administradores»: se guarda junto a las condiciones
    // (sirve con cualquier audiencia; ver notificaciones_resolver_audiencia()).
    $copia = array_values(array_unique(array_filter(array_map('intval', (array) ($post['copia_admins'] ?? [])))));
    if ($copia) {
        $datos = json_decode((string) $r['condiciones_json'], true) ?: [];
        $datos['copia_admins'] = $copia;
        $r['condiciones_json'] = json_encode($datos);
    }
    return $r;
}

/** Cuentas admin activas (para «También enviar a administradores» y la condición «Es este administrador»). */
function notificaciones_admins(mysqli $conn): array
{
    return $conn->query("SELECT id, username_cache, email_cache FROM usuarios_perfil WHERE rol = 'admin' AND activo = 1 ORDER BY username_cache")->fetch_all(MYSQLI_ASSOC);
}

/** Ids de admins elegidos en «También enviar a administradores». */
function notificaciones_copia_admins(?string $condicionesJson): array
{
    $datos = json_decode((string) $condicionesJson, true);
    return array_values(array_filter(array_map('intval', (array) ($datos['copia_admins'] ?? []))));
}

/** Lo que se guarda en condiciones_json: las condiciones solo si la audiencia las usa; la copia a admins, siempre. */
function notificaciones_condiciones_para_guardar(string $audiencia, ?string $condicionesJson): ?string
{
    if (notificaciones_audiencia_usa_condiciones($audiencia)) return $condicionesJson;
    $copia = notificaciones_copia_admins($condicionesJson);
    return $copia ? json_encode(['copia_admins' => $copia]) : null;
}

/** Cuántas personas recibirían el aviso y cuántas de ellas tienen la app. */
function notificaciones_audiencia_contar(mysqli $conn, string $audiencia, ?int $eventoId, ?string $condicionesJson): array
{
    $ids = notificaciones_resolver_audiencia($conn, $audiencia, $eventoId, $condicionesJson);
    $conApp = 0;
    if ($ids) {
        push_asegurar_esquema();
        $lista = implode(',', array_map('intval', $ids));
        $conApp = (int) $conn->query("SELECT COUNT(DISTINCT usuario_id) FROM push_dispositivos WHERE activo = 1 AND usuario_id IN ({$lista})")->fetch_row()[0];
    }
    return ['total' => count($ids), 'app' => $conApp, 'copia_admins' => count(notificaciones_copia_admins($condicionesJson))];
}

/** Texto de la audiencia para el historial de Notificaciones (incluye los días de «inactivos»). */
function notificaciones_audiencia_descripcion(string $audiencia, ?string $condicionesJson): string
{
    $etiquetas = notificaciones_programadas_audiencias();
    if ($audiencia === 'inactivos') {
        $datos = json_decode((string) $condicionesJson, true);
        $dias = (int) ($datos['condiciones'][0]['valor'] ?? 0);
        $texto = $dias > 0 ? "Sin conectarse hace más de {$dias} días" : $etiquetas['inactivos'];
    } else {
        $texto = $etiquetas[$audiencia] ?? $audiencia;
    }
    $copia = count(notificaciones_copia_admins($condicionesJson));
    return $copia ? $texto . ' + copia a ' . $copia . ($copia === 1 ? ' admin' : ' admins') : $texto;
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
    bool $canalCorreo,
    string $diseno,
    ?string $condicionesJson,
    string $enviarEn,
    int $creadoPor,
    ?string $mensajeCorreoHtml = null
): int {
    notificaciones_unificacion_asegurar_esquema($conn);
    if (!in_array($audiencia, array_keys(notificaciones_programadas_audiencias()), true)) {
        $audiencia = 'registrados';
    }
    if ($audiencia !== 'inscritos') $eventoId = null;
    $condicionesJson = notificaciones_condiciones_para_guardar($audiencia, $condicionesJson);
    if (!$canalCorreo) $mensajeCorreoHtml = null;

    $stmt = $conn->prepare(
        'INSERT INTO notificaciones_programadas
            (titulo, mensaje, mensaje_correo_html, enlace, audiencia, evento_id, condiciones_json, canal_bandeja, canal_push, canal_whatsapp, canal_correo, diseno, enviar_en, creado_por)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    $canalBandejaInt = (int) $canalBandeja;
    $canalPushInt = (int) $canalPush;
    $canalWhatsappInt = (int) $canalWhatsapp;
    $canalCorreoInt = (int) $canalCorreo;
    $stmt->bind_param(
        'sssssisiiiissi',
        $titulo,
        $mensaje,
        $mensajeCorreoHtml,
        $enlace,
        $audiencia,
        $eventoId,
        $condicionesJson,
        $canalBandejaInt,
        $canalPushInt,
        $canalWhatsappInt,
        $canalCorreoInt,
        $diseno,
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
 *
 * $condicionesJson solo aplica cuando $audiencia === 'personalizado' —
 * reutiliza el mismo motor de condiciones combinables que Campañas de
 * correo (ver _email_campanas_segmentos.php), para que "a quiénes" sea un
 * único sistema compartido entre notificaciones y correo.
 */
function notificaciones_resolver_audiencia(mysqli $conn, string $audiencia, ?int $eventoId, ?string $condicionesJson = null): array
{
    // 'prueba' es solo para ensayar un aviso; todas las demás audiencias son
    // de cuentas reales: activas y sin marca de prueba (antes "registrados"
    // incluía cuentas desactivadas y de prueba, cuyos correos falsos rebotan).
    // Las cuentas admin son del equipo: reciben aunque estén marcadas como
    // prueba (en producción EKALA y Eka lo están para no contar en métricas).
    $filtroCuenta = $audiencia === 'prueba' ? 'u.activo = 1 AND u.es_prueba = 1' : "u.activo = 1 AND (u.es_prueba = 0 OR u.rol = 'admin')";
    if (notificaciones_audiencia_usa_condiciones($audiencia) && function_exists('email_campana_resolver_sql')) {
        $select = 'SELECT id FROM (' . email_campana_resolver_sql($conn, 'personalizado', $condicionesJson) . ') t';
    } elseif ($audiencia === 'app') {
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
    $sql = "SELECT u.id FROM usuarios_perfil u WHERE {$filtroCuenta} AND u.id IN ({$select})";
    $copia = notificaciones_copia_admins($condicionesJson);
    if ($copia) {
        $sql .= " UNION SELECT u.id FROM usuarios_perfil u WHERE u.rol = 'admin' AND u.activo = 1 AND u.id IN (" . implode(',', $copia) . ')';
    }
    $ids = array_map('intval', array_column($conn->query($sql)->fetch_all(MYSQLI_ASSOC), 'id'));
    sort($ids);
    return $ids;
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
    ?int $creadoPor,
    bool $canalCorreo = false,
    string $diseno = 'clasico',
    ?string $condicionesJson = null,
    ?string $mensajeCorreoHtml = null
): int {
    // El correo usa su propio contenido HTML rico cuando se provee (desde el
    // editor de notificacion_difusion_form.php) — bandeja/push/WhatsApp
    // siguen usando $mensaje (texto corto plano). Si no se pasa HTML propio
    // (ej. un aviso automático de contenido nuevo), el correo cae de vuelta
    // al mismo $mensaje que los demás canales.
    $mensajeCorreoHtml = $mensajeCorreoHtml ?? $mensaje;
    $usuarios = notificaciones_resolver_audiencia($conn, $audiencia, $eventoId, $condicionesJson);
    if (!$usuarios) return 0;

    $difusionId = null;
    if ($canalBandeja) {
        $stmt = $conn->prepare("INSERT INTO notificaciones_difusiones (tipo, titulo, mensaje, enlace, canal_correo, creado_por) VALUES ('aviso_admin', ?, ?, ?, ?, ?)");
        $canalCorreoInt = (int) $canalCorreo;
        $stmt->bind_param('sssii', $titulo, $mensaje, $enlace, $canalCorreoInt, $creadoPor);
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

    if ($canalCorreo && function_exists('enviar_email') && function_exists('email_diseno_plantilla_render')) {
        $placeholders = implode(',', array_fill(0, count($usuarios), '?'));
        $tipos = str_repeat('i', count($usuarios));
        $stmt = $conn->prepare("SELECT id, email_cache FROM usuarios_perfil WHERE id IN ({$placeholders})");
        $stmt->bind_param($tipos, ...$usuarios);
        $stmt->execute();
        $destinatarios = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $urlCompleta = str_starts_with($enlace, 'http') ? $enlace : (defined('SITE_URL') ? SITE_URL . '/' . ltrim($enlace, '/') : $enlace);
        // $mensajeCorreoHtml viene como HTML real del editor (contexto: el
        // propio notificacion_difusion_form.php) cuando se proveyó explícito
        // — se usa tal cual. Si cayó de vuelta a $mensaje (texto plano, sin
        // HTML propio), se escapa y se convierten los saltos de línea.
        $esHtmlPropio = $mensajeCorreoHtml !== $mensaje;
        $cuerpoMensaje = $esHtmlPropio
            ? $mensajeCorreoHtml
            : '<p>' . nl2br(htmlspecialchars((string) $mensajeCorreoHtml, ENT_QUOTES)) . '</p>';
        $cuerpoCorreoBase = $cuerpoMensaje
            . '<p><a href="' . htmlspecialchars($urlCompleta, ENT_QUOTES) . '">Ver en la plataforma</a></p>';
        $htmlCorreo = email_diseno_plantilla_render($diseno, $titulo, $cuerpoCorreoBase);
        foreach ($destinatarios as $dest) {
            if (!$dest['email_cache']) continue;
            enviar_email((int) $dest['id'], $dest['email_cache'], $titulo, $htmlCorreo, 'notificacion_' . ($difusionId ?: 'directa'));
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
    notificaciones_unificacion_asegurar_esquema($conn);
    // Aviso automático de versión nueva de la app Android (una push por dispositivo y versión).
    try {
        require_once __DIR__ . '/app_actualizacion.php';
        app_actualizacion_avisar($conn);
    } catch (Throwable $e) {
        @file_put_contents(RA_ERROR_LOG_FILE, '[' . date('Y-m-d H:i:s') . '] app_actualizacion_avisar: ' . $e->getMessage() . "\n", FILE_APPEND | LOCK_EX); // sin ra_registrar_error: fuerza 500
    }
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
                $prog['creado_por'] !== null ? (int) $prog['creado_por'] : null,
                (int) ($prog['canal_correo'] ?? 0) === 1,
                (string) ($prog['diseno'] ?? 'clasico'),
                $prog['condiciones_json'] ?? null,
                $prog['mensaje_correo_html'] ?? null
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

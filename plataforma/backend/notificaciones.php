<?php
// Sistema de notificaciones unificado para toda la plataforma (no solo el
// foro) — una sola tabla `notificaciones`, un solo punto de creación/lectura.
// Requiere backend/auth.php (conexión, $conn) ya incluido antes.
require_once __DIR__ . '/push.php';

/**
 * href de una notificación. `enlace` llega en dos formatos: relativo a la
 * plataforma ('panel/dashboard.php?…', el original) o ya con ruta completa
 * (BASE_URL . '/panel/…', como lo guardan red, comisiones, roles y pagos).
 * Antes siempre se anteponía BASE_URL y el segundo formato quedaba
 * «/plataforma//plataforma/…» → página 404 (E-261209-AWVG, «Te invitaron a
 * un equipo»). Mismo criterio que push_url_absoluta().
 */
function notificacion_href(?string $enlace): string
{
    $enlace = trim((string) $enlace);
    if ($enlace === '') return BASE_URL . '/panel/dashboard.php?action=notificaciones';
    if (preg_match('~^https?://~i', $enlace) || str_starts_with($enlace, '/')) return $enlace;
    return BASE_URL . '/' . $enlace;
}

/**
 * Crea una notificación individual para un usuario. No hace nada si el
 * destinatario es quien mismo la generó (nadie se notifica a sí mismo —
 * mismo criterio que ya usaba foro_crear_notificacion()).
 *
 * $telefonoWhatsapp (opcional) manda el canal de WhatsApp a ESE número en
 * vez del guardado en usuarios_perfil.telefono — para el caso de
 * pagos.whatsapp_telefono, capturado por el usuario junto a su comprobante
 * de transferencia/ventanilla (ver checkout.php), que puede no coincidir
 * con el de su perfil.
 */
function notificacion_crear(int $usuarioId, string $tipo, string $titulo, ?string $mensaje, string $enlace, ?int $actorUsuarioId = null, ?string $telefonoWhatsapp = null): void
{
    global $conn;
    if ($actorUsuarioId !== null && $usuarioId === $actorUsuarioId) {
        return;
    }
    $stmt = $conn->prepare(
        'INSERT INTO notificaciones (usuario_id, tipo, titulo, mensaje, enlace, actor_usuario_id)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('issssi', $usuarioId, $tipo, $titulo, $mensaje, $enlace, $actorUsuarioId);
    $stmt->execute();
    $stmt->close();

    push_enviar_usuario($usuarioId, $titulo, $mensaje, $enlace);

    // Canal extra opcional (experimental, ver backend/whatsapp.php) — no hace
    // nada salvo que el tipo tenga una plantilla activa configurada en
    // whatsapp_plantillas. {{1}}/{{2}} de la plantilla en Meta deben
    // corresponder a título/mensaje, en ese orden.
    if (function_exists('whatsapp_notificar_tipo')) {
        whatsapp_notificar_tipo($usuarioId, $tipo, [$titulo, (string) $mensaje], $telefonoWhatsapp);
    }
}

/**
 * Notifica a TODOS los usuarios de la plataforma (contenido nuevo: curso,
 * evento, producto, noticia) — solo si ese tipo sigue activo en
 * notificacion_config (panel/admin/notificaciones_config.php). Registra la
 * campaña en notificaciones_difusiones (ver notificacion_difundir_insertar())
 * para que el admin pueda borrarla completa después desde
 * panel/admin/notificaciones_config.php.
 */
function notificacion_difundir(string $tipo, string $titulo, ?string $mensaje, string $enlace): void
{
    global $conn;
    $stmt = $conn->prepare('SELECT activo FROM notificacion_config WHERE tipo = ?');
    $stmt->bind_param('s', $tipo);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$fila || (int) $fila['activo'] !== 1) {
        return;
    }

    notificacion_difundir_insertar($tipo, $titulo, $mensaje, $enlace, null);
}

/**
 * Difusión compuesta a mano por un admin (panel/admin/notificacion_difusion_form.php)
 * — a diferencia de notificacion_difundir(), no depende de notificacion_config
 * (esa tabla solo gobierna los disparadores AUTOMÁTICOS de contenido nuevo;
 * aquí el admin ya decidió explícitamente enviarla al darle clic a "Enviar").
 * Devuelve cuántos usuarios la recibieron, para el mensaje de confirmación.
 */
function notificacion_difundir_personalizada(string $titulo, ?string $mensaje, string $enlace, int $creadoPor): int
{
    return notificacion_difundir_insertar('aviso_admin', $titulo, $mensaje, $enlace, $creadoPor);
}

/**
 * Difusion de un evento a una audiencia concreta. La segmentacion se aplica
 * tanto a la bandeja interna como al push; nunca usa el topic general para
 * miembros, inscritos o usuarios de app.
 */
function notificacion_difundir_evento_segmentada(int $eventoId, string $titulo, ?string $mensaje, string $enlace, string $audiencia): int
{
    global $conn;
    $audiencias = ['registrados', 'app', 'miembros', 'inscritos'];
    if (!in_array($audiencia, $audiencias, true)) $audiencia = 'registrados';

    $stmt = $conn->prepare("SELECT activo FROM notificacion_config WHERE tipo = 'nuevo_evento'");
    $stmt->execute();
    $config = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$config || (int) $config['activo'] !== 1) return 0;

    if ($audiencia === 'registrados') {
        return notificacion_difundir_insertar('nuevo_evento', $titulo, $mensaje, $enlace, null);
    }

    $select = 'SELECT id FROM usuarios_perfil';
    if ($audiencia === 'app') {
        push_asegurar_esquema();
        $select = 'SELECT DISTINCT u.id FROM usuarios_perfil u JOIN push_dispositivos pd ON pd.usuario_id=u.id AND pd.activo=1';
    } elseif ($audiencia === 'miembros') {
        $select = "SELECT DISTINCT u.id FROM usuarios_perfil u JOIN membresia_suscripciones ms ON ms.usuario_id=u.id
                   WHERE (ms.estado='activa' AND (ms.periodo_actual_fin IS NULL OR ms.periodo_actual_fin >= NOW()))
                      OR (ms.estado='gracia' AND ms.periodo_actual_fin >= DATE_SUB(NOW(), INTERVAL 2 DAY))";
    } elseif ($audiencia === 'inscritos') {
        $select = "SELECT DISTINCT u.id FROM usuarios_perfil u JOIN evento_inscripciones ei ON ei.usuario_id=u.id
                   WHERE ei.evento_id=" . (int) $eventoId . " AND ei.estado <> 'cancelado'";
    }
    $usuarios = array_map('intval', array_column($conn->query($select)->fetch_all(MYSQLI_ASSOC), 'id'));
    if (!$usuarios) return 0;

    $stmt = $conn->prepare('INSERT INTO notificaciones_difusiones (tipo, titulo, mensaje, enlace, creado_por) VALUES (\'nuevo_evento\', ?, ?, ?, NULL)');
    $stmt->bind_param('sss', $titulo, $mensaje, $enlace);
    $stmt->execute();
    $difusionId = $stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare(
        "INSERT INTO notificaciones (usuario_id,tipo,titulo,mensaje,enlace,actor_usuario_id,difusion_id,leida,created_at)
         VALUES (?,'nuevo_evento',?,?,?,NULL,?,0,NOW())"
    );
    foreach ($usuarios as $usuarioId) {
        $stmt->bind_param('isssi', $usuarioId, $titulo, $mensaje, $enlace, $difusionId);
        $stmt->execute();
        push_enviar_usuario($usuarioId, $titulo, $mensaje, $enlace);
    }
    $stmt->close();
    $total = count($usuarios);
    $stmt = $conn->prepare('UPDATE notificaciones_difusiones SET total_destinatarios=? WHERE id=?');
    $stmt->bind_param('ii', $total, $difusionId);
    $stmt->execute();
    $stmt->close();
    return $total;
}

/**
 * Compartido por notificacion_difundir() y notificacion_difundir_personalizada():
 * registra la campaña en notificaciones_difusiones y luego un solo
 * INSERT...SELECT hacia `notificaciones` (en vez de un loop en PHP, para no
 * hacer N queries cuando hay muchos usuarios), enlazando cada fila a esa
 * campaña vía difusion_id.
 */
function notificacion_difundir_insertar(string $tipo, string $titulo, ?string $mensaje, string $enlace, ?int $creadoPor): int
{
    global $conn;

    $stmt = $conn->prepare('INSERT INTO notificaciones_difusiones (tipo, titulo, mensaje, enlace, creado_por) VALUES (?, ?, ?, ?, ?)');
    $stmt->bind_param('ssssi', $tipo, $titulo, $mensaje, $enlace, $creadoPor);
    $stmt->execute();
    $difusionId = $stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare(
        "INSERT INTO notificaciones (usuario_id, tipo, titulo, mensaje, enlace, actor_usuario_id, difusion_id, leida, created_at)
         SELECT id, ?, ?, ?, ?, NULL, ?, 0, NOW() FROM usuarios_perfil"
    );
    $stmt->bind_param('ssssi', $tipo, $titulo, $mensaje, $enlace, $difusionId);
    $stmt->execute();
    $totalDestinatarios = $stmt->affected_rows;
    $stmt->close();

    $stmt = $conn->prepare('UPDATE notificaciones_difusiones SET total_destinatarios = ? WHERE id = ?');
    $stmt->bind_param('ii', $totalDestinatarios, $difusionId);
    $stmt->execute();
    $stmt->close();

    push_enviar_general($titulo, $mensaje, $enlace);

    return $totalDestinatarios;
}

/**
 * Avisa a TODOS los admins que hay un pago por transferencia recién subido
 * (comprobante) esperando confirmación — ver backend/pagos/transferencia.php.
 * A diferencia de notificacion_difundir() (que manda a todos los usuarios y
 * depende de notificacion_config), esto es un aviso dirigido a un rol
 * específico: no tiene sentido apagarlo desde notificaciones_config.php
 * (esa pantalla es solo para "contenido nuevo" difundido a todos), así que
 * se inserta directo con un loop sobre los admins — el volumen de admins es
 * chico, no amerita el mecanismo de difusion_id pensado para miles de
 * usuarios.
 *
 * El enlace se guarda SIN BASE_URL (mismo patrón que 'respuesta'/
 * 'nuevo_curso'/etc.) — content/navbar.php ya antepone BASE_URL al pintar
 * la campana, así que agregarlo aquí también duplicaría el path.
 */
function notificar_admins_pago_pendiente(string $tituloItem, ?int $actorUsuarioId = null): void
{
    global $conn;
    $admins = $conn->query("SELECT id FROM usuarios_perfil WHERE rol = 'admin'")->fetch_all(MYSQLI_ASSOC);
    foreach ($admins as $admin) {
        notificacion_crear(
            (int) $admin['id'],
            'pago_pendiente_transferencia',
            'Nuevo comprobante por confirmar',
            'Pago de "' . $tituloItem . '" pendiente de validar.',
            'panel/admin/pagos.php',
            $actorUsuarioId
        );
    }
}

/**
 * Difusiones enviadas (contenido nuevo + avisos personalizados de admin),
 * más recientes primero — panel/admin/notificaciones_config.php.
 */
function notificaciones_difusiones_recientes(int $limite = 50): array
{
    global $conn;
    $stmt = $conn->prepare(
        'SELECT d.*, u.username_cache AS creado_por_username
         FROM notificaciones_difusiones d
         LEFT JOIN usuarios_perfil u ON u.id = d.creado_por
         ORDER BY d.created_at DESC LIMIT ?'
    );
    $stmt->bind_param('i', $limite);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $filas;
}

/**
 * Elimina una difusión completa — borra la campaña y, por ON DELETE CASCADE,
 * todas las notificaciones individuales que generó, quitándola de la
 * bandeja de todos los usuarios a la vez.
 */
function notificacion_difusion_eliminar(int $difusionId): void
{
    global $conn;
    $stmt = $conn->prepare('DELETE FROM notificaciones_difusiones WHERE id = ?');
    $stmt->bind_param('i', $difusionId);
    $stmt->execute();
    $stmt->close();
}

/**
 * Icono de Bootstrap Icons por tipo de notificación — usado tanto en el
 * dropdown de la campana (navbar.php) como en la página completa
 * (panel/content/notificaciones.php), centralizado aquí para no repetir el
 * mismo array en los dos lugares.
 */
function notificacion_icono(string $tipo): string
{
    $iconos = [
        'respuesta' => 'bi-reply-fill',
        'mencion' => 'bi-at',
        'nuevo_curso' => 'bi-book',
        'nuevo_evento' => 'bi-calendar-event',
        'nuevo_producto' => 'bi-shop',
        'nueva_noticia' => 'bi-newspaper',
        'aviso_admin' => 'bi-megaphone-fill',
        'voucher_membresia' => 'bi-cash-coin',
        'pago_confirmado' => 'bi-check-circle-fill',
        'pago_pendiente_transferencia' => 'bi-receipt',
    ];
    return $iconos[$tipo] ?? 'bi-bell';
}

// Duplica foro_tiempo_relativo() (foro/backend/foro_helpers.php) a propósito
// — esta función es genérica de toda la plataforma, no debería depender del
// módulo del foro solo para formatear una fecha.
function notificacion_tiempo_relativo(string $fecha): string
{
    $diff = time() - strtotime($fecha);
    if ($diff < 60) return 'hace un momento';
    if ($diff < 3600) return 'hace ' . floor($diff / 60) . ' min';
    if ($diff < 86400) return 'hace ' . floor($diff / 3600) . ' h';
    if ($diff < 2592000) return 'hace ' . floor($diff / 86400) . ' días';
    return date('d/m/Y', strtotime($fecha));
}

function notificaciones_no_leidas(int $usuarioId): int
{
    global $conn;
    $stmt = $conn->prepare('SELECT COUNT(*) AS n FROM notificaciones WHERE usuario_id = ? AND leida = 0');
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    return (int) ($stmt->get_result()->fetch_assoc()['n'] ?? 0);
}

function notificaciones_recientes(int $usuarioId, int $limite = 50): array
{
    global $conn;
    $stmt = $conn->prepare(
        'SELECT n.*, a.username_cache AS actor_username
         FROM notificaciones n
         LEFT JOIN usuarios_perfil a ON a.id = n.actor_usuario_id
         WHERE n.usuario_id = ?
         ORDER BY n.created_at DESC LIMIT ?'
    );
    $stmt->bind_param('ii', $usuarioId, $limite);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $filas;
}

/**
 * Marca como leída una notificación puntual (scoped al dueño, para que nadie
 * pueda marcar la de otro) o todas las de un usuario si $notificacionId es null.
 */
function notificacion_marcar_leida(int $usuarioId, ?int $notificacionId = null): void
{
    global $conn;
    if ($notificacionId === null) {
        $stmt = $conn->prepare('UPDATE notificaciones SET leida = 1 WHERE usuario_id = ?');
        $stmt->bind_param('i', $usuarioId);
    } else {
        $stmt = $conn->prepare('UPDATE notificaciones SET leida = 1 WHERE id = ? AND usuario_id = ?');
        $stmt->bind_param('ii', $notificacionId, $usuarioId);
    }
    $stmt->execute();
    $stmt->close();
}

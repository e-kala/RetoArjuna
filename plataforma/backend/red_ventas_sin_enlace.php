<?php
/**
 * «Me compraron sin mi enlace» (2026-12-09).
 * Un(a) promotor(a) activo(a) compartió su enlace, pero la persona compró sin
 * él (otro dispositivo, entró directo, borró cookies…). El promotor lo
 * solicita desde Promueve y gana → Ganancias; un admin revisa las compras de
 * esa persona, elige la que corresponde y aprueba: se genera la comisión del
 * promotor (con su cadena, como una venta normal) y, si la persona aún no
 * tiene origen comercial, queda como referida del promotor.
 *
 * Regla del 2026-12-09: si la compra ya generó comisión para cualquier
 * persona, NO se puede asignar (se bloquea siempre; se resuelve a mano).
 * Nadie aprueba una venta a su favor (red3_no_propio).
 * Solo pagos de curso/evento/producto (no membresías ni compras combinadas).
 */

const RED3_VSE_MAX_PENDIENTES = 10;
const RED3_VSE_DIAS_COMPRA = 180; // antigüedad máxima de la compra que se puede asignar

function red3_vse_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    $listo = true;
    $conn->query("CREATE TABLE IF NOT EXISTS comision_ventas_sin_enlace (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        promotor_usuario_id INT UNSIGNED NOT NULL,
        cliente_correo VARCHAR(190) NOT NULL,
        cliente_id INT UNSIGNED NULL,
        articulo VARCHAR(40) NULL,
        fecha_aprox DATE NULL,
        explicacion VARCHAR(1000) NOT NULL,
        estado ENUM('pendiente','aprobada','rechazada') NOT NULL DEFAULT 'pendiente',
        pago_id INT UNSIGNED NULL,
        comision_monto DECIMAL(10,2) NULL,
        respuesta VARCHAR(500) NULL,
        resuelto_por INT UNSIGNED NULL,
        resuelto_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_vse_promotor (promotor_usuario_id),
        KEY idx_vse_estado (estado),
        KEY idx_vse_pago (pago_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** Nombre del artículo «tipo:id» (o null si no existe). */
function red3_vse_articulo_nombre(mysqli $conn, ?string $articulo): ?string
{
    if (!$articulo || !preg_match('/^(curso|evento|producto):(\d+)$/', $articulo, $m)) return null;
    $sql = ['curso' => 'SELECT titulo FROM cursos WHERE id=?', 'evento' => 'SELECT titulo FROM eventos WHERE id=?', 'producto' => 'SELECT nombre FROM productos WHERE id=?'][$m[1]];
    $s = $conn->prepare($sql);
    $id = (int) $m[2];
    $s->bind_param('i', $id);
    $s->execute();
    $n = $s->get_result()->fetch_row()[0] ?? null;
    $s->close();
    return $n !== null ? (string) $n : null;
}

/** Cursos, eventos y productos activos que pagan comisión (para elegir «qué compró»). */
function red3_vse_articulos(mysqli $conn): array
{
    $out = [];
    foreach ($conn->query("SELECT 'evento' t,id,titulo n FROM eventos WHERE activo=1 UNION ALL SELECT 'curso',id,titulo FROM cursos WHERE activo=1 UNION ALL SELECT 'producto',id,nombre FROM productos WHERE activo=1 ORDER BY t='evento' DESC, t='curso' DESC, n") as $f) {
        if (function_exists('comisiones_item_gratuito') && comisiones_item_gratuito($conn, $f['t'], (int) $f['id'])) continue;
        $out[$f['t'] . ':' . (int) $f['id']] = ['Evento', 'Curso', 'Producto'][['evento' => 0, 'curso' => 1, 'producto' => 2][$f['t']]] . ': ' . $f['n'];
    }
    return $out;
}

/** El promotor(a) envía la solicitud. Respuesta genérica: no revela qué compró la persona. */
function red3_vse_solicitar(mysqli $conn, int $usuarioId, array $post): string
{
    red3_vse_esquema($conn);
    $prom = red11_promotor_por_usuario($conn, $usuarioId);
    if (!red3_promotor_activo($prom)) throw new RuntimeException('Solo los promotores activos pueden solicitar ventas.');
    $correo = mb_strtolower(trim((string) ($post['correo'] ?? '')));
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Escribe el correo con el que compró la persona.');
    $explicacion = trim((string) ($post['explicacion'] ?? ''));
    if (mb_strlen($explicacion) < 15) throw new RuntimeException('Cuéntanos cómo le compartiste tu enlace o cómo te contactó (al menos una frase).');
    $explicacion = mb_substr($explicacion, 0, 1000);
    $articulo = trim((string) ($post['articulo'] ?? ''));
    if ($articulo !== '' && red3_vse_articulo_nombre($conn, $articulo) === null) throw new RuntimeException('Elige de la lista qué compró.');
    $articulo = $articulo !== '' ? $articulo : null;
    $fecha = trim((string) ($post['fecha'] ?? ''));
    $fecha = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) && strtotime($fecha) <= time() ? $fecha : null;

    $s = $conn->prepare('SELECT id FROM usuarios_perfil WHERE LOWER(email_cache)=? LIMIT 1');
    $s->bind_param('s', $correo);
    $s->execute();
    $clienteId = ($r = $s->get_result()->fetch_row()) ? (int) $r[0] : null;
    $s->close();
    if ($clienteId === $usuarioId) throw new RuntimeException('Tus propias compras no generan comisión.');

    $s = $conn->prepare("SELECT COUNT(*) total, SUM(cliente_correo=? AND COALESCE(articulo,'')=COALESCE(?,'')) igual FROM comision_ventas_sin_enlace WHERE promotor_usuario_id=? AND estado='pendiente'");
    $s->bind_param('ssi', $correo, $articulo, $usuarioId);
    $s->execute();
    $c = $s->get_result()->fetch_assoc();
    $s->close();
    if ((int) $c['igual'] > 0) throw new RuntimeException('Ya enviaste esta solicitud; está en revisión.');
    if ((int) $c['total'] >= RED3_VSE_MAX_PENDIENTES) throw new RuntimeException('Tienes ' . RED3_VSE_MAX_PENDIENTES . ' solicitudes en revisión. Espera a que se resuelvan para enviar otra.');

    $s = $conn->prepare('INSERT INTO comision_ventas_sin_enlace (promotor_usuario_id, cliente_correo, cliente_id, articulo, fecha_aprox, explicacion) VALUES (?,?,?,?,?,?)');
    $s->bind_param('isisss', $usuarioId, $correo, $clienteId, $articulo, $fecha, $explicacion);
    $s->execute();
    $s->close();
    if (function_exists('notificacion_crear')) {
        $nombre = red_nombre_usuario($conn, $usuarioId);
        foreach ($conn->query("SELECT id FROM usuarios_perfil WHERE rol='admin' AND id<>" . (int) $usuarioId) as $a) {
            notificacion_crear((int) $a['id'], 'aviso_admin', 'Venta sin enlace por revisar', $nombre . ' pide que se le asigne una compra hecha sin su enlace.', BASE_URL . '/panel/admin/comisiones.php?vse=1#ventasSinEnlace');
        }
    }
    return 'Solicitud enviada. El equipo revisará la compra y te avisará por la campanita.';
}

/** Solicitudes del promotor(a), más recientes primero. */
function red3_vse_de_promotor(mysqli $conn, int $usuarioId): array
{
    red3_vse_esquema($conn);
    $s = $conn->prepare('SELECT * FROM comision_ventas_sin_enlace WHERE promotor_usuario_id=? ORDER BY id DESC LIMIT 30');
    $s->bind_param('i', $usuarioId);
    $s->execute();
    $f = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $f;
}

/** Para el admin: pendientes primero, luego las últimas resueltas. */
function red3_vse_lista_admin(mysqli $conn): array
{
    red3_vse_esquema($conn);
    // Si la persona creó su cuenta después de la solicitud, se liga ahora.
    $conn->query("UPDATE comision_ventas_sin_enlace v JOIN usuarios_perfil u ON LOWER(u.email_cache)=v.cliente_correo SET v.cliente_id=u.id WHERE v.cliente_id IS NULL AND v.estado='pendiente'");
    return $conn->query("SELECT v.*, p.username_cache promotor, p.email_cache promotor_correo, c.username_cache cliente, a.username_cache admin
        FROM comision_ventas_sin_enlace v
        JOIN usuarios_perfil p ON p.id=v.promotor_usuario_id
        LEFT JOIN usuarios_perfil c ON c.id=v.cliente_id
        LEFT JOIN usuarios_perfil a ON a.id=v.resuelto_por
        ORDER BY v.estado='pendiente' DESC, v.id DESC LIMIT 60")->fetch_all(MYSQLI_ASSOC);
}

/**
 * Compras de la persona que podrían corresponder, con el motivo si no se
 * pueden asignar. Cada una: id, articulo, valor (tipo:id), monto, metodo,
 * estado, fecha, bloqueo (null = se puede asignar).
 */
function red3_vse_candidatas(mysqli $conn, int $clienteId): array
{
    $dias = RED3_VSE_DIAS_COMPRA;
    $s = $conn->prepare("SELECT p.id, p.monto, p.metodo_pago, p.estado, p.modo, p.created_at, p.combo_suscripcion_id,
            CASE WHEN p.curso_id IS NOT NULL THEN CONCAT('curso:',p.curso_id) WHEN p.evento_id IS NOT NULL THEN CONCAT('evento:',p.evento_id) ELSE CONCAT('producto:',p.producto_id) END valor,
            COALESCE(c.titulo, e.titulo, pr.nombre) articulo,
            (SELECT GROUP_CONCAT(DISTINCT u.username_cache SEPARATOR ', ') FROM comisiones k JOIN comision_promotores cp ON cp.id=k.promotor_id JOIN usuarios_perfil u ON u.id=cp.usuario_id WHERE k.pago_id=p.id AND k.estado<>'cancelada') con_comision,
            (SELECT COUNT(*) FROM comision_ventas cv WHERE cv.pago_id=p.id) ventas,
            (SELECT v.id FROM comision_ventas_sin_enlace v WHERE v.pago_id=p.id AND v.estado='aprobada' LIMIT 1) ya_asignada
        FROM pagos p LEFT JOIN cursos c ON c.id=p.curso_id LEFT JOIN eventos e ON e.id=p.evento_id LEFT JOIN productos pr ON pr.id=p.producto_id
        WHERE p.usuario_id=? AND p.created_at >= NOW() - INTERVAL $dias DAY ORDER BY p.id DESC LIMIT 20");
    $s->bind_param('i', $clienteId);
    $s->execute();
    $filas = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    foreach ($filas as &$f) {
        $f['bloqueo'] = red3_vse_bloqueo($f);
    }
    return $filas;
}

function red3_vse_bloqueo(array $f): ?string
{
    if ($f['modo'] !== 'live') return 'Pago de prueba';
    if ((float) $f['monto'] <= 0) return 'Sin monto (beca o gratis)';
    if (trim((string) $f['combo_suscripcion_id']) !== '') return 'Compra combinada con membresía';
    if (!in_array($f['estado'], ['confirmado', 'pendiente'], true)) return 'Pago ' . $f['estado'];
    if ($f['estado'] === 'pendiente' && $f['metodo_pago'] === 'stripe') return 'Pago con tarjeta no completado';
    if ($f['ya_asignada']) return 'Ya se asignó en otra solicitud';
    if ($f['con_comision']) return 'Ya generó comisión para ' . $f['con_comision'];
    if ((int) $f['ventas'] > 0) return 'Ya tiene una venta atribuida';
    return null;
}

/**
 * El admin aprueba (con la compra elegida) o rechaza (con motivo).
 * Devuelve el mensaje para el admin.
 */
function red3_vse_resolver(mysqli $conn, int $id, int $adminId, array $post): string
{
    red3_vse_esquema($conn);
    $s = $conn->prepare('SELECT * FROM comision_ventas_sin_enlace WHERE id=?');
    $s->bind_param('i', $id);
    $s->execute();
    $v = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$v) throw new RuntimeException('La solicitud ya no existe.');
    if ($v['estado'] !== 'pendiente') throw new RuntimeException('Esta solicitud ya se resolvió.');
    $promotorUid = (int) $v['promotor_usuario_id'];
    red3_no_propio($adminId, $promotorUid, 'una venta a tu favor');
    $respuesta = mb_substr(trim((string) ($post['respuesta'] ?? '')), 0, 500);
    $urlProm = BASE_URL . '/panel/dashboard.php?action=comisiones#pyg-ganancias';

    if (($post['decision'] ?? '') === 'rechazar') {
        if ($respuesta === '') throw new RuntimeException('Escribe el motivo del rechazo (se le muestra al promotor).');
        $s = $conn->prepare("UPDATE comision_ventas_sin_enlace SET estado='rechazada', respuesta=?, resuelto_por=?, resuelto_at=NOW() WHERE id=? AND estado='pendiente'");
        $s->bind_param('sii', $respuesta, $adminId, $id);
        $s->execute();
        $ok = $s->affected_rows > 0;
        $s->close();
        if (!$ok) throw new RuntimeException('Esta solicitud ya se resolvió.');
        comisiones_auditar($conn, $adminId, 'venta_sin_enlace_rechazar', 'comision_ventas_sin_enlace', $id, $respuesta, ['correo' => $v['cliente_correo']]);
        red3_avisar($promotorUid, 'Solicitud de venta no aprobada', 'Tu solicitud por la compra de ' . $v['cliente_correo'] . ' no se aprobó. Motivo: ' . $respuesta, $urlProm);
        return 'Solicitud rechazada; el promotor ya tiene el aviso.';
    }

    // Aprobar
    $pagoId = (int) ($post['pago_id'] ?? 0);
    $clienteId = (int) $v['cliente_id'];
    if (!$clienteId) throw new RuntimeException('No hay una cuenta con ese correo; no hay compra que asignar.');
    $cand = null;
    foreach (red3_vse_candidatas($conn, $clienteId) as $c) if ((int) $c['id'] === $pagoId) $cand = $c;
    if (!$cand) throw new RuntimeException('Elige una de las compras de la persona.');
    if ($cand['bloqueo']) throw new RuntimeException('No se puede asignar esa compra: ' . $cand['bloqueo'] . '.');
    $prom = red11_promotor_por_usuario($conn, $promotorUid);
    if (!red3_promotor_activo($prom)) throw new RuntimeException('El promotor ya no está activo; no se puede generar la comisión.');

    // Se aparta la solicitud antes de generar la comisión (evita doble aprobación).
    $s = $conn->prepare("UPDATE comision_ventas_sin_enlace SET estado='aprobada', pago_id=?, respuesta=?, resuelto_por=?, resuelto_at=NOW() WHERE id=? AND estado='pendiente'");
    $s->bind_param('isii', $pagoId, $respuesta, $adminId, $id);
    $s->execute();
    $ok = $s->affected_rows > 0;
    $s->close();
    if (!$ok) throw new RuntimeException('Esta solicitud ya se resolvió.');
    $revertir = function () use ($conn, $id): void {
        $conn->query("UPDATE comision_ventas_sin_enlace SET estado='pendiente', pago_id=NULL, respuesta=NULL, resuelto_por=NULL, resuelto_at=NULL WHERE id=" . (int) $id);
    };
    try {
        comisiones_vincular_pago($conn, $pagoId, $prom, 'venta_sin_enlace');
        if ($cand['estado'] === 'confirmado') comisiones_confirmar_pago($conn, $pagoId);
    } catch (Throwable $e) {
        $revertir();
        throw $e;
    }
    $monto = (float) $conn->query('SELECT COALESCE(SUM(monto_comision),0) FROM comisiones WHERE pago_id=' . $pagoId . ' AND promotor_id=' . (int) $prom['id'] . " AND estado<>'cancelada'")->fetch_row()[0];
    $hay = (int) $conn->query('SELECT COUNT(*) FROM comisiones WHERE pago_id=' . $pagoId . " AND estado<>'cancelada'")->fetch_row()[0];
    if (!$hay) {
        $conn->query('DELETE FROM comision_ventas WHERE pago_id=' . $pagoId);
        $revertir();
        throw new RuntimeException('Esa compra no genera comisión (el artículo está excluido o sin porcentaje). No se aprobó nada.');
    }
    $s = $conn->prepare('UPDATE comision_ventas_sin_enlace SET comision_monto=? WHERE id=?');
    $s->bind_param('di', $monto, $id);
    $s->execute();
    $s->close();

    $notaOrigen = '';
    if (!empty($post['origen'])) {
        $actual = red11_origen($conn, $clienteId);
        if (!$actual) {
            red11_origen_registrar($conn, $clienteId, $promotorUid, 'admin', 'Venta sin enlace #' . $id . ' aprobada', 'vigente', $adminId);
            $notaOrigen = ' La persona quedó como referida del promotor.';
        } elseif ((int) $actual['referente_id'] !== $promotorUid) {
            $notaOrigen = ' La persona ya era referida de ' . red_nombre_usuario($conn, (int) $actual['referente_id']) . '; eso no cambió.';
        }
    }
    comisiones_auditar($conn, $adminId, 'venta_sin_enlace_aprobar', 'pago', $pagoId, $respuesta ?: null, ['solicitud' => $id, 'promotor_usuario_id' => $promotorUid, 'comision' => $monto, 'origen' => !empty($post['origen'])]);
    red3_avisar($promotorUid, 'Te asignamos una venta', 'Aprobamos tu solicitud: la compra «' . $cand['articulo'] . '» de ' . $v['cliente_correo'] . ' ya cuenta como tuya, con $' . number_format($monto, 2) . ' de comisión' . ($cand['estado'] === 'confirmado' ? '' : ' (se libera cuando se confirme el pago)') . '.', $urlProm);
    return 'Venta asignada a ' . red_nombre_usuario($conn, $promotorUid) . ': comisión de $' . number_format($monto, 2) . '.' . $notaOrigen;
}

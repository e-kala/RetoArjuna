<?php
// «Mi red» ampliada (pedido 2026-12-10): detalle de cada afiliado(a) del equipo
// y árbol ampliado con métricas, para que el/la promotor(a) dé seguimiento.
// Endpoint: backend/red_equipo_api.php. Solo se puede consultar a personas de
// la propia red (hasta RED_NIVELES_MAX niveles, red_descendientes()).
//   - red_eq_lista(): una fila por persona de la red con métricas (árbol ampliado).
//   - red_eq_persona(): detalle de una persona: cómo llegó, sus compras (producto,
//     monto, estado), sus ventas como promotor(a), lo que te ha generado, su equipo.
//   - Notas privadas de seguimiento por persona (tabla red_notas).
// No se muestran los clientes de terceros por nombre ni datos de pago.
require_once __DIR__ . '/comisiones.php';

function red_eq_asegurar_esquema(mysqli $conn): void
{
    static $hecho = false;
    if ($hecho) return;
    $hecho = true;
    $conn->query("CREATE TABLE IF NOT EXISTS red_notas (
        promotor_usuario_id INT UNSIGNED NOT NULL,
        usuario_id INT UNSIGNED NOT NULL,
        nota TEXT NOT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (promotor_usuario_id, usuario_id),
        CONSTRAINT fk_red_notas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** [usuario_id => nivel] de la red del usuario. */
function red_eq_niveles(mysqli $conn, int $usuarioId): array
{
    $res = [];
    foreach (red_descendientes($conn, $usuarioId) as $nivel => $ids) foreach ($ids as $id) $res[(int) $id] = (int) $nivel;
    return $res;
}

function red_eq_mascara(string $correo): string
{
    $at = strpos($correo, '@');
    return $at > 1 ? mb_substr($correo, 0, 2) . '•••' . mb_substr($correo, $at) : '';
}

const RED_EQ_ORIGEN = ['enlace' => 'Se registró con el enlace de invitación', 'correo' => 'Aceptó una invitación por correo', 'admin' => 'Asignado(a) por Arjuna', 'vinculo' => 'Vinculación de redes', 'registro' => 'Lo/la registró su promotor(a)'];

function red_eq_estado_promotor(?string $estado, $terminos): array
{
    if ($estado === null) return ['sin', 'No es promotor(a)'];
    if ($estado === 'activo') return $terminos !== null ? ['activo', 'Promotor(a) activo(a)'] : ['sin_activar', 'Sin activar'];
    return [$estado, 'Promotor(a) ' . $estado];
}

/** Nombre del contenido de un pago o comisión. */
function red_eq_nombres(mysqli $conn): array
{
    static $n = null;
    if ($n !== null) return $n;
    $n = ['curso' => [], 'evento' => [], 'producto' => []];
    foreach ($conn->query('SELECT id, titulo FROM cursos') as $f) $n['curso'][(int) $f['id']] = $f['titulo'];
    foreach ($conn->query('SELECT id, titulo FROM eventos') as $f) $n['evento'][(int) $f['id']] = $f['titulo'];
    foreach ($conn->query('SELECT id, nombre FROM productos') as $f) $n['producto'][(int) $f['id']] = $f['nombre'];
    return $n;
}

/** Árbol ampliado: todas las personas de la red con sus métricas. */
function red_eq_lista(mysqli $conn, int $usuarioId): array
{
    $niveles = red_eq_niveles($conn, $usuarioId);
    if (!$niveles) return [];
    $in = implode(',', array_keys($niveles));
    $yo = comisiones_obtener_o_crear_promotor($conn, $usuarioId);
    $mesIni = date('Y-m-01 00:00:00');
    $mesFin = date('Y-m-01 00:00:00', strtotime('first day of next month'));
    $ventasMes = red_ventas_personales($conn, array_keys($niveles), $mesIni, $mesFin);
    $ventasTot = red_ventas_personales($conn, array_keys($niveles), '2000-01-01 00:00:00', $mesFin);
    $q = static fn(string $sql): array => $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
    $compras = [];
    foreach ($q("SELECT usuario_id, SUM(estado='confirmado') n, COALESCE(SUM(IF(estado='confirmado', monto, 0)),0) total, SUM(estado='pendiente' AND NOT EXISTS (SELECT 1 FROM pagos p2 WHERE p2.usuario_id=pagos.usuario_id AND p2.estado='confirmado' AND p2.curso_id<=>pagos.curso_id AND p2.evento_id<=>pagos.evento_id AND p2.producto_id<=>pagos.producto_id)) pend FROM pagos WHERE usuario_id IN ($in) GROUP BY usuario_id") as $f) $compras[(int) $f['usuario_id']] = $f;
    $equipo = [];
    foreach ($q("SELECT patrocinador_id, COUNT(*) n FROM red_patrocinios WHERE patrocinador_id IN ($in) GROUP BY patrocinador_id") as $f) $equipo[(int) $f['patrocinador_id']] = (int) $f['n'];
    $clientes = [];
    try { foreach ($q("SELECT referente_id, COUNT(*) n FROM comision_origenes WHERE referente_id IN ($in) GROUP BY referente_id") as $f) $clientes[(int) $f['referente_id']] = (int) $f['n']; } catch (Throwable $e) {}
    $paraMi = [];
    foreach ($q("SELECT p.usuario_id, COALESCE(SUM(c.monto_comision),0) total FROM comisiones c JOIN comision_promotores p ON p.id=c.origen_promotor_id WHERE c.promotor_id=" . (int) $yo['id'] . " AND c.nivel>1 AND c.estado IN (" . RED_ESTADOS_REALES . ") AND p.usuario_id IN ($in) GROUP BY p.usuario_id") as $f) $paraMi[(int) $f['usuario_id']] = (float) $f['total'];
    $membresia = [];
    foreach ($q("SELECT usuario_id FROM membresia_suscripciones WHERE usuario_id IN ($in) AND estado IN ('activa','gracia')") as $f) $membresia[(int) $f['usuario_id']] = true;
    $notas = [];
    red_eq_asegurar_esquema($conn);
    foreach ($q("SELECT usuario_id FROM red_notas WHERE promotor_usuario_id=" . (int) $usuarioId . " AND usuario_id IN ($in)") as $f) $notas[(int) $f['usuario_id']] = true;
    $res = [];
    foreach ($q("SELECT u.id, u.username_cache, u.email_cache, u.es_prueba, u.ultimo_login, r.patrocinador_id, r.origen, r.created_at, p.estado, p.terminos_version FROM usuarios_perfil u JOIN red_patrocinios r ON r.usuario_id=u.id LEFT JOIN comision_promotores p ON p.usuario_id=u.id WHERE u.id IN ($in)") as $f) {
        $id = (int) $f['id'];
        [$est, $estTxt] = red_eq_estado_promotor($f['estado'], $f['terminos_version']);
        $res[] = [
            'id' => $id, 'nombre' => (string) ($f['username_cache'] ?: 'Usuario #' . $id), 'correo' => red_eq_mascara((string) $f['email_cache']),
            'prueba' => (int) $f['es_prueba'], 'nivel' => $niveles[$id], 'padre' => (int) $f['patrocinador_id'] === $usuarioId ? 0 : (int) $f['patrocinador_id'],
            'origen' => RED_EQ_ORIGEN[$f['origen']] ?? (string) $f['origen'], 'alta' => substr((string) $f['created_at'], 0, 10),
            'ultimo_login' => $f['ultimo_login'] ? substr((string) $f['ultimo_login'], 0, 10) : '',
            'estado' => $est, 'estado_txt' => $estTxt, 'membresia' => isset($membresia[$id]),
            'ventas_mes' => $ventasMes[$id]['total'] ?? 0.0, 'ventas_total' => $ventasTot[$id]['total'] ?? 0.0, 'ventas_n' => $ventasTot[$id]['n'] ?? 0,
            'compras_n' => (int) ($compras[$id]['n'] ?? 0), 'compras_total' => (float) ($compras[$id]['total'] ?? 0), 'compras_pend' => (int) ($compras[$id]['pend'] ?? 0),
            'equipo' => $equipo[$id] ?? 0, 'clientes' => $clientes[$id] ?? 0, 'para_mi' => $paraMi[$id] ?? 0.0, 'nota' => isset($notas[$id]),
        ];
    }
    usort($res, fn($a, $b) => [$a['nivel'], $a['nombre']] <=> [$b['nivel'], $b['nombre']]);
    return $res;
}

/** Detalle de una persona de la red (null si no es de tu red). */
function red_eq_persona(mysqli $conn, int $usuarioId, int $personaId): ?array
{
    $niveles = red_eq_niveles($conn, $usuarioId);
    if (!isset($niveles[$personaId])) return null;
    $s = $conn->prepare('SELECT u.id, u.username_cache, u.email_cache, u.created_at registro, u.ultimo_login, r.patrocinador_id, r.origen, r.created_at alta, p.id promotor_id, p.estado, p.terminos_version, p.terminos_aceptados_at, p.alta_tipo FROM usuarios_perfil u JOIN red_patrocinios r ON r.usuario_id=u.id LEFT JOIN comision_promotores p ON p.usuario_id=u.id WHERE u.id=?');
    $s->bind_param('i', $personaId);
    $s->execute();
    $u = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$u) return null;
    $nombres = red_eq_nombres($conn);
    [$est, $estTxt] = red_eq_estado_promotor($u['estado'], $u['terminos_version']);

    // Cómo llegó: patrocinio + (si existe) su solicitud o registro hecho por un promotor.
    $como = [RED_EQ_ORIGEN[$u['origen']] ?? (string) $u['origen']];
    $whatsapp = '';
    $ciudad = '';
    try {
        $s = $conn->prepare('SELECT whatsapp, ciudad, estado_region, contacto_whatsapp, created_at FROM promotor_solicitudes WHERE usuario_id=? ORDER BY id DESC LIMIT 1');
        $s->bind_param('i', $personaId);
        $s->execute();
        if ($sol = $s->get_result()->fetch_assoc()) {
            $como[] = 'Envió su solicitud para ser promotor(a) el ' . date('d/m/Y', strtotime((string) $sol['created_at']));
            $ciudad = trim($sol['ciudad'] . ', ' . $sol['estado_region'], ', ');
            // Solo si aceptó que su equipo la contacte por WhatsApp.
            if ((int) $sol['contacto_whatsapp'] === 1) $whatsapp = (string) $sol['whatsapp'];
        }
        $s->close();
        $s = $conn->prepare('SELECT promotor_usuario_id, tipo, whatsapp, created_at FROM promotor_registros WHERE usuario_id=?');
        $s->bind_param('i', $personaId);
        $s->execute();
        if ($reg = $s->get_result()->fetch_assoc()) {
            $como[] = 'Registrado(a) por ' . red_nombre_usuario($conn, (int) $reg['promotor_usuario_id']) . ' como ' . ($reg['tipo'] === 'promotor' ? 'promotor(a)' : 'consumidor(a)') . ' el ' . date('d/m/Y', strtotime((string) $reg['created_at']));
            if ($whatsapp === '' && (int) $reg['promotor_usuario_id'] === $usuarioId) $whatsapp = (string) $reg['whatsapp'];
        }
        $s->close();
    } catch (Throwable $e) {
    }
    $alta = ['independiente' => 'Se unió sin invitación', 'pionero' => 'Líder pionero(a)', 'invitacion' => 'Entró por invitación'];

    // Sus compras.
    $compras = [];
    $pagadas = [];
    $s = $conn->prepare("SELECT curso_id, evento_id, producto_id, monto, metodo_pago, estado, modo, COALESCE(fecha_pago, created_at) fecha FROM pagos WHERE usuario_id=? AND estado IN ('confirmado','pendiente') ORDER BY fecha DESC LIMIT 50");
    $s->bind_param('i', $personaId);
    $s->execute();
    foreach ($s->get_result()->fetch_all(MYSQLI_ASSOC) as $p) {
        $item = $p['curso_id'] ? ($nombres['curso'][(int) $p['curso_id']] ?? 'Curso') : ($p['evento_id'] ? ($nombres['evento'][(int) $p['evento_id']] ?? 'Evento') : ($nombres['producto'][(int) $p['producto_id']] ?? 'Producto'));
        $clave = ($p['curso_id'] ?? '') . '-' . ($p['evento_id'] ?? '') . '-' . ($p['producto_id'] ?? '');
        if ($p['estado'] === 'confirmado') $pagadas[$clave] = true;
        $estado = $p['estado'] === 'confirmado' ? 'Pagado' : ($p['metodo_pago'] === 'transferencia' ? 'Transferencia en revisión' : 'No terminó de pagar');
        $compras[] = ['clave' => $clave, 'item' => $item, 'monto' => (float) $p['monto'], 'estado' => $estado, 'ok' => $p['estado'] === 'confirmado', 'metodo' => $p['metodo_pago'] === 'transferencia' ? 'Transferencia' : 'Tarjeta', 'prueba' => $p['modo'] === 'prueba', 'fecha' => substr((string) $p['fecha'], 0, 10)];
    }
    // Un intento sin terminar ya no cuenta como pendiente si después pagó lo mismo.
    foreach ($compras as &$c) { $c['resuelto'] = !$c['ok'] && isset($pagadas[$c['clave']]); if ($c['resuelto']) $c['estado'] = 'Intento sin terminar (después pagó)'; unset($c['clave']); }
    unset($c);
    $memb = null;
    $s = $conn->prepare("SELECT m.nombre, s.estado, s.periodo_actual_fin FROM membresia_suscripciones s JOIN membresias m ON m.id=s.membresia_id WHERE s.usuario_id=? ORDER BY s.id DESC LIMIT 1");
    $s->bind_param('i', $personaId);
    $s->execute();
    if ($m = $s->get_result()->fetch_assoc()) $memb = ['nombre' => $m['nombre'], 'estado' => $m['estado'], 'hasta' => $m['periodo_actual_fin'] ? substr((string) $m['periodo_actual_fin'], 0, 10) : ''];
    $s->close();

    // Sus ventas como promotor(a) (sin nombres de sus clientes) y lo que te generaron.
    $ventas = [];
    $paraMi = 0.0;
    if ($u['promotor_id']) {
        $pid = (int) $u['promotor_id'];
        foreach ($conn->query("SELECT tipo, item_id, monto_base, estado, created_at FROM comisiones WHERE promotor_id=$pid AND nivel=1 AND movimiento='comision' AND estado IN ('esperando_pago'," . RED_ESTADOS_REALES . ") ORDER BY created_at DESC LIMIT 50")->fetch_all(MYSQLI_ASSOC) as $c) {
            $ventas[] = ['item' => $nombres[$c['tipo']][(int) $c['item_id']] ?? ucfirst((string) $c['tipo']), 'monto' => (float) $c['monto_base'], 'estado' => $c['estado'] === 'esperando_pago' ? 'Esperando pago' : 'Confirmada', 'fecha' => substr((string) $c['created_at'], 0, 10)];
        }
        $yo = comisiones_obtener_o_crear_promotor($conn, $usuarioId);
        $paraMi = (float) $conn->query("SELECT COALESCE(SUM(monto_comision),0) FROM comisiones WHERE promotor_id=" . (int) $yo['id'] . " AND origen_promotor_id=$pid AND nivel>1 AND estado IN (" . RED_ESTADOS_REALES . ")")->fetch_row()[0];
    }
    $mesIni = date('Y-m-01 00:00:00');
    $mesFin = date('Y-m-01 00:00:00', strtotime('first day of next month'));
    $vm = red_ventas_personales($conn, [$personaId], $mesIni, $mesFin)[$personaId]['total'] ?? 0.0;

    // Su equipo directo.
    $equipo = [];
    $s = $conn->prepare('SELECT u.id, u.username_cache, r.created_at FROM red_patrocinios r JOIN usuarios_perfil u ON u.id=r.usuario_id WHERE r.patrocinador_id=? ORDER BY u.username_cache');
    $s->bind_param('i', $personaId);
    $s->execute();
    foreach ($s->get_result()->fetch_all(MYSQLI_ASSOC) as $e) $equipo[] = ['id' => (int) $e['id'], 'nombre' => (string) $e['username_cache'], 'alta' => substr((string) $e['created_at'], 0, 10), 'en_red' => isset($niveles[(int) $e['id']])];
    $s->close();
    $clientes = 0;
    try { $clientes = (int) $conn->query('SELECT COUNT(*) FROM comision_origenes WHERE referente_id=' . $personaId)->fetch_row()[0]; } catch (Throwable $e) {}

    red_eq_asegurar_esquema($conn);
    $s = $conn->prepare('SELECT nota, updated_at FROM red_notas WHERE promotor_usuario_id=? AND usuario_id=?');
    $s->bind_param('ii', $usuarioId, $personaId);
    $s->execute();
    $nota = $s->get_result()->fetch_assoc();
    $s->close();

    return [
        'id' => $personaId, 'nombre' => (string) $u['username_cache'], 'correo' => red_eq_mascara((string) $u['email_cache']),
        'nivel' => $niveles[$personaId], 'patrocinador' => (int) $u['patrocinador_id'] === $usuarioId ? 'Tú' : red_nombre_usuario($conn, (int) $u['patrocinador_id']),
        'alta' => substr((string) $u['alta'], 0, 10), 'registro' => substr((string) $u['registro'], 0, 10), 'ultimo_login' => $u['ultimo_login'] ? substr((string) $u['ultimo_login'], 0, 10) : '',
        'como' => $como, 'ciudad' => $ciudad, 'whatsapp' => preg_replace('/\D+/', '', $whatsapp),
        'estado' => $est, 'estado_txt' => $estTxt, 'alta_tipo' => $alta[$u['alta_tipo'] ?? ''] ?? '', 'terminos' => $u['terminos_aceptados_at'] ? substr((string) $u['terminos_aceptados_at'], 0, 10) : '',
        'compras' => $compras, 'membresia' => $memb, 'ventas' => $ventas, 'ventas_mes' => (float) $vm, 'para_mi' => $paraMi,
        'equipo' => $equipo, 'clientes' => $clientes,
        'nota' => $nota['nota'] ?? '', 'nota_fecha' => isset($nota['updated_at']) ? substr((string) $nota['updated_at'], 0, 10) : '',
    ];
}

function red_eq_guardar_nota(mysqli $conn, int $usuarioId, int $personaId, string $nota): bool
{
    if (!isset(red_eq_niveles($conn, $usuarioId)[$personaId])) return false;
    red_eq_asegurar_esquema($conn);
    $nota = mb_substr(trim($nota), 0, 2000);
    if ($nota === '') {
        $s = $conn->prepare('DELETE FROM red_notas WHERE promotor_usuario_id=? AND usuario_id=?');
        $s->bind_param('ii', $usuarioId, $personaId);
    } else {
        $s = $conn->prepare('INSERT INTO red_notas (promotor_usuario_id, usuario_id, nota) VALUES (?,?,?) ON DUPLICATE KEY UPDATE nota=VALUES(nota)');
        $s->bind_param('iis', $usuarioId, $personaId, $nota);
    }
    $s->execute();
    $s->close();
    return true;
}

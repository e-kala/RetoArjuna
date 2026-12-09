<?php
/**
 * Admin → Pagos → «Editar compra»: corrige a qué corresponde un pago (p. ej.
 * una transferencia de $250 que se registró como el producto de $900).
 * Cambia artículo (curso/evento/producto), monto y cantidad; el acceso sale
 * del propio pago confirmado (auth.php), así que basta con moverlo. Además:
 *   - si estaba confirmado y era/es un evento, mueve la inscripción;
 *   - recalcula las comisiones con el mismo promotor (si aún no se cobran);
 *   - deja bitácora en pagos_ediciones (antes/después, quién y por qué).
 * Pagos de membresía y compras combinadas se gestionan en sus pantallas.
 */

require_once __DIR__ . '/comisiones.php';

function pagos_edicion_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    $listo = true;
    $conn->query("CREATE TABLE IF NOT EXISTS pagos_ediciones (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, pago_id INT UNSIGNED NOT NULL, admin_id INT UNSIGNED NOT NULL, antes LONGTEXT NULL, despues LONGTEXT NULL, motivo TEXT NOT NULL, aviso_comisiones VARCHAR(255) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_pagos_ediciones_pago (pago_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** Artículos que se pueden asignar a un pago: [tipo => [id => [nombre, precio, activo]]]. */
function pagos_edicion_articulos(mysqli $conn): array
{
    $res = ['curso' => [], 'evento' => [], 'producto' => []];
    $sql = "SELECT 'curso' t,id,titulo n,precio,activo FROM cursos UNION ALL SELECT 'evento',id,titulo,precio,activo FROM eventos UNION ALL SELECT 'producto',id,nombre,precio,activo FROM productos ORDER BY t, activo DESC, n";
    foreach ($conn->query($sql) as $f) $res[$f['t']][(int) $f['id']] = ['nombre' => $f['n'], 'precio' => (float) $f['precio'], 'activo' => (int) $f['activo'], 'ofertas' => []];
    // Ofertas vigentes hoy de cada artículo (para elegir el monto correcto al corregir una compra).
    foreach (pagos_edicion_ofertas($conn) as [$t, $id, $oferta]) {
        if (isset($res[$t][$id])) $res[$t][$id]['ofertas'][] = $oferta;
    }
    return $res;
}

/**
 * Ofertas vigentes en este momento: promociones activas dentro de sus fechas
 * (mismo cálculo de precio que resolver_oferta en ofertas.php) y el descuento
 * o acceso para miembros de cursos y eventos. Devuelve [tipo, id, oferta].
 */
function pagos_edicion_ofertas(mysqli $conn): array
{
    $out = [];
    $precios = [];
    $sql = "SELECT 'curso' t,id,precio,incluido_membresia,descuento_miembro_pct FROM cursos UNION ALL SELECT 'evento',id,precio,incluido_membresia,descuento_miembro_pct FROM eventos";
    foreach ($conn->query($sql) as $f) {
        $t = $f['t'];
        $id = (int) $f['id'];
        $precio = (float) $f['precio'];
        $precios[$t][$id] = $precio;
        if ((int) $f['incluido_membresia'] === 1) {
            $out[] = [$t, $id, ['nombre' => 'Incluido con membresía', 'precio' => 0.0, 'hasta' => null]];
        } elseif ((float) $f['descuento_miembro_pct'] > 0) {
            $pct = (float) $f['descuento_miembro_pct'];
            $out[] = [$t, $id, ['nombre' => 'Precio para miembros (' . rtrim(rtrim(number_format($pct, 2), '0'), '.') . '% menos)', 'precio' => round(max(0, $precio * (1 - $pct / 100)), 2), 'hasta' => null]];
        }
    }
    foreach ($conn->query('SELECT id, precio FROM productos') as $f) $precios['producto'][(int) $f['id']] = (float) $f['precio'];
    $r = $conn->query("SELECT nombre, modalidad, tipo_descuento, valor, fecha_fin, curso_id, evento_id, producto_id FROM promociones
        WHERE activo = 1 AND NOW() BETWEEN fecha_inicio AND fecha_fin AND (curso_id IS NOT NULL OR evento_id IS NOT NULL OR producto_id IS NOT NULL)
        ORDER BY fecha_fin");
    foreach ($r as $p) {
        $t = $p['curso_id'] ? 'curso' : ($p['evento_id'] ? 'evento' : 'producto');
        $id = (int) ($p['curso_id'] ?: $p['evento_id'] ?: $p['producto_id']);
        $base = $precios[$t][$id] ?? null;
        if ($base === null) continue;
        $precio = $p['tipo_descuento'] === 'precio_fijo' ? (float) $p['valor'] : max(0.0, $base * (1 - (float) $p['valor'] / 100));
        $nombre = ($p['modalidad'] === 'preventa' ? 'Preventa' : 'Promoción') . ': ' . $p['nombre'];
        $out[] = [$t, $id, ['nombre' => $nombre, 'precio' => round($precio, 2), 'hasta' => date('d/m/Y', strtotime((string) $p['fecha_fin']))]];
    }
    return $out;
}

function pagos_edicion_tipo(array $p): ?string
{
    if ($p['curso_id']) return 'curso';
    if ($p['evento_id']) return 'evento';
    if ($p['producto_id']) return 'producto';
    return null;
}

/**
 * Recalcula las comisiones de un pago tras cambiar artículo o monto, con el
 * mismo promotor de la venta directa. Si alguna ya está en un retiro o
 * pagada, no toca nada y devuelve el aviso. Devuelve '' si no había comisiones.
 */
function comisiones_recalcular_pago(mysqli $conn, int $pagoId, int $adminId): string
{
    comisiones_asegurar_esquema($conn);
    $s = $conn->prepare("SELECT * FROM comisiones WHERE pago_id=? AND movimiento='comision' ORDER BY nivel");
    $s->bind_param('i', $pagoId);
    $s->execute();
    $filas = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    if (!$filas) return '';
    foreach ($filas as $c) {
        if (in_array($c['estado'], ['solicitada', 'pagada'], true)) return 'Las comisiones de esta venta ya están en un retiro o pagadas: no se recalcularon (ajústalas con «Reembolso» en Comisiones → Planes v1.1).';
    }
    $n1 = null;
    foreach ($filas as $c) if ((int) $c['nivel'] === 1) $n1 = $c;
    if (!$n1) return '';
    $s = $conn->prepare('SELECT * FROM comision_promotores WHERE id=?');
    $s->bind_param('i', $n1['promotor_id']);
    $s->execute();
    $promotor = $s->get_result()->fetch_assoc();
    $s->close();
    $s = $conn->prepare('SELECT estado FROM pagos WHERE id=?');
    $s->bind_param('i', $pagoId);
    $s->execute();
    $estadoPago = (string) ($s->get_result()->fetch_row()[0] ?? '');
    $s->close();
    if ($estadoPago === 'rechazado') return '';
    comisiones_auditar($conn, $adminId, 'recalcular_por_edicion', 'pago', $pagoId, 'Edición de la compra', ['antes' => array_map(fn($c) => ['nivel' => (int) $c['nivel'], 'promotor_id' => (int) $c['promotor_id'], 'tipo' => $c['tipo'], 'item_id' => (int) $c['item_id'], 'base' => (float) $c['monto_base'], 'pct' => (float) $c['porcentaje'], 'monto' => (float) $c['monto_comision'], 'estado' => $c['estado']], $filas)]);
    $disponibleAntes = $n1['disponible_at'];
    // Nunca se cobraron (lo verificamos arriba): se rehacen desde cero con el mismo promotor.
    $conn->query('DELETE FROM comisiones WHERE pago_id=' . $pagoId . ' OR ajuste_de_id IN (' . implode(',', array_map(fn($c) => (int) $c['id'], $filas)) . ')');
    $conn->query('DELETE FROM comision_ventas WHERE pago_id=' . $pagoId);
    if (!$promotor || $promotor['estado'] !== 'activo') return 'Se quitaron las comisiones anteriores; el promotor ya no está activo, así que no se generaron nuevas.';
    comisiones_vincular_pago($conn, $pagoId, $promotor);
    if ($estadoPago === 'confirmado') {
        comisiones_confirmar_pago($conn, $pagoId);
        if ($disponibleAntes) {
            // Conserva la fecha de liberación original (el pago se confirmó antes).
            $s = $conn->prepare("UPDATE comisiones SET disponible_at=? WHERE pago_id=? AND estado='pendiente'");
            $s->bind_param('si', $disponibleAntes, $pagoId);
            $s->execute();
            $s->close();
            comisiones_liberar_vencidas($conn, (int) $promotor['id']);
        }
    }
    $nuevo = (float) $conn->query("SELECT COALESCE(SUM(monto_comision),0) FROM comisiones WHERE pago_id=$pagoId AND nivel=1 AND estado<>'cancelada'")->fetch_row()[0];
    return 'Comisión directa recalculada: $' . number_format((float) $n1['monto_comision'], 2) . ' → $' . number_format($nuevo, 2) . '.';
}

/**
 * Aplica la edición. $nuevo: tipo, item_id, monto, cantidad, motivo, avisar.
 * Devuelve ['mensaje' => ..., 'aviso' => ...]. Lanza RuntimeException si no procede.
 */
function pago_editar(mysqli $conn, int $pagoId, array $nuevo, int $adminId): array
{
    pagos_edicion_asegurar_esquema($conn);
    $s = $conn->prepare('SELECT * FROM pagos WHERE id=?');
    $s->bind_param('i', $pagoId);
    $s->execute();
    $p = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$p) throw new RuntimeException('El pago ya no existe.');
    if (trim((string) $p['combo_suscripcion_id']) !== '') throw new RuntimeException('Es una compra combinada con membresía: se corrige desde Membresías.');
    $tipo = (string) ($nuevo['tipo'] ?? '');
    $itemId = (int) ($nuevo['item_id'] ?? 0);
    $monto = round((float) ($nuevo['monto'] ?? -1), 2);
    $cantidad = max(1, (int) ($nuevo['cantidad'] ?? 1));
    $motivo = trim((string) ($nuevo['motivo'] ?? ''));
    $metodoAntes = (string) $p['metodo_pago'];
    $metodo = (string) ($nuevo['metodo'] ?? '') ?: $metodoAntes;
    if (!in_array($metodo, ['stripe', 'transferencia'], true)) throw new RuntimeException('Elige si se pagó con tarjeta (Stripe) o por transferencia.');
    $cambiaMetodo = $metodo !== $metodoAntes;
    if (!in_array($tipo, ['curso', 'evento', 'producto'], true) || $itemId <= 0) throw new RuntimeException('Elige el curso, evento o producto que corresponde.');
    $articulos = pagos_edicion_articulos($conn);
    if (!isset($articulos[$tipo][$itemId])) throw new RuntimeException('Ese artículo ya no existe.');
    if ($monto < 0) throw new RuntimeException('El monto no puede ser negativo.');
    if ($motivo === '') throw new RuntimeException('Escribe el motivo de la corrección (queda en la bitácora).');
    $tipoAntes = pagos_edicion_tipo($p);
    $itemAntes = (int) ($p['curso_id'] ?: $p['evento_id'] ?: $p['producto_id']);
    $cambiaArticulo = $tipoAntes !== $tipo || $itemAntes !== $itemId;
    $cambiaMonto = abs((float) $p['monto'] - $monto) >= 0.005;
    $cantidadFinal = $tipo === 'producto' ? $cantidad : ($p['cantidad'] !== null ? (int) $p['cantidad'] : null);
    if ($cambiaMetodo && $metodo === 'transferencia') pago_edicion_validar_no_cobrado($p);
    if (!$cambiaArticulo && !$cambiaMonto && !$cambiaMetodo && $cantidadFinal === ($p['cantidad'] !== null ? (int) $p['cantidad'] : null)) throw new RuntimeException('No hay cambios que guardar.');

    $curso = $tipo === 'curso' ? $itemId : null;
    $evento = $tipo === 'evento' ? $itemId : null;
    $producto = $tipo === 'producto' ? $itemId : null;
    $usuarioId = (int) $p['usuario_id'];
    $conn->begin_transaction();
    try {
        $s = $conn->prepare('UPDATE pagos SET curso_id=?, evento_id=?, producto_id=?, monto=?, cantidad=?, metodo_pago=? WHERE id=?');
        $s->bind_param('iiidisi', $curso, $evento, $producto, $monto, $cantidadFinal, $metodo, $pagoId);
        $s->execute();
        $s->close();
        if ($p['estado'] === 'confirmado' && $cambiaArticulo) {
            if ($tipoAntes === 'evento' && $p['evento_id']) {
                // Quita la inscripción al evento anterior si ya no tiene otro pago confirmado ni otra vía (regalo/manual/membresía).
                $s = $conn->prepare("SELECT 1 FROM pagos WHERE usuario_id=? AND evento_id=? AND estado='confirmado' AND id<>? LIMIT 1");
                $s->bind_param('iii', $usuarioId, $p['evento_id'], $pagoId);
                $s->execute();
                $otro = (bool) $s->get_result()->fetch_row();
                $s->close();
                if (!$otro) {
                    $s = $conn->prepare("UPDATE evento_inscripciones SET estado='cancelado' WHERE usuario_id=? AND evento_id=? AND metodo='propio' AND regalo_id IS NULL AND estado='inscrito'");
                    $s->bind_param('ii', $usuarioId, $p['evento_id']);
                    $s->execute();
                    $s->close();
                }
            }
            if ($evento) {
                $s = $conn->prepare("INSERT INTO evento_inscripciones (usuario_id, evento_id, estado) VALUES (?, ?, 'inscrito') ON DUPLICATE KEY UPDATE estado = IF(estado = 'cancelado', 'inscrito', estado)");
                $s->bind_param('ii', $usuarioId, $evento);
                $s->execute();
                $s->close();
            }
        }
        $antes = ['tipo' => $tipoAntes, 'item_id' => $itemAntes, 'articulo' => $articulos[$tipoAntes][$itemAntes]['nombre'] ?? null, 'monto' => (float) $p['monto'], 'cantidad' => $p['cantidad'] !== null ? (int) $p['cantidad'] : null, 'metodo' => $metodoAntes, 'transaccion_id' => $p['transaccion_id']];
        $despues = ['tipo' => $tipo, 'item_id' => $itemId, 'articulo' => $articulos[$tipo][$itemId]['nombre'], 'monto' => $monto, 'cantidad' => $cantidadFinal, 'metodo' => $metodo];
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
    $aviso = '';
    try {
        $aviso = comisiones_recalcular_pago($conn, $pagoId, $adminId);
    } catch (Throwable $e) {
        error_log('pago_editar comisiones: ' . $e->getMessage());
        $aviso = 'El pago se corrigió, pero no se pudieron recalcular las comisiones: revísalas en Comisiones.';
    }
    $ja = json_encode($antes, JSON_UNESCAPED_UNICODE);
    $jd = json_encode($despues, JSON_UNESCAPED_UNICODE);
    $s = $conn->prepare('INSERT INTO pagos_ediciones (pago_id, admin_id, antes, despues, motivo, aviso_comisiones) VALUES (?,?,?,?,?,?)');
    $s->bind_param('iissss', $pagoId, $adminId, $ja, $jd, $motivo, $aviso);
    $s->execute();
    $s->close();

    if (!empty($nuevo['avisar']) && $p['estado'] === 'confirmado' && $cambiaArticulo && function_exists('notificacion_crear')) {
        $slugSql = ['curso' => 'SELECT slug FROM cursos WHERE id=?', 'evento' => 'SELECT slug FROM eventos WHERE id=?', 'producto' => 'SELECT slug FROM productos WHERE id=?'][$tipo];
        $s = $conn->prepare($slugSql);
        $s->bind_param('i', $itemId);
        $s->execute();
        $slug = (string) ($s->get_result()->fetch_row()[0] ?? '');
        $s->close();
        notificacion_crear($usuarioId, 'pago_confirmado', 'Corregimos tu compra', 'Tu pago quedó registrado como «' . $despues['articulo'] . '» y ya tienes acceso.', BASE_URL . '/index.php?action=' . $tipo . '&slug=' . urlencode($slug));
    }
    $mensaje = 'Compra corregida: ' . ($cambiaArticulo ? '«' . ($antes['articulo'] ?? '—') . '» → «' . $despues['articulo'] . '»' : '«' . $despues['articulo'] . '»') . ($cambiaMonto ? ', $' . number_format($antes['monto'], 2) . ' → $' . number_format($monto, 2) : '') . ($cambiaMetodo ? ', pagado con ' . pago_edicion_metodo_texto($metodoAntes) . ' → ' . pago_edicion_metodo_texto($metodo) : '') . '.';
    return ['mensaje' => $mensaje, 'aviso' => $aviso];
}

function pago_edicion_metodo_texto(string $m): string
{
    return $m === 'stripe' ? 'tarjeta (Stripe)' : 'transferencia';
}

/**
 * Antes de marcar como transferencia un pago registrado con tarjeta: si Stripe
 * sí cobró ese intento, no se permite (sería ocultar un cobro real; si además
 * pagó por transferencia hay doble pago y toca reembolsar uno).
 */
function pago_edicion_validar_no_cobrado(array $p): void
{
    $id = trim((string) $p['transaccion_id']);
    if (!str_starts_with($id, 'pi_')) return;
    require_once __DIR__ . '/pagos/stripe_helper.php';
    $llave = (($p['modo'] ?? 'live') === 'prueba' && defined('STRIPE_SECRET_KEY_PRUEBA') && config_esta_lista(STRIPE_SECRET_KEY_PRUEBA)) ? STRIPE_SECRET_KEY_PRUEBA : STRIPE_SECRET_KEY;
    try {
        $r = stripe_api('GET', 'payment_intents/' . rawurlencode($id) . '?expand[]=latest_charge', [], $llave);
    } catch (Throwable $e) {
        throw new RuntimeException('No se pudo comprobar en Stripe si este pago se cobró con tarjeta. Intenta de nuevo en un momento.');
    }
    if (!$r['ok'] || ($r['data']['status'] ?? '') !== 'succeeded') return;
    $c = is_array($r['data']['latest_charge'] ?? null) ? $r['data']['latest_charge'] : [];
    if ((int) ($c['amount_refunded'] ?? 0) >= (int) ($c['amount'] ?? 1)) return; // ya reembolsado completo
    $tarjeta = trim(ucfirst((string) ($c['payment_method_details']['card']['brand'] ?? '')) . (isset($c['payment_method_details']['card']['last4']) ? ' •••• ' . $c['payment_method_details']['card']['last4'] : ''));
    throw new RuntimeException('Stripe SÍ cobró este pago: $' . number_format(((int) $r['data']['amount']) / 100, 2) . ' con tarjeta' . ($tarjeta !== '' ? ' ' . $tarjeta : '') . ' el ' . date('d/m/Y H:i', (int) $r['data']['created']) . '. No se puede marcar como transferencia. Si además pagó por transferencia, hay doble pago: reembolsa uno desde Stripe.');
}

/** Últimas ediciones de un pago (para mostrar en la fila). */
function pagos_ediciones_de(mysqli $conn, array $pagoIds): array
{
    pagos_edicion_asegurar_esquema($conn);
    $pagoIds = array_values(array_filter(array_map('intval', $pagoIds)));
    if (!$pagoIds) return [];
    $res = [];
    foreach ($conn->query('SELECT e.*, u.username_cache admin FROM pagos_ediciones e LEFT JOIN usuarios_perfil u ON u.id=e.admin_id WHERE e.pago_id IN (' . implode(',', $pagoIds) . ') ORDER BY e.id DESC') as $e) $res[(int) $e['pago_id']][] = $e;
    return $res;
}

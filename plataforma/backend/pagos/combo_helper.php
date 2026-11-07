<?php
// Combo Membresía + Evento/Curso: cuando alguien sin membresía compra un
// evento/curso marcado incluido_membresia=1, checkout.php le ofrece comprar
// la membresía junto con ese evento/curso en el mismo pago (una Subscription
// real de Stripe, recurrente — ver checkout_combo_iniciar.php). El vínculo
// evento/curso↔suscripción no se guarda en ninguna columna nueva de
// membresia_suscripciones: vive en el metadata de Stripe (de la línea de
// invoice item, o de la propia Subscription como respaldo), y solo hace
// falta leerlo una vez, en la ventana entre "se creó la Subscription" y "se
// confirma el primer pago" — de ahí en adelante ya no importa.
require_once __DIR__ . '/stripe_helper.php';
require_once __DIR__ . '/../ofertas.php';

/**
 * Conserva la relación entre el PaymentIntent individual que se reemplazó
 * y la Subscription del combo. El estado técnico del intento permanece
 * pendiente para que un webhook tardío no pierda su referencia, pero el
 * admin puede presentarlo como contenido adquirido dentro del combo.
 */
function pagos_combo_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    $listo = true;

    $columnas = [];
    $resultado = $conn->query('SHOW COLUMNS FROM pagos');
    while ($resultado && ($fila = $resultado->fetch_assoc())) $columnas[$fila['Field']] = true;
    if (empty($columnas['combo_suscripcion_id'])) {
        $conn->query("ALTER TABLE pagos ADD COLUMN combo_suscripcion_id VARCHAR(191) NULL AFTER transaccion_id");
    }
    if (empty($columnas['combo_monto_total'])) {
        $conn->query("ALTER TABLE pagos ADD COLUMN combo_monto_total DECIMAL(10,2) NULL AFTER combo_suscripcion_id");
    }
}

function vincular_intento_individual_con_combo(
    mysqli $conn,
    int $usuarioId,
    string $tipo,
    int $itemId,
    ?string $paymentIntentIndividual,
    string $subscriptionId,
    string $modo,
    float $montoTotal
): void {
    if (!$paymentIntentIndividual || !str_starts_with($paymentIntentIndividual, 'pi_')) return;

    $columnas = ['curso' => 'curso_id', 'evento' => 'evento_id'];
    $columna = $columnas[$tipo] ?? null;
    if (!$columna || !str_starts_with($subscriptionId, 'sub_')) return;

    pagos_combo_asegurar_esquema($conn);
    $stmt = $conn->prepare(
        "UPDATE pagos SET combo_suscripcion_id = ?, combo_monto_total = ?
         WHERE usuario_id = ? AND {$columna} = ? AND transaccion_id = ?
           AND metodo_pago = 'stripe' AND modo = ? AND estado = 'pendiente'"
    );
    $stmt->bind_param('sdiiss', $subscriptionId, $montoTotal, $usuarioId, $itemId, $paymentIntentIndividual, $modo);
    $stmt->execute();
    $stmt->close();
}

/**
 * Une la fila técnica del PaymentIntent sustituido y la suscripción en un
 * único movimiento administrativo. La fila `pagos` no se borra: conserva la
 * referencia que necesitan Stripe, webhook y auditoría.
 */
function pagos_combinar_movimientos(array $pagos, array $membresiasPagos): array
{
    $membresiasPorSubscription = [];
    foreach ($membresiasPagos as $indice => $suscripcion) {
        $subscriptionId = trim((string) ($suscripcion['stripe_subscription_id'] ?? ''));
        if ($subscriptionId !== '') $membresiasPorSubscription[$subscriptionId] = $indice;
    }

    $pagosVisibles = [];
    $contenidoPorCombo = [];
    foreach ($pagos as $pago) {
        $subscriptionId = trim((string) ($pago['combo_suscripcion_id'] ?? ''));
        if ($subscriptionId !== '' && isset($membresiasPorSubscription[$subscriptionId])) {
            $contenidoPorCombo[$subscriptionId] = $pago;
            continue;
        }
        $pago['origen'] = 'pago';
        $pagosVisibles[] = $pago;
    }

    foreach ($membresiasPagos as $suscripcion) {
        $subscriptionId = trim((string) ($suscripcion['stripe_subscription_id'] ?? ''));
        $contenido = $contenidoPorCombo[$subscriptionId] ?? null;
        $suscripcion['origen'] = 'membresia';
        $suscripcion['tipo'] = $contenido ? 'Combo' : 'Membresía';
        $suscripcion['cantidad'] = null;
        $suscripcion['metodo_pago'] = $suscripcion['metodo'];
        $suscripcion['direccion_envio'] = null;
        $suscripcion['curso_id'] = null;
        $suscripcion['evento_id'] = null;
        $suscripcion['producto_id'] = null;
        if ($contenido) {
            $suscripcion['es_combo'] = true;
            $suscripcion['articulo'] .= ' + ' . (string) $contenido['articulo'];
            if ($contenido['combo_monto_total'] !== null) {
                $suscripcion['monto'] = (float) $contenido['combo_monto_total'];
            }
        }
        $pagosVisibles[] = $suscripcion;
    }

    return $pagosVisibles;
}

/**
 * Calcula el desglose del combo sin crear todavía ningún objeto en Stripe.
 *
 * checkout.php lo usa para mostrar los importes en cuanto se elige el combo;
 * checkout_combo_iniciar.php reutiliza exactamente el mismo cálculo al crear
 * la suscripción. Así la vista no depende de que Stripe responda y el importe
 * mostrado nunca se separa del que finalmente se cobra.
 */
function resolver_precios_combo_membresia(
    mysqli $conn,
    array $item,
    array $membresia,
    array $usuario,
    ?string $codigoCupon = null
): array {
    $precioItem = (float) $item['precio_final'];
    $descuentoMiembroPct = (float) ($item['descuento_miembro_pct'] ?? 0);

    if ($item['incluido_membresia'] === true) {
        $precioItem = 0.0;
    } elseif ($descuentoMiembroPct > 0) {
        $precioMiembro = round(
            (float) $item['precio_regular'] * (1 - $descuentoMiembroPct / 100),
            2
        );
        // Conserva una promoción pública si resulta mejor que el descuento de
        // miembro. El cupón del combo solo corresponde a la membresía.
        $precioItem = min($precioItem, max(0.0, $precioMiembro));
    }

    $ofertaMembresia = resolver_oferta($conn, 'membresia', [
        'id' => (int) $membresia['id'],
        'precio' => (float) $membresia['precio'],
        'gratuito' => false,
        'incluido_membresia' => false,
        'solo_miembros' => false,
        'descuento_miembro_pct' => null,
        'ya_tiene_acceso' => false,
    ], $usuario, $codigoCupon);

    return [
        'oferta_membresia' => $ofertaMembresia,
        'precio_membresia_regular' => (float) $ofertaMembresia['precio_regular'],
        'precio_membresia_final' => (float) $ofertaMembresia['precio_final'],
        'precio_item_regular' => (float) $item['precio_regular'],
        'precio_item' => $precioItem,
        'item_descuento_pct' => $descuentoMiembroPct > 0 ? $descuentoMiembroPct : null,
        'precio_total' => round((float) $ofertaMembresia['precio_final'] + $precioItem, 2),
    ];
}

/**
 * Lee de la factura (payload de invoice.paid, o la respuesta de un GET a
 * /invoices) si trae la línea de invoice item del combo — camino barato, sin
 * llamar a Stripe otra vez. Si no aparece ahí (por ejemplo, alguna versión de
 * la API que no exponga metadata de línea en el payload del evento), cae a
 * un GET a la Subscription, que sí trae el metadata completo.
 *
 * Devuelve ['tipo' => 'evento'|'curso', 'item_id' => int] o null si esta
 * factura no es de un combo.
 */
function extraer_combo_metadata_de_invoice(array $factura, string $subscriptionId, ?string $llave = null): ?array
{
    foreach ($factura['lines']['data'] ?? [] as $linea) {
        $tipo = $linea['metadata']['tipo_combo_item'] ?? null;
        $itemId = $linea['metadata']['combo_item_id'] ?? null;
        if ($tipo && $itemId) {
            return ['tipo' => $tipo, 'item_id' => (int) $itemId];
        }
    }

    $resSub = stripe_api('GET', 'subscriptions/' . urlencode($subscriptionId), [], $llave);
    if ($resSub['ok'] && ($resSub['data']['metadata']['combo'] ?? '') === '1') {
        $tipo = $resSub['data']['metadata']['combo_tipo'] ?? null;
        $itemId = $resSub['data']['metadata']['combo_item_id'] ?? null;
        if ($tipo && $itemId) {
            return ['tipo' => $tipo, 'item_id' => (int) $itemId];
        }
    }

    return null;
}

/**
 * Inscribe al usuario en el evento/curso del combo — mismo patrón ya usado
 * en checkout.php/stripe_webhook.php para un evento comprado suelto
 * (ON DUPLICATE KEY UPDATE, revive una inscripción cancelada). curso_inscripciones
 * no tiene columna estado, solo UNIQUE KEY (usuario_id, curso_id), así que ahí
 * basta INSERT IGNORE.
 */
function activar_combo_inscripcion(mysqli $conn, int $usuarioId, string $tipo, int $itemId): void
{
    if ($tipo === 'evento') {
        $stmt = $conn->prepare(
            "INSERT INTO evento_inscripciones (usuario_id, evento_id, estado) VALUES (?, ?, 'inscrito')
             ON DUPLICATE KEY UPDATE estado = IF(estado = 'cancelado', 'inscrito', estado)"
        );
        $stmt->bind_param('ii', $usuarioId, $itemId);
        $stmt->execute();
        $stmt->close();
    } elseif ($tipo === 'curso') {
        $stmt = $conn->prepare('INSERT IGNORE INTO curso_inscripciones (usuario_id, curso_id) VALUES (?, ?)');
        $stmt->bind_param('ii', $usuarioId, $itemId);
        $stmt->execute();
        $stmt->close();
    }
}

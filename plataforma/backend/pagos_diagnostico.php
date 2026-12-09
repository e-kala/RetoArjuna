<?php
/**
 * Por qué no se completó una compra con tarjeta (Admin → Pagos de un usuario).
 * Consulta a Stripe el intento de pago (pi_…) o la suscripción (sub_…) y lo
 * traduce a una frase para el admin: tarjeta rechazada y por qué, abandonó
 * antes de pagar, faltó la verificación del banco, ficha OXXO sin pagar, etc.
 * Se guarda en pagos_stripe_diagnostico para no llamar a Stripe en cada carga:
 * los estados finales no se vuelven a consultar y los demás cada 30 minutos.
 */
require_once __DIR__ . '/pagos/stripe_helper.php';

const PAGO_DIAG_MAX_CONSULTAS = 12; // consultas nuevas a Stripe por carga de página

function pago_diag_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    $listo = true;
    $conn->query("CREATE TABLE IF NOT EXISTS pagos_stripe_diagnostico (clave VARCHAR(191) NOT NULL PRIMARY KEY, texto VARCHAR(500) NOT NULL, final TINYINT(1) NOT NULL DEFAULT 0, consultado_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** Motivo de rechazo de Stripe (decline_code / code) en palabras. */
function pago_diag_rechazo(array $err): string
{
    $mapa = [
        'insufficient_funds' => 'fondos insuficientes',
        'generic_decline' => 'el banco rechazó la tarjeta sin dar motivo',
        'card_declined' => 'el banco rechazó la tarjeta',
        'do_not_honor' => 'el banco rechazó la tarjeta (no autorizada)',
        'expired_card' => 'la tarjeta está vencida',
        'incorrect_cvc' => 'el código de seguridad (CVC) es incorrecto',
        'invalid_cvc' => 'el código de seguridad (CVC) es incorrecto',
        'incorrect_number' => 'el número de tarjeta es incorrecto',
        'invalid_expiry_month' => 'la fecha de vencimiento es incorrecta',
        'invalid_expiry_year' => 'la fecha de vencimiento es incorrecta',
        'lost_card' => 'la tarjeta está reportada como perdida',
        'stolen_card' => 'la tarjeta está reportada como robada',
        'fraudulent' => 'Stripe lo bloqueó por posible fraude',
        'pickup_card' => 'el banco pidió retener la tarjeta',
        'restricted_card' => 'la tarjeta tiene restricciones',
        'card_not_supported' => 'la tarjeta no acepta este tipo de compra',
        'currency_not_supported' => 'la tarjeta no acepta pagos en pesos',
        'transaction_not_allowed' => 'el banco no permite esta transacción',
        'not_permitted' => 'el banco no permite esta transacción',
        'withdrawal_count_limit_exceeded' => 'superó el límite de la tarjeta',
        'card_velocity_exceeded' => 'superó el límite de la tarjeta',
        'authentication_required' => 'el banco pidió autenticación y no se completó',
        'processing_error' => 'error al procesar la tarjeta; puede reintentar',
        'try_again_later' => 'el banco pidió reintentar más tarde',
        'payment_intent_authentication_failure' => 'no pasó la verificación del banco (3D Secure)',
        'call_issuer' => 'el banco pide que la persona lo llame',
    ];
    $texto = $mapa[(string) ($err['decline_code'] ?? '')] ?? $mapa[(string) ($err['code'] ?? '')] ?? rtrim(trim((string) ($err['message'] ?? '')), '.');
    return $texto !== '' ? $texto : 'motivo no especificado por el banco';
}

/** Traduce un PaymentIntent a [texto, final]. */
function pago_diag_de_intent(array $pi): array
{
    $estado = (string) ($pi['status'] ?? '');
    $err = $pi['last_payment_error'] ?? null;
    $tipo = (string) ($pi['next_action']['type'] ?? '');
    switch ($estado) {
        case 'succeeded':
            return ['Stripe SÍ cobró este pago, pero aquí sigue sin confirmar: revisa el webhook o confírmalo tras verificar en Stripe.', true];
        case 'canceled':
            $r = ['abandoned' => 'nadie lo completó y se canceló', 'automatic' => 'Stripe lo canceló por vencimiento', 'requested_by_customer' => 'la persona lo canceló', 'duplicate' => 'era un intento duplicado', 'fraudulent' => 'se canceló por posible fraude', 'failed_invoice' => 'la factura no se pagó', 'void_invoice' => 'la factura se anuló'][(string) ($pi['cancellation_reason'] ?? '')] ?? 'se canceló';
            return ['Intento cancelado: ' . $r . '.', true];
        case 'processing':
            return ['El banco aún está procesando el cobro.', false];
        case 'requires_action':
            if ($tipo === 'oxxo_display_details') {
                $vence = (int) ($pi['next_action']['oxxo_display_details']['expires_after'] ?? 0);
                return ['Generó una ficha OXXO y aún no la paga' . ($vence ? ' (vence el ' . date('d/m/Y', $vence) . ')' : '') . '.', false];
            }
            return ['Le faltó completar la verificación del banco (3D Secure) y no terminó el pago.', false];
        case 'requires_confirmation':
            return ['Capturó sus datos pero no confirmó el pago.', false];
        case 'requires_payment_method':
            if ($err) {
                $tarjeta = trim(ucfirst((string) ($err['payment_method']['card']['brand'] ?? '')) . ' ' . (isset($err['payment_method']['card']['last4']) ? '•••• ' . $err['payment_method']['card']['last4'] : ''));
                return ['Tarjeta rechazada' . ($tarjeta !== '' ? ' (' . $tarjeta . ')' : '') . ': ' . pago_diag_rechazo($err) . '. No volvió a intentar.', false];
            }
            return ['Abrió el pago pero no llegó a enviar los datos de su tarjeta (abandonó el checkout).', false];
    }
    return ['Estado en Stripe: ' . ($estado ?: 'desconocido') . '.', false];
}

/** Traduce una suscripción (membresía o compra combinada) a [texto, final]. */
function pago_diag_de_suscripcion(array $sub): array
{
    $estado = (string) ($sub['status'] ?? '');
    $inv = is_array($sub['latest_invoice'] ?? null) ? $sub['latest_invoice'] : [];
    if ($estado === 'incomplete_expired') return ['Nunca se pagó el primer cobro y Stripe la expiró a las 23 horas.', true];
    if ($estado === 'incomplete') return ['La suscripción quedó incompleta: el primer cobro no se ha pagado' . (!empty($inv['attempt_count']) ? ' (' . (int) $inv['attempt_count'] . ' intento(s))' : '') . '.', false];
    if ($estado === 'active' || $estado === 'trialing') return ['Stripe tiene la suscripción ACTIVA, pero aquí sigue pendiente: revisa el webhook.', false];
    if ($estado === 'canceled') return ['La suscripción se canceló en Stripe.', true];
    if ($estado === 'past_due' || $estado === 'unpaid') return ['Hay cobros sin pagar en Stripe (' . $estado . ').', false];
    return ['Estado en Stripe: ' . ($estado ?: 'desconocido') . '.', false];
}

/**
 * Motivo legible de que no se completara una compra con tarjeta, o null si
 * no aplica (no es Stripe o no está pendiente). Usa la caché cuando puede.
 */
function pago_diag_motivo(mysqli $conn, array $p): ?string
{
    static $consultas = 0;
    if (($p['metodo_pago'] ?? '') !== 'stripe' || ($p['estado'] ?? '') !== 'pendiente') return null;
    $id = trim((string) ($p['combo_suscripcion_id'] ?? '')) ?: trim((string) ($p['stripe_subscription_id'] ?? '')) ?: trim((string) ($p['transaccion_id'] ?? ''));
    if ($id === '') return 'No llegó a crearse el cobro en Stripe: la persona salió antes de abrir el formulario de pago.';
    $esSub = str_starts_with($id, 'sub_');
    if (!$esSub && !str_starts_with($id, 'pi_')) return null;
    pago_diag_asegurar_esquema($conn);
    $s = $conn->prepare('SELECT texto, final, consultado_at FROM pagos_stripe_diagnostico WHERE clave=?');
    $s->bind_param('s', $id);
    $s->execute();
    $c = $s->get_result()->fetch_assoc();
    $s->close();
    if ($c && ((int) $c['final'] || strtotime((string) $c['consultado_at']) > time() - 1800)) return $c['texto'];
    if ($consultas >= PAGO_DIAG_MAX_CONSULTAS) return $c['texto'] ?? 'Abre el enlace de Stripe para ver el detalle (recarga la página para consultarlo aquí).';
    $consultas++;
    $llave = (($p['modo'] ?? 'live') === 'prueba' && defined('STRIPE_SECRET_KEY_PRUEBA') && config_esta_lista(STRIPE_SECRET_KEY_PRUEBA)) ? STRIPE_SECRET_KEY_PRUEBA : STRIPE_SECRET_KEY;
    $ruta = $esSub ? 'subscriptions/' . rawurlencode($id) . '?expand[]=latest_invoice' : 'payment_intents/' . rawurlencode($id) . '?expand[]=last_payment_error.payment_method';
    try {
        $r = stripe_api('GET', $ruta, [], $llave);
    } catch (Throwable $e) {
        return $c['texto'] ?? 'No se pudo consultar Stripe en este momento.';
    }
    if ($r['status'] === 404) {
        [$texto, $final] = ['Stripe no tiene este intento (se creó en otro modo o ya no existe).', true];
    } elseif (!$r['ok']) {
        return $c['texto'] ?? 'No se pudo consultar Stripe en este momento.';
    } else {
        [$texto, $final] = $esSub ? pago_diag_de_suscripcion($r['data']) : pago_diag_de_intent($r['data']);
    }
    $texto = mb_substr($texto, 0, 500);
    $f = $final ? 1 : 0;
    $s = $conn->prepare('INSERT INTO pagos_stripe_diagnostico (clave, texto, final, consultado_at) VALUES (?,?,?,NOW()) ON DUPLICATE KEY UPDATE texto=VALUES(texto), final=VALUES(final), consultado_at=NOW()');
    $s->bind_param('ssi', $id, $texto, $f);
    $s->execute();
    $s->close();
    return $texto;
}

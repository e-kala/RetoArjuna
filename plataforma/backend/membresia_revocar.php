<?php
// Revocar una membresía desde el admin (Usuarios y Usuarios → Ver perfil).
//
// Antes «Quitar» solo ponía estado='cancelada' en la base: si la membresía era
// de Stripe, Stripe seguía cobrando y el webhook (invoice.paid →
// UPDATE … SET estado='activa' WHERE stripe_subscription_id=…) la reactivaba en
// la siguiente renovación. Ahora, si es de Stripe, primero se cancela allá
// (DELETE /subscriptions/{id}: corta en ese momento, sin más cobros) y solo si
// Stripe lo confirma se marca cancelada aquí.
require_once __DIR__ . '/pagos/stripe_suscripcion_sync.php';

/**
 * @return array{ok: bool, mensaje: string}
 */
function membresia_revocar(mysqli $conn, int $suscripcionId, int $usuarioId): array
{
    $stmt = $conn->prepare('SELECT id, metodo, modo, estado, stripe_subscription_id FROM membresia_suscripciones WHERE id = ? AND usuario_id = ?');
    $stmt->bind_param('ii', $suscripcionId, $usuarioId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$fila) return ['ok' => false, 'mensaje' => 'No se encontró esa membresía.'];

    $subId = trim((string) ($fila['stripe_subscription_id'] ?? ''));
    $enStripe = '';
    if ($subId !== '') {
        $llave = membresia_stripe_llave((string) ($fila['modo'] ?? 'live'));
        if (!$llave) return ['ok' => false, 'mensaje' => 'No se pudo cancelar en Stripe (falta la llave de ' . ($fila['modo'] === 'prueba' ? 'prueba' : 'producción') . '). No se cambió nada.'];
        // Filas viejas guardaron el id del item («si_…») en vez del de la suscripción.
        if (str_starts_with($subId, 'si_')) {
            $item = stripe_api('GET', 'subscription_items/' . rawurlencode($subId), [], $llave);
            $subId = $item['ok'] ? (string) ($item['data']['subscription'] ?? '') : '';
        }
        if ($subId !== '') {
            $res = stripe_api('DELETE', 'subscriptions/' . rawurlencode($subId), [], $llave);
            $yaNoExiste = !$res['ok'] && (int) ($res['status'] ?? 0) === 404;
            $yaCancelada = !$res['ok'] && stripos((string) json_encode($res['data'] ?? ''), 'canceled') !== false;
            if (!$res['ok'] && !$yaNoExiste && !$yaCancelada) {
                return ['ok' => false, 'mensaje' => 'Stripe no permitió cancelar la suscripción, así que no se cambió nada. Revísala en el panel de Stripe.'];
            }
            $enStripe = $res['ok'] ? ' También se canceló el cobro en Stripe.' : ' En Stripe ya estaba cancelada.';
        }
    }

    $stmt = $conn->prepare("UPDATE membresia_suscripciones SET estado = 'cancelada', renovacion_automatica = 0 WHERE id = ? AND usuario_id = ?");
    $stmt->bind_param('ii', $suscripcionId, $usuarioId);
    $stmt->execute();
    $stmt->close();
    return ['ok' => true, 'mensaje' => 'Membresía revocada.' . $enStripe];
}

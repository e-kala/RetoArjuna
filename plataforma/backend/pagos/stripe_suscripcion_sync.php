<?php
// Sincronización de membresías de Stripe con la base (2026-12-03).
//
// Por qué existe: la cuenta de Stripe usa la API 2026-02-25.clover, donde una
// factura (invoice) ya NO trae `subscription` en el primer nivel — viene en
// `parent.subscription_details.subscription`. El webhook leía solo el campo
// viejo, así que ignoraba TODAS las renovaciones: periodo_actual_fin se quedaba
// en el primer mes y miembros al corriente perdían el acceso (p. ej. el botón
// «Acceder con mi membresía» desaparecía aunque Stripe siguiera cobrando).
//
// Tres defensas, todas con estas funciones:
//   1. stripe_factura_subscription_id(): lee la suscripción de una factura en
//      cualquier versión de la API (la usa stripe_webhook.php).
//   2. membresia_stripe_reparar_usuario(): red de seguridad en
//      usuario_tiene_membresia_activa() (backend/auth.php) — si alguien con una
//      suscripción de Stripe «activa» aparece vencido, se le pregunta a Stripe
//      en ese momento y se corrige; máximo una consulta cada 10 min por fila.
//   3. membresia_stripe_sincronizar_todas(): botón «Sincronizar con Stripe» en
//      Admin → Membresías.
require_once __DIR__ . '/stripe_helper.php';

/** Id de suscripción de una factura de Stripe, sea cual sea la versión de la API. */
function stripe_factura_subscription_id(array $factura): string
{
    $candidatos = [
        $factura['subscription'] ?? null,
        $factura['parent']['subscription_details']['subscription'] ?? null,
        $factura['lines']['data'][0]['parent']['subscription_item_details']['subscription'] ?? null,
        $factura['lines']['data'][0]['subscription'] ?? null,
    ];
    foreach ($candidatos as $c) {
        if (is_array($c)) $c = $c['id'] ?? null; // por si viene expandida
        if (is_string($c) && $c !== '') return $c;
    }
    return '';
}

/** Fin del periodo actual de una suscripción (en la API nueva vive en cada item). */
function stripe_subscription_fin(array $sub): ?int
{
    $fin = $sub['current_period_end'] ?? ($sub['items']['data'][0]['current_period_end'] ?? null);
    return $fin ? (int) $fin : null;
}

function membresia_stripe_llave(string $modo): ?string
{
    if ($modo === 'prueba') {
        return defined('STRIPE_SECRET_KEY_PRUEBA') && config_esta_lista(STRIPE_SECRET_KEY_PRUEBA) ? STRIPE_SECRET_KEY_PRUEBA : null;
    }
    return defined('STRIPE_SECRET_KEY') && config_esta_lista(STRIPE_SECRET_KEY) ? STRIPE_SECRET_KEY : null;
}

/**
 * Trae de Stripe el estado real de una fila de membresia_suscripciones
 * (metodo='stripe') y lo guarda. Devuelve true si queda con acceso, false si
 * no, o null si no se pudo consultar (sin llave, error de red…), en cuyo caso
 * no toca nada.
 */
function membresia_stripe_sincronizar(mysqli $conn, array $fila, string $origen = 'manual'): ?bool
{
    $llave = membresia_stripe_llave((string) ($fila['modo'] ?? 'live'));
    $subId = (string) ($fila['stripe_subscription_id'] ?? '');
    if (!$llave || $subId === '') return null;

    // Filas viejas guardaron el id del item («si_…») en vez del de la suscripción.
    if (str_starts_with($subId, 'si_')) {
        $item = stripe_api('GET', 'subscription_items/' . rawurlencode($subId), [], $llave);
        $subId = $item['ok'] ? (string) ($item['data']['subscription'] ?? '') : '';
        if ($subId === '') return null;
    }

    $res = stripe_api('GET', 'subscriptions/' . rawurlencode($subId), [], $llave);
    if (!$res['ok']) {
        if (($res['status'] ?? 0) !== 404) return null;
        $estadoNuevo = 'vencida';
        $finNuevo = $fila['periodo_actual_fin'];
        $renovacion = 0;
    } else {
        $sub = $res['data'];
        // Se renueva sola mientras siga activa y la persona no la haya
        // cancelado para el fin del periodo (así se pinta 🔁 en el admin).
        $renovacion = in_array($sub['status'] ?? '', ['active', 'trialing'], true) && empty($sub['cancel_at_period_end']) && empty($sub['cancel_at']) ? 1 : 0;
        $fin = stripe_subscription_fin($sub);
        $status = (string) ($sub['status'] ?? '');
        if (in_array($status, ['active', 'trialing'], true) && $fin) {
            $estadoNuevo = 'activa';
            $finNuevo = date('Y-m-d H:i:s', $fin);
        } elseif ($status === 'canceled') {
            $estadoNuevo = 'cancelada';
            $finNuevo = $fin ? date('Y-m-d H:i:s', $fin) : $fila['periodo_actual_fin'];
        } elseif (in_array($status, ['unpaid', 'paused', 'incomplete_expired'], true)) {
            $estadoNuevo = 'vencida';
            $finNuevo = $fila['periodo_actual_fin'];
        } else {
            // past_due / incomplete: Stripe sigue reintentando el cobro; no se
            // regala acceso, pero tampoco se cambia el estado. Solo se marca
            // la consulta (updated_at) para no repetirla en cada página.
            $stmt = $conn->prepare('UPDATE membresia_suscripciones SET updated_at = NOW() WHERE id = ?');
            $stmt->bind_param('i', $fila['id']);
            $stmt->execute();
            $stmt->close();
            return false;
        }
    }

    $stmt = $conn->prepare('UPDATE membresia_suscripciones SET estado = ?, periodo_actual_fin = ?, stripe_subscription_id = ?, renovacion_automatica = ?, updated_at = NOW() WHERE id = ?');
    $stmt->bind_param('sssii', $estadoNuevo, $finNuevo, $subId, $renovacion, $fila['id']);
    $stmt->execute();
    $stmt->close();
    if (($fila['estado'] ?? '') !== $estadoNuevo || ($fila['periodo_actual_fin'] ?? null) !== $finNuevo) {
        ra_registrar_error_suave('Membresía ' . $fila['id'] . ' sincronizada con Stripe (' . $origen . '): ' . ($fila['estado'] ?? '?') . '→' . $estadoNuevo . ', fin ' . ($fila['periodo_actual_fin'] ?? 'NULL') . '→' . ($finNuevo ?? 'NULL'));
        // Bitácora: la revisión semanal la usa para detectar renovaciones que
        // el webhook NO registró (una fila vencida que Stripe da por pagada).
        membresia_stripe_bitacora_esquema($conn);
        $antesEstado = (string) ($fila['estado'] ?? '');
        $antesFin = $fila['periodo_actual_fin'] ?? null;
        $stmt = $conn->prepare('INSERT INTO membresia_sincronizaciones (suscripcion_id, origen, antes_estado, antes_fin, despues_estado, despues_fin) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('isssss', $fila['id'], $origen, $antesEstado, $antesFin, $estadoNuevo, $finNuevo);
        $stmt->execute();
        $stmt->close();
    }
    return $estadoNuevo === 'activa' && $finNuevo !== null && strtotime($finNuevo) >= time();
}

function membresia_stripe_bitacora_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    $conn->query("CREATE TABLE IF NOT EXISTS membresia_sincronizaciones (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        suscripcion_id INT UNSIGNED NOT NULL,
        origen VARCHAR(20) NOT NULL,
        antes_estado VARCHAR(20) NOT NULL,
        antes_fin DATETIME NULL,
        despues_estado VARCHAR(20) NOT NULL,
        despues_fin DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_creada (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $listo = true;
}

/**
 * Registro informativo en logs/errores.log. NO usa ra_registrar_error(): esa
 * función responde HTTP 500 e imprime un <script> en la página, pensado para
 * errores reales — aquí se llama desde páginas normales y desde el webhook.
 */
function ra_registrar_error_suave(string $mensaje): void
{
    $archivo = defined('RA_ERROR_LOG_FILE') ? RA_ERROR_LOG_FILE : __DIR__ . '/../../../logs/errores.log';
    @file_put_contents($archivo, '[' . date('Y-m-d H:i:s') . '] ' . $mensaje . "\n", FILE_APPEND | LOCK_EX);
}

/**
 * Red de seguridad para usuario_tiene_membresia_activa(): si el usuario tiene
 * suscripciones de Stripe que la base da por vencidas pero que nunca se
 * marcaron así (estado activa/gracia con fecha pasada), se consulta Stripe.
 * Cada fila se consulta como máximo una vez cada 10 minutos.
 */
function membresia_stripe_reparar_usuario(mysqli $conn, int $usuarioId): bool
{
    $stmt = $conn->prepare(
        "SELECT id, estado, modo, stripe_subscription_id, periodo_actual_fin
         FROM membresia_suscripciones
         WHERE usuario_id = ? AND metodo = 'stripe' AND estado IN ('activa', 'gracia')
           AND stripe_subscription_id IS NOT NULL AND stripe_subscription_id <> ''
           AND periodo_actual_fin < NOW()
           AND updated_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE)"
    );
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $activa = false;
    foreach ($filas as $fila) {
        if (membresia_stripe_sincronizar($conn, $fila, 'acceso') === true) $activa = true;
    }
    return $activa;
}

/**
 * Sincroniza todas las membresías de Stripe que dan o dicen dar acceso
 * (activa/gracia, incluidas las que nunca recibieron fecha de fin).
 * Devuelve ['revisadas' => n, 'activas' => n, 'sin_acceso' => n, 'error' => n].
 */
function membresia_stripe_sincronizar_todas(mysqli $conn, string $origen = 'manual'): array
{
    $filas = $conn->query(
        "SELECT id, estado, modo, stripe_subscription_id, periodo_actual_fin
         FROM membresia_suscripciones
         WHERE metodo = 'stripe' AND estado IN ('activa', 'gracia')
           AND stripe_subscription_id IS NOT NULL AND stripe_subscription_id <> ''"
    )->fetch_all(MYSQLI_ASSOC);
    $r = ['revisadas' => 0, 'activas' => 0, 'sin_acceso' => 0, 'error' => 0];
    foreach ($filas as $fila) {
        $r['revisadas']++;
        $ok = membresia_stripe_sincronizar($conn, $fila, $origen);
        if ($ok === true) $r['activas']++;
        elseif ($ok === false) $r['sin_acceso']++;
        else $r['error']++;
    }
    return $r;
}

<?php
// Revisión semanal de membresías y de Stripe (2026-12-03).
//
// Nació del bug de diciembre 2026: Stripe cambió el formato de sus facturas
// (API 2026-02-25.clover) y el webhook dejó de registrar renovaciones durante
// meses sin que nadie se enterara. Esta revisión lo detecta en días, no meses:
//
//   1. Versión de la API: si los eventos de Stripe llegan con una versión
//      distinta de STRIPE_API_VERSION_VALIDADA → alerta (revisar changelog).
//   2. Formato de facturas: cada invoice.paid reciente debe dejar leer su
//      suscripción con stripe_factura_subscription_id() → si no, alerta.
//   3. Entregas del webhook: eventos con avisos pendientes (Stripe no pudo
//      entregarlos) → alerta.
//   4. Renovaciones perdidas: sincroniza con Stripe todas las membresías con
//      tarjeta; si alguna estaba vencida en la base pero Stripe la da por
//      pagada (o la red de seguridad tuvo que repararla esta semana) → alerta,
//      porque significa que el webhook no la registró.
//   5. Caducidad de membresías manuales/transferencia: las que ya pasaron su
//      fecha se marcan «vencida» (antes seguían diciendo «activa» aunque ya no
//      daban acceso), y se listan las que vencen en los próximos 7 días.
//
// Se ejecuta sola: _footer.php del admin la dispara en segundo plano cuando
// han pasado 7 días desde la última (no depende de un cron del hosting), y
// también con «Revisar ahora» en Admin → Membresías o por CLI:
//   /usr/bin/php .../plataforma/backend/revision_membresias_ejecutar.php
// Si hay alertas, avisa a los admins (campana + correo).
require_once __DIR__ . '/pagos/stripe_suscripcion_sync.php';

const REVISION_MEMBRESIAS_DIAS = 7;

function revision_membresias_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    $conn->query("CREATE TABLE IF NOT EXISTS revisiones_periodicas (
        clave VARCHAR(50) NOT NULL PRIMARY KEY,
        ultima_ejecucion DATETIME NULL,
        estado VARCHAR(10) NOT NULL DEFAULT 'ok',
        resumen MEDIUMTEXT NULL,
        en_curso_desde DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $listo = true;
}

/** Última revisión guardada (o null si nunca corrió). */
function revision_membresias_ultima(mysqli $conn): ?array
{
    revision_membresias_esquema($conn);
    $fila = $conn->query("SELECT * FROM revisiones_periodicas WHERE clave = 'membresias_stripe'")->fetch_assoc();
    if (!$fila) return null;
    $fila['resumen'] = json_decode((string) $fila['resumen'], true) ?: [];
    return $fila;
}

/** true si ya pasaron 7 días desde la última revisión (y no hay otra corriendo). */
function revision_membresias_toca(mysqli $conn): bool
{
    $u = revision_membresias_ultima($conn);
    if (!$u || !$u['ultima_ejecucion']) return true;
    if ($u['en_curso_desde'] && strtotime($u['en_curso_desde']) > time() - 600) return false;
    return strtotime($u['ultima_ejecucion']) < time() - REVISION_MEMBRESIAS_DIAS * 86400;
}

/**
 * Manual/transferencia cuya fecha ya pasó → «vencida». No toca Stripe (lo
 * decide la sincronización con Stripe) ni OXXO (tiene su propio cron con
 * días de gracia). Devuelve cuántas cambió.
 */
function membresias_marcar_vencidas(mysqli $conn): int
{
    $conn->query(
        "UPDATE membresia_suscripciones
         SET estado = 'vencida', renovacion_automatica = 0
         WHERE metodo IN ('manual', 'transferencia') AND estado = 'activa'
           AND periodo_actual_fin IS NOT NULL AND periodo_actual_fin < NOW()"
    );
    $n = max(0, $conn->affected_rows);
    // Manual/transferencia nunca se renuevan solas (nadie cobra): cualquier 🔁
    // guardado antes de la regla de los dos switches se limpia.
    $conn->query("UPDATE membresia_suscripciones SET renovacion_automatica = 0 WHERE metodo IN ('manual', 'transferencia') AND renovacion_automatica = 1");
    return $n;
}

/** Ejecuta la revisión completa. Devuelve ['estado' => ok|alerta, 'alertas' => [], 'info' => []]. */
function revision_membresias_ejecutar(mysqli $conn, string $origen = 'auto', ?string $llaveStripe = null): array
{
    revision_membresias_esquema($conn);
    $conn->query("INSERT INTO revisiones_periodicas (clave, en_curso_desde) VALUES ('membresias_stripe', NOW())
                  ON DUPLICATE KEY UPDATE en_curso_desde = NOW()");
    @set_time_limit(120);

    $alertas = [];
    $info = [];
    $llave = $llaveStripe ?? membresia_stripe_llave('live'); // parámetro solo para pruebas con la llave TEST

    // 5 (primero, no depende de Stripe): caducidad de manuales/transferencia.
    $vencidas = membresias_marcar_vencidas($conn);
    if ($vencidas) $info[] = "$vencidas membresía(s) manual/transferencia pasaron a «vencida» porque llegó su fecha.";
    $proximas = $conn->query(
        "SELECT u.username_cache, s.periodo_actual_fin FROM membresia_suscripciones s JOIN usuarios_perfil u ON u.id = s.usuario_id
         WHERE s.metodo IN ('manual', 'transferencia') AND s.estado = 'activa' AND s.modo = 'live'
           AND s.periodo_actual_fin BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 7 DAY)
         ORDER BY s.periodo_actual_fin"
    )->fetch_all(MYSQLI_ASSOC);
    if ($proximas) {
        $info[] = 'Vencen en los próximos 7 días (manual/transferencia): ' . implode(', ', array_map(
            fn($p) => $p['username_cache'] . ' (' . date('d/m', strtotime($p['periodo_actual_fin'])) . ')', $proximas)) . '.';
    }

    if (!$llave) {
        $alertas[] = 'No hay llave de Stripe LIVE configurada: no se pudo revisar Stripe.';
    } else {
        // 1–3: eventos invoice.paid recientes.
        $res = stripe_api('GET', 'events?type=invoice.paid&limit=20&created[gte]=' . (time() - 35 * 86400), [], $llave);
        if (!$res['ok']) {
            $alertas[] = 'No se pudo consultar los eventos de Stripe (HTTP ' . $res['status'] . ').';
        } else {
            $eventos = $res['data']['data'] ?? [];
            $versiones = array_values(array_unique(array_filter(array_map(fn($e) => $e['api_version'] ?? '', $eventos))));
            $distintas = array_values(array_diff($versiones, [STRIPE_API_VERSION_VALIDADA]));
            if ($distintas) {
                $alertas[] = 'Stripe está enviando eventos con una versión de API distinta a la validada (' . STRIPE_API_VERSION_VALIDADA . '): '
                    . implode(', ', $distintas) . '. Revisar el changelog de Stripe y probar pagos y renovaciones antes de que algo falle.';
            }
            $sinSuscripcion = 0;
            $pendientes = 0;
            foreach ($eventos as $e) {
                $factura = $e['data']['object'] ?? [];
                $esDeSuscripcion = str_starts_with((string) ($factura['billing_reason'] ?? ''), 'subscription');
                if ($esDeSuscripcion && stripe_factura_subscription_id($factura) === '') $sinSuscripcion++;
                if ((int) ($e['pending_webhooks'] ?? 0) > 0 && ($e['created'] ?? time()) < time() - 3600) $pendientes++;
            }
            if ($sinSuscripcion) {
                $alertas[] = "$sinSuscripcion factura(s) pagada(s) de suscripción no dejan leer el id de la suscripción: Stripe cambió el formato y el webhook no registrará renovaciones. Actualizar stripe_factura_subscription_id().";
            }
            if ($pendientes) {
                $alertas[] = "Stripe no ha podido entregar $pendientes aviso(s) de pago al webhook (revisar en Stripe → Desarrolladores → Webhooks).";
            }
            $info[] = count($eventos) . ' pago(s) de suscripción revisados en los últimos 35 días' . ($versiones ? ' (API ' . implode(', ', $versiones) . ')' : '') . '.';
        }

        // 4: sincronización completa + reparaciones de la semana.
        $r = membresia_stripe_sincronizar_todas($conn, 'revision');
        $info[] = "Sincronización con Stripe: {$r['revisadas']} revisadas, {$r['activas']} con acceso, {$r['sin_acceso']} sin acceso"
            . ($r['error'] ? ", {$r['error']} sin respuesta" : '') . '.';
        membresia_stripe_bitacora_esquema($conn);
        $perdidas = $conn->query(
            "SELECT COUNT(*) n FROM membresia_sincronizaciones
             WHERE created_at >= DATE_SUB(NOW(), INTERVAL 8 DAY) AND despues_estado = 'activa'
               AND (antes_fin IS NOT NULL AND antes_fin < created_at) AND (despues_fin IS NULL OR despues_fin > created_at)"
        )->fetch_assoc()['n'] ?? 0;
        if ((int) $perdidas > 0) {
            $alertas[] = "$perdidas renovación(es) de Stripe no las registró el webhook y se repararon al consultar Stripe. El acceso de esas personas ya está bien, pero el webhook necesita revisión.";
        }
    }

    $resultado = ['estado' => $alertas ? 'alerta' : 'ok', 'alertas' => $alertas, 'info' => $info, 'origen' => $origen, 'fecha' => date('Y-m-d H:i:s')];
    $json = json_encode($resultado, JSON_UNESCAPED_UNICODE);
    $stmt = $conn->prepare("UPDATE revisiones_periodicas SET ultima_ejecucion = NOW(), estado = ?, resumen = ?, en_curso_desde = NULL WHERE clave = 'membresias_stripe'");
    $stmt->bind_param('ss', $resultado['estado'], $json);
    $stmt->execute();
    $stmt->close();

    if ($alertas) revision_membresias_avisar($conn, $alertas);
    return $resultado;
}

/** Campana + correo a los admins reales cuando la revisión encuentra algo. */
function revision_membresias_avisar(mysqli $conn, array $alertas): void
{
    require_once __DIR__ . '/notificaciones.php';
    require_once __DIR__ . '/mailer.php';
    $admins = $conn->query("SELECT id, email_cache FROM usuarios_perfil WHERE rol = 'admin' AND es_prueba = 0")->fetch_all(MYSQLI_ASSOC);
    $lista = '<ul>' . implode('', array_map(fn($a) => '<li>' . htmlspecialchars($a) . '</li>', $alertas)) . '</ul>';
    foreach ($admins as $a) {
        notificacion_crear((int) $a['id'], 'aviso_admin', 'Revisión de membresías: ' . count($alertas) . ' alerta(s)', mb_substr($alertas[0], 0, 480), 'panel/admin/membresias.php#revision');
        if ($a['email_cache']) {
            enviar_email((int) $a['id'], $a['email_cache'], 'Revisión semanal de membresías y Stripe: hay alertas',
                plantilla_email('Revisión semanal de membresías', '<p>La revisión automática encontró:</p>' . $lista,
                    'Ver en el panel', BASE_URL . '/panel/admin/membresias.php#revision'), 'aviso_admin');
        }
    }
}

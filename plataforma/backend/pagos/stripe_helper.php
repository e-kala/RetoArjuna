<?php
// Cliente mínimo hacia la API de Stripe (cURL crudo, mismo estilo que el resto del
// proyecto — sin SDK). Compartido por los endpoints de membresía; los pagos únicos
// (stripe_create_intent.php) tienen su propia llamada inline, no se tocó para no
// arriesgar ese flujo ya probado.

// Modo prueba de Stripe: un admin O una cuenta marcada `es_prueba` (ver
// usuarios_perfil.es_prueba — "Cuenta de prueba (no es un usuario real)" en
// panel/admin/usuario_form.php) puede activarlo desde el menú de usuario (ver
// navbar.php) para poder probar el flujo completo de pagos (tarjeta y
// membresía) sin mover dinero real, mientras cualquier otro usuario (incluido
// un admin o cuenta de prueba que no lo haya activado) sigue viendo siempre
// las llaves LIVE. Se guarda por usuario en `usuarios_perfil.stripe_modo_prueba`
// (persistente hasta que se apague a mano, a propósito — ver
// stripe_modo_prueba.php), nunca en sesión, para que no dependa de qué
// pestaña/dispositivo esté usando quien lo activó.
function stripe_modo_prueba_permitido(): bool
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    if (empty($_SESSION['usuario_perfil_id'])) {
        return $cache = false;
    }
    if (($_SESSION['rol'] ?? '') === 'admin') {
        return $cache = true;
    }
    global $conn;
    $usuarioId = (int) $_SESSION['usuario_perfil_id'];
    $stmt = $conn->prepare('SELECT es_prueba FROM usuarios_perfil WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $cache = !empty($fila['es_prueba']);
}

function stripe_modo_prueba_activo(): bool
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    if (!stripe_modo_prueba_permitido()) {
        return $cache = false;
    }
    global $conn;
    $usuarioId = (int) $_SESSION['usuario_perfil_id'];
    $stmt = $conn->prepare('SELECT stripe_modo_prueba FROM usuarios_perfil WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $cache = !empty($fila['stripe_modo_prueba']);
}

// Llave activa según el modo — si quien navega ahora mismo tiene modo prueba
// encendido Y el entorno tiene configurada su llave TEST (STRIPE_*_KEY_PRUEBA),
// se usa esa; en cualquier otro caso (usuario normal, admin/cuenta de prueba
// sin activarlo, o entorno sin llaves TEST configuradas) se usa siempre la
// llave LIVE de toda la vida.
function stripe_secret_key_activa(): string
{
    if (stripe_modo_prueba_activo() && defined('STRIPE_SECRET_KEY_PRUEBA') && config_esta_lista(STRIPE_SECRET_KEY_PRUEBA)) {
        return STRIPE_SECRET_KEY_PRUEBA;
    }
    return STRIPE_SECRET_KEY;
}

function stripe_publishable_key_activa(): string
{
    if (stripe_modo_prueba_activo() && defined('STRIPE_PUBLISHABLE_KEY_PRUEBA') && config_esta_lista(STRIPE_PUBLISHABLE_KEY_PRUEBA)) {
        return STRIPE_PUBLISHABLE_KEY_PRUEBA;
    }
    return STRIPE_PUBLISHABLE_KEY;
}

// Franja visible mientras el modo prueba está activo. navbar.php la imprime
// DESPUÉS del <nav> para que ocupe su propia altura y nunca tape la navegación;
// checkout.php la llama directamente porque usa un <html> minimalista sin nav.
function stripe_modo_prueba_banner_html(): string
{
    if (!stripe_modo_prueba_activo()) {
        return '';
    }
    $volver = htmlspecialchars((string) ($_SERVER['REQUEST_URI'] ?? (BASE_URL . '/panel/index.php')));
    return '<div class="pf-stripe-test-banner alert alert-warning text-center mb-0 py-2 px-2" role="status">'
        . '<strong> Modo prueba de Stripe activo</strong> — los pagos que hagas ahora no usan dinero real. '
        . '<form method="post" action="' . htmlspecialchars(BASE_URL) . '/panel/admin/stripe_modo_prueba.php" class="d-inline ms-2">'
        . csrf_field()
        . '<input type="hidden" name="activar" value="0">'
        . '<input type="hidden" name="volver" value="' . $volver . '">'
        . '<button type="submit" class="btn btn-sm btn-dark">Desactivar</button>'
        . '</form></div>';
}

// Pagos en ventanilla (OXXO y demás vouchers que Stripe habilite vía
// automatic_payment_methods) — oculto de nuevo a usuarios normales
// (2026-09-15, a petición del usuario) mientras se termina de pulir el
// flujo, sobre todo el de membresía recurrente (ver
// membresia_oxxo_visible_para_usuario_actual() más abajo). Solo un admin o
// una cuenta marcada es_prueba (misma condición que el modo prueba de
// Stripe) lo ve, para poder seguir probándolo. Cuando esté listo para
// liberarlo a todos, cambiar por `return true;` como ya estuvo antes.
function oxxo_habilitado_para_usuario_actual(): bool
{
    return stripe_modo_prueba_permitido();
}

// Misma visibilidad que oxxo_habilitado_para_usuario_actual() pero para la
// membresía recurrente simulada con OXXO (content/membresia.php,
// panel/content/mi_membresia.php, backend/pagos/membresia_oxxo_iniciar.php)
// — separada por si algún día se libera una antes que la otra.
// Membresías solo con tarjeta (cobro automático) desde 2026-12-08: OXXO ya no se
// ofrece para compras nuevas. Las suscripciones OXXO existentes siguen con sus
// vouchers mensuales (cron) y pueden retomar un voucher pendiente.
function membresia_oxxo_visible_para_usuario_actual(): bool
{
    return false;
}

// $llave: por defecto usa la llave del modo activo de quien navega ahora
// (stripe_secret_key_activa()). Pasar una llave explícita sirve para los pocos
// casos que necesitan llamar a Stripe en un modo específico sin importar el
// toggle de quien lo pide (ver membresia_form.php: crear el Price LIVE y el
// Price TEST de una membresía en la misma petición, uno con cada llave).
// Versión de la API de Stripe con la que se validó este código (2026-12-03).
// Se manda en cada llamada (header Stripe-Version) para que un cambio de
// versión en la cuenta no altere el formato de nuestras respuestas sin aviso.
// La revisión semanal (backend/revision_membresias.php) avisa a los admins si
// los eventos que manda Stripe (webhook) llegan con otra versión: antes de
// subir este valor, revisar el changelog de Stripe y probar pagos/membresías.
if (!defined('STRIPE_API_VERSION_VALIDADA')) {
    define('STRIPE_API_VERSION_VALIDADA', '2026-02-25.clover');
}

function stripe_api(string $metodo, string $ruta, array $campos = [], ?string $llave = null): array
{
    $ch = curl_init('https://api.stripe.com/v1/' . $ruta);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_HTTPHEADER => ['Stripe-Version: ' . STRIPE_API_VERSION_VALIDADA],
        CURLOPT_USERPWD => ($llave ?? stripe_secret_key_activa()) . ':',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
    ]);
    if ($campos) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($campos));
    }
    $respuesta = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $data = json_decode((string) $respuesta, true) ?? [];
    return ['ok' => $status >= 200 && $status < 300, 'status' => $status, 'data' => $data];
}

// true si $res es el error que Stripe da al usar un customer_id que no existe
// en el modo (test/live) de la llave activa — pasa cuando un registro de
// membresia_suscripciones.stripe_customer_id quedó "huérfano" porque se creó
// en un modo y luego el entorno cambió de llave (ver checkout_combo_iniciar.php,
// membresia_iniciar.php, membresia_portal.php: los tres reutilizan ese
// customer_id guardado sin haberlo verificado antes contra Stripe).
function stripe_customer_id_invalido(array $res): bool
{
    return $res['status'] === 404
        && ($res['data']['error']['code'] ?? '') === 'resource_missing'
        && ($res['data']['error']['param'] ?? '') === 'customer';
}

// Crea un Customer nuevo en Stripe y lo guarda como el vigente para este
// usuario/modo, reemplazando cualquier stripe_customer_id previo que haya
// quedado huérfano (ver stripe_customer_id_invalido()) — así la próxima
// consulta (membresia_iniciar.php, checkout_combo_iniciar.php,
// membresia_portal.php) ya encuentra uno válido sin volver a tronar.
// Devuelve el nuevo customer_id, o null si Stripe rechaza la creación.
function stripe_customer_regenerar(mysqli $conn, int $usuarioId, string $email, string $nombre, string $modo): ?string
{
    $resCustomer = stripe_api('POST', 'customers', [
        'email' => $email,
        'name' => $nombre,
        'metadata' => ['usuario_id' => $usuarioId],
    ]);
    if (!$resCustomer['ok']) {
        return null;
    }
    $nuevoId = $resCustomer['data']['id'];
    $stmt = $conn->prepare(
        "UPDATE membresia_suscripciones SET stripe_customer_id = ?
         WHERE usuario_id = ? AND modo = ? AND stripe_customer_id IS NOT NULL"
    );
    $stmt->bind_param('sis', $nuevoId, $usuarioId, $modo);
    $stmt->execute();
    $stmt->close();
    return $nuevoId;
}

<?php
// Único punto de guardado del editor modal de membresía de usuario — cubre
// alta manual nueva, confirmar una solicitud de transferencia pendiente, y
// editar una suscripción ya activa (cambiar método, fecha, si caduca o si se
// renueva automáticamente). Usado desde panel/admin/usuarios.php y
// panel/admin/membresias.php (ver _membresia_modal.php).
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/mailer.php';
require_once __DIR__ . '/../../backend/comisiones.php';
require_once __DIR__ . '/../../backend/uploads.php';
require_once __DIR__ . '/../../backend/membresia_pagos.php';
require_role('admin');
requerir_csrf_form();

$esAjax = es_peticion_ajax();
$miId = (int) $_SESSION['usuario_perfil_id'];

$suscripcionId = (int) ($_POST['suscripcion_id'] ?? 0);
$usuarioId = (int) ($_POST['usuario_id'] ?? 0);
$membresiaId = (int) ($_POST['membresia_id'] ?? 0);
$metodo = in_array($_POST['metodo'] ?? '', ['manual', 'transferencia', 'stripe'], true) ? $_POST['metodo'] : 'manual';
$fechaInicio = trim($_POST['fecha_inicio'] ?? '');
$caduca = isset($_POST['caduca']);
$notificar = isset($_POST['notificar']);
$stripeCustomerId = trim($_POST['stripe_customer_id'] ?? '') !== '' ? trim($_POST['stripe_customer_id']) : null;
$stripeSubscriptionId = trim($_POST['stripe_subscription_id'] ?? '') !== '' ? trim($_POST['stripe_subscription_id']) : null;

// Pago de este periodo (solo manual/transferencia): monto, comprobante y nota.
// El comprobante se valida ANTES de tocar la base, para que un archivo
// inválido no deje la membresía guardada a medias.
$pagoMonto = trim((string) ($_POST['pago_monto'] ?? '')) !== '' ? round((float) $_POST['pago_monto'], 2) : null;
$pagoNota = trim((string) ($_POST['pago_nota'] ?? '')) !== '' ? mb_substr(trim((string) $_POST['pago_nota']), 0, 500) : null;
$pagoComprobante = null;
if ($metodo !== 'stripe') {
    try {
        $pagoComprobante = procesar_subida_comprobante('pago_comprobante', 'comprobantes');
    } catch (RuntimeException $e) {
        if ($esAjax) {
            echo json_encode(['success' => false, 'mensaje' => $e->getMessage()]);
            exit;
        }
        header('Location: ' . (($_POST['volver'] ?? '') === 'usuarios.php' ? 'usuarios.php' : 'membresias.php') . '?error=' . urlencode($e->getMessage()));
        exit;
    }
}

if ($stripeSubscriptionId !== null) {
    $stmt = $conn->prepare('SELECT id FROM membresia_suscripciones WHERE stripe_subscription_id = ? AND id <> ?');
    $stmt->bind_param('si', $stripeSubscriptionId, $suscripcionId);
    $stmt->execute();
    $duplicado = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($duplicado) {
        $mensajeError = 'Ese Stripe Subscription ID ya está vinculado a otro usuario.';
        if ($esAjax) {
            echo json_encode(['success' => false, 'mensaje' => $mensajeError]);
            exit;
        }
        header('Location: ' . ($_POST['volver'] ?? 'membresias.php') . '?error=' . urlencode($mensajeError));
        exit;
    }
}

$volver = $_POST['volver'] ?? 'membresias.php';
if (!in_array($volver, ['usuarios.php', 'membresias.php', 'usuario_ver.php'], true)) {
    $volver = 'membresias.php';
}
$volverQuery = trim($_POST['volver_query'] ?? '');

if (!$suscripcionId && $usuarioId && $membresiaId) {
    $stmt = $conn->prepare('SELECT id FROM membresia_suscripciones WHERE usuario_id = ? AND membresia_id = ? LIMIT 1');
    $stmt->bind_param('ii', $usuarioId, $membresiaId);
    $stmt->execute();
    $existente = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($existente) {
        $suscripcionId = (int) $existente['id'];
    } else {
        $estadoInicial = 'pendiente';
        $stmt = $conn->prepare('INSERT INTO membresia_suscripciones (usuario_id, membresia_id, metodo, estado, stripe_customer_id, stripe_subscription_id) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('iissss', $usuarioId, $membresiaId, $metodo, $estadoInicial, $stripeCustomerId, $stripeSubscriptionId);
        $stmt->execute();
        $suscripcionId = $stmt->insert_id;
        $stmt->close();
    }
}

if ($suscripcionId) {
    if ($membresiaId) {
        // Permite reasignar a otra membresía al confirmar/editar.
        $stmt = $conn->prepare('UPDATE membresia_suscripciones SET membresia_id = ? WHERE id = ?');
        $stmt->bind_param('ii', $membresiaId, $suscripcionId);
        $stmt->execute();
        $stmt->close();
    }

    // Regla de los dos switches (ver _membresia_modal.php): la renovación
    // automática nunca viene del formulario. Manual/transferencia = 0 (nadie
    // cobra solo); Stripe = lo que diga Stripe (se sincroniza justo abajo).
    $renovacionAutomatica = false;
    // Comprobante que el propio usuario subió al pedir pagar por transferencia
    // (fila 'pendiente'): al confirmarla, queda como comprobante de este pago.
    $stmt = $conn->prepare('SELECT estado, comprobante_url FROM membresia_suscripciones WHERE id = ?');
    $stmt->bind_param('i', $suscripcionId);
    $stmt->execute();
    $previa = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();
    if ($pagoComprobante === null && ($previa['estado'] ?? '') === 'pendiente' && !empty($previa['comprobante_url'])) {
        $pagoComprobante = $previa['comprobante_url'];
    }
    activar_suscripcion_membresia($conn, $suscripcionId, $fechaInicio, $miId, $metodo, $caduca, $renovacionAutomatica, $stripeCustomerId, $stripeSubscriptionId);
    if ($metodo === 'stripe') {
        require_once __DIR__ . '/../../backend/pagos/stripe_suscripcion_sync.php';
        $stmt = $conn->prepare('SELECT id, estado, modo, stripe_subscription_id, periodo_actual_fin FROM membresia_suscripciones WHERE id = ?');
        $stmt->bind_param('i', $suscripcionId);
        $stmt->execute();
        $filaStripe = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($filaStripe && $filaStripe['stripe_subscription_id']) membresia_stripe_sincronizar($conn, $filaStripe, 'admin');
    }
    if ($metodo !== 'stripe' && ($pagoComprobante !== null || $pagoMonto !== null || $pagoNota !== null)) {
        membresia_pagos_registrar($conn, $suscripcionId, $pagoMonto, $pagoComprobante, $pagoNota, $miId);
    }
    comisiones_confirmar_membresia($conn, $suscripcionId);

    if ($notificar) {
        $stmt = $conn->prepare(
            "SELECT u.id, u.email_cache, m.nombre FROM membresia_suscripciones s
             JOIN usuarios_perfil u ON u.id = s.usuario_id JOIN membresias m ON m.id = s.membresia_id
             WHERE s.id = ?"
        );
        $stmt->bind_param('i', $suscripcionId);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($fila && $fila['email_cache']) {
            enviar_email_membresia_activada((int) $fila['id'], $fila['email_cache'], $fila['nombre']);
        }
    }
}

$destino = $volver . ($volverQuery !== '' ? '?' . $volverQuery : '');
if ($esAjax) {
    echo json_encode(['success' => true, 'redirect' => $destino]);
    exit;
}
header('Location: ' . $destino);
exit;

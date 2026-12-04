<?php
// Pagos registrados por un admin para membresías manuales/transferencia
// (2026-12-03): uno por periodo pagado, con su comprobante adjunto (foto o
// PDF). Las membresías con tarjeta no lo necesitan: Stripe guarda sus facturas.
// Se registran desde el modal compartido de membresía (_membresia_modal.php →
// membresia_suscripcion_guardar.php) y se consultan en Admin → Membresías →
// «Pagos» (panel/admin/membresia_pagos.php).

function membresia_pagos_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    $conn->query("CREATE TABLE IF NOT EXISTS membresia_pagos (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        suscripcion_id INT UNSIGNED NOT NULL,
        usuario_id INT UNSIGNED NOT NULL,
        metodo VARCHAR(20) NOT NULL,
        monto DECIMAL(10,2) NULL,
        periodo_inicio DATE NULL,
        periodo_fin DATETIME NULL,
        comprobante_url VARCHAR(255) NULL,
        nota VARCHAR(500) NULL,
        registrado_por INT UNSIGNED NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_suscripcion (suscripcion_id),
        KEY idx_usuario (usuario_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $listo = true;
}

function membresia_pagos_registrar(mysqli $conn, int $suscripcionId, ?float $monto, ?string $comprobanteUrl, ?string $nota, int $registradoPor): ?int
{
    membresia_pagos_esquema($conn);
    $stmt = $conn->prepare('SELECT usuario_id, metodo, fecha_inicio, periodo_actual_fin FROM membresia_suscripciones WHERE id = ?');
    $stmt->bind_param('i', $suscripcionId);
    $stmt->execute();
    $s = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$s) return null;
    $stmt = $conn->prepare('INSERT INTO membresia_pagos (suscripcion_id, usuario_id, metodo, monto, periodo_inicio, periodo_fin, comprobante_url, nota, registrado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->bind_param('iisdssssi', $suscripcionId, $s['usuario_id'], $s['metodo'], $monto, $s['fecha_inicio'], $s['periodo_actual_fin'], $comprobanteUrl, $nota, $registradoPor);
    $stmt->execute();
    $id = (int) $stmt->insert_id;
    $stmt->close();
    return $id;
}

/** Pagos de una suscripción, más reciente primero. */
function membresia_pagos_de(mysqli $conn, int $suscripcionId): array
{
    membresia_pagos_esquema($conn);
    $stmt = $conn->prepare(
        'SELECT p.*, a.username_cache AS registrado_por_nombre FROM membresia_pagos p
         LEFT JOIN usuarios_perfil a ON a.id = p.registrado_por
         WHERE p.suscripcion_id = ? ORDER BY p.periodo_inicio DESC, p.id DESC'
    );
    $stmt->bind_param('i', $suscripcionId);
    $stmt->execute();
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $filas;
}

/** Conteo de pagos por suscripción (para el botón «Pagos (n)»). */
function membresia_pagos_conteos(mysqli $conn): array
{
    membresia_pagos_esquema($conn);
    $r = [];
    foreach ($conn->query('SELECT suscripcion_id, COUNT(*) n FROM membresia_pagos GROUP BY suscripcion_id') as $f) $r[(int) $f['suscripcion_id']] = (int) $f['n'];
    return $r;
}

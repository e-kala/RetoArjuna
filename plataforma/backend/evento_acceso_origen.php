<?php
// Cómo obtuvo alguien acceso a un evento (membresía, cupón, regalo, pago…).
// Se muestra al admin en panel/admin/evento_inscritos.php y al usuario en
// Mi Espacio → Mis eventos; ya NO en la página del evento (pedido 2026-12-02:
// esos badges confundían a quien todavía no compraba).
//
// No hay una columna única con el origen: se deduce de la inscripción
// (regalo_id, metodo) y del pago confirmado más reciente (cupón, promoción,
// monto). Sin pago, un evento incluido en la membresía se obtuvo por ella.

/**
 * @param array $evento      fila de eventos (gratuito, incluido_membresia, solo_miembros)
 * @param array|null $insc   ['regalo_id' => ?, 'metodo' => ?] o null si el acceso es por grupo
 * @return array lista de ['texto' => ..., 'fondo' => ..., 'color' => ...]
 */
function evento_acceso_origen(mysqli $conn, array $evento, ?array $insc, int $usuarioId): array
{
    $badge = static fn(string $texto, string $fondo, string $color) => ['texto' => $texto, 'fondo' => $fondo, 'color' => $color];
    if ($insc === null) return [$badge('👥 Por grupo', '#eef2ff', '#3730a3')];
    if (!empty($insc['regalo_id'])) return [$badge('🎁 Regalo', '#fff8ec', '#a35b00')];
    if (($insc['metodo'] ?? '') === 'manual') return [$badge('Asignado por admin', '#f1f3f5', '#495057')];

    $stmt = $conn->prepare(
        "SELECT p.monto, p.metodo_pago, c.codigo AS cupon, pr.nombre AS promocion
         FROM pagos p
         LEFT JOIN cupones c ON c.id = p.cupon_id
         LEFT JOIN promociones pr ON pr.id = p.promocion_id
         WHERE p.usuario_id = ? AND p.evento_id = ? AND p.estado = 'confirmado'
         ORDER BY p.id DESC LIMIT 1"
    );
    $eventoId = (int) $evento['id'];
    $stmt->bind_param('ii', $usuarioId, $eventoId);
    $stmt->execute();
    $pago = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $badges = [];
    if ($pago) {
        $monto = (float) $pago['monto'];
        if (!empty($pago['cupon'])) $badges[] = $badge('🏷️ Cupón ' . $pago['cupon'], '#e7f1ff', '#0b4fa3');
        if (!empty($pago['promocion'])) $badges[] = $badge('🏷️ ' . $pago['promocion'], '#e7f1ff', '#0b4fa3');
        $badges[] = $monto > 0
            ? $badge('Pagó $' . number_format($monto, 2) . ($pago['metodo_pago'] === 'transferencia' ? ' · transferencia' : ''), '#e6f4ea', '#1e7d3c')
            : $badge('Gratis', '#fff3e0', '#b45309');
        return $badges;
    }
    if (($insc['metodo'] ?? '') === 'membresia_regular' || (int) ($evento['incluido_membresia'] ?? 0) === 1 || (int) ($evento['solo_miembros'] ?? 0) === 1) {
        return [$badge('⭐ Membresía', '#e8f8ee', '#157347')];
    }
    if ((int) ($evento['gratuito'] ?? 0) === 1) return [$badge('Gratis', '#fff3e0', '#b45309')];
    return [$badge('Inscrito', '#f1f3f5', '#495057')];
}

/** Badges listos para imprimir (colores en línea: Dark Reader ignoraba las clases). */
function evento_acceso_origen_html(array $badges): string
{
    $html = '';
    foreach ($badges as $b) {
        $html .= '<span class="badge rounded-pill me-1" style="background:' . $b['fondo'] . ';color:' . $b['color'] . ';">'
            . htmlspecialchars($b['texto'], ENT_QUOTES, 'UTF-8') . '</span>';
    }
    return $html;
}

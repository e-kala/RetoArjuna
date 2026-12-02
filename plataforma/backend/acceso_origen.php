<?php
// Cómo obtuvo alguien acceso a un curso, evento o producto (membresía,
// cupón, regalo, pago…). Se muestra al admin (panel/admin/evento_inscritos.php,
// panel/admin/compradores.php) y al usuario en Mi Espacio (Mis eventos,
// Mis cursos, Mis compras); ya NO en la página del curso/evento/producto
// (pedido 2026-12-02: esos badges confundían a quien todavía no compraba).
//
// No hay una columna única con el origen: se deduce de la inscripción
// (regalo_id, metodo) y del pago confirmado más reciente (cupón, promoción,
// regalo, monto). Sin pago, un curso/evento incluido en la membresía se
// obtuvo por ella.

function acceso_origen_badge(string $texto, string $fondo, string $color): array
{
    return ['texto' => $texto, 'fondo' => $fondo, 'color' => $color];
}

/** Badges de un pago (fila de pagos con cupon_id/promocion_id/regalo_id/monto/metodo_pago). */
function acceso_origen_de_pago(mysqli $conn, array $pago): array
{
    $badges = [];
    if (!empty($pago['regalo_id'])) $badges[] = acceso_origen_badge('🎁 Regalo', '#fff8ec', '#a35b00');
    if (!empty($pago['cupon_id'])) {
        $stmt = $conn->prepare('SELECT codigo FROM cupones WHERE id = ?');
        $id = (int) $pago['cupon_id']; $stmt->bind_param('i', $id); $stmt->execute();
        $codigo = $stmt->get_result()->fetch_assoc()['codigo'] ?? null; $stmt->close();
        $badges[] = acceso_origen_badge('🏷️ Cupón' . ($codigo ? ' ' . $codigo : ''), '#e7f1ff', '#0b4fa3');
    }
    if (!empty($pago['promocion_id'])) {
        $stmt = $conn->prepare('SELECT nombre FROM promociones WHERE id = ?');
        $id = (int) $pago['promocion_id']; $stmt->bind_param('i', $id); $stmt->execute();
        $nombre = $stmt->get_result()->fetch_assoc()['nombre'] ?? 'Promoción'; $stmt->close();
        $badges[] = acceso_origen_badge('🏷️ ' . $nombre, '#e7f1ff', '#0b4fa3');
    }
    $monto = (float) ($pago['monto'] ?? 0);
    $badges[] = $monto > 0
        ? acceso_origen_badge('Pagó $' . number_format($monto, 2) . (($pago['metodo_pago'] ?? '') === 'transferencia' ? ' · transferencia' : ''), '#e6f4ea', '#1e7d3c')
        : acceso_origen_badge('Gratis', '#fff3e0', '#b45309');
    return $badges;
}

/**
 * @param string $tipo      'curso' | 'evento' | 'producto'
 * @param array  $item      fila del curso/evento/producto (id, gratuito, incluido_membresia, solo_miembros)
 * @param array|null $insc  ['regalo_id' => ?, 'metodo' => ?] de la inscripción; null = acceso por grupo
 *                          (en productos no hay inscripción: pasar [])
 */
function acceso_origen(mysqli $conn, string $tipo, array $item, ?array $insc, int $usuarioId): array
{
    if ($insc === null) return [acceso_origen_badge('👥 Por grupo', '#eef2ff', '#3730a3')];
    if (!empty($insc['regalo_id'])) return [acceso_origen_badge('🎁 Regalo', '#fff8ec', '#a35b00')];
    if (($insc['metodo'] ?? '') === 'manual') return [acceso_origen_badge('Asignado por admin', '#f1f3f5', '#495057')];

    $columna = ['curso' => 'curso_id', 'evento' => 'evento_id', 'producto' => 'producto_id'][$tipo] ?? null;
    if (!$columna) return [];
    $stmt = $conn->prepare("SELECT monto, metodo_pago, cupon_id, promocion_id, regalo_id FROM pagos
                            WHERE usuario_id = ? AND {$columna} = ? AND estado = 'confirmado' ORDER BY id DESC LIMIT 1");
    $itemId = (int) $item['id'];
    $stmt->bind_param('ii', $usuarioId, $itemId);
    $stmt->execute();
    $pago = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($pago) return acceso_origen_de_pago($conn, $pago);

    if (($insc['metodo'] ?? '') === 'membresia_regular' || (int) ($item['incluido_membresia'] ?? 0) === 1 || (int) ($item['solo_miembros'] ?? 0) === 1) {
        return [acceso_origen_badge('⭐ Membresía', '#e8f8ee', '#157347')];
    }
    if ((int) ($item['gratuito'] ?? 0) === 1) return [acceso_origen_badge('Gratis', '#fff3e0', '#b45309')];
    return [acceso_origen_badge('Inscrito', '#f1f3f5', '#495057')];
}

/** Badges listos para imprimir (colores en línea: Dark Reader ignoraba las clases). */
function acceso_origen_html(array $badges): string
{
    $html = '';
    foreach ($badges as $b) {
        $html .= '<span class="badge rounded-pill me-1" style="background:' . $b['fondo'] . ';color:' . $b['color'] . ';">'
            . htmlspecialchars($b['texto'], ENT_QUOTES, 'UTF-8') . '</span>';
    }
    return $html;
}

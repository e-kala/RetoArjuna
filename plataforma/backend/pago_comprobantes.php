<?php
// Varios comprobantes por compra (pagos de curso/evento/producto), para quien paga en partes.
// pagos.comprobante_url se conserva como «el primero» (lo leen vistas viejas); la lista completa
// vive en pago_comprobantes. La sube la persona (backend/pagos/transferencia.php, se acumulan)
// o el admin (panel/admin/pago_comprobantes.php + _pago_comprobantes_modal.php).

function pago_comprobantes_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    $conn->query(
        "CREATE TABLE IF NOT EXISTS pago_comprobantes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            pago_id INT UNSIGNED NOT NULL,
            url VARCHAR(255) NOT NULL,
            monto DECIMAL(10,2) NULL COMMENT 'monto de esta parte, si se capturó',
            nota VARCHAR(255) NULL,
            origen ENUM('usuario','admin') NOT NULL DEFAULT 'usuario',
            subido_por INT UNSIGNED NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_pago_comprobantes_pago (pago_id),
            CONSTRAINT fk_pago_comprobantes_pago FOREIGN KEY (pago_id) REFERENCES pagos(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    // El comprobante único que ya tenía cada compra pasa a ser el primero de su lista
    // (idempotente: solo compras que todavía no tienen ninguno en la lista).
    $conn->query(
        "INSERT INTO pago_comprobantes (pago_id, url, origen, subido_por, created_at)
         SELECT p.id, p.comprobante_url, 'usuario', p.usuario_id, p.created_at FROM pagos p
         WHERE p.comprobante_url IS NOT NULL AND p.comprobante_url <> ''
           AND NOT EXISTS (SELECT 1 FROM pago_comprobantes c WHERE c.pago_id = p.id)"
    );
    $listo = true;
}

function pago_comprobantes_agregar(mysqli $conn, int $pagoId, string $url, string $origen, ?int $subidoPor, ?float $monto = null, ?string $nota = null): int
{
    pago_comprobantes_asegurar_esquema($conn);
    $origen = $origen === 'admin' ? 'admin' : 'usuario';
    $nota = $nota !== null && trim($nota) !== '' ? mb_substr(trim($nota), 0, 255) : null;
    // El mismo archivo ya en la lista (p. ej. lo copió la migración desde pagos.comprobante_url): no se repite.
    $s = $conn->prepare('SELECT id FROM pago_comprobantes WHERE pago_id = ? AND url = ?');
    $s->bind_param('is', $pagoId, $url);
    $s->execute();
    $ya = (int) ($s->get_result()->fetch_row()[0] ?? 0);
    $s->close();
    if ($ya) return $ya;
    $s = $conn->prepare('INSERT INTO pago_comprobantes (pago_id, url, monto, nota, origen, subido_por) VALUES (?, ?, ?, ?, ?, ?)');
    $s->bind_param('isdssi', $pagoId, $url, $monto, $nota, $origen, $subidoPor);
    $s->execute();
    $id = (int) $s->insert_id;
    $s->close();
    $s = $conn->prepare("UPDATE pagos SET comprobante_url = ? WHERE id = ? AND (comprobante_url IS NULL OR comprobante_url = '')");
    $s->bind_param('si', $url, $pagoId);
    $s->execute();
    $s->close();
    return $id;
}

function pago_comprobantes_lista(mysqli $conn, int $pagoId): array
{
    pago_comprobantes_asegurar_esquema($conn);
    $s = $conn->prepare(
        'SELECT c.id, c.url, c.monto, c.nota, c.origen, c.created_at, u.username_cache subido_por_nombre
         FROM pago_comprobantes c LEFT JOIN usuarios_perfil u ON u.id = c.subido_por
         WHERE c.pago_id = ? ORDER BY c.created_at, c.id'
    );
    $s->bind_param('i', $pagoId);
    $s->execute();
    $filas = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $filas;
}

/** Quita un comprobante de la lista (el archivo se conserva en el servidor). */
function pago_comprobantes_quitar(mysqli $conn, int $comprobanteId): bool
{
    pago_comprobantes_asegurar_esquema($conn);
    $s = $conn->prepare('SELECT pago_id, url FROM pago_comprobantes WHERE id = ?');
    $s->bind_param('i', $comprobanteId);
    $s->execute();
    $c = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$c) return false;
    $s = $conn->prepare('DELETE FROM pago_comprobantes WHERE id = ?');
    $s->bind_param('i', $comprobanteId);
    $s->execute();
    $s->close();
    // Si era «el primero» guardado en pagos, ahora lo es el siguiente que quede (o ninguno).
    $pagoId = (int) $c['pago_id'];
    $s = $conn->prepare('SELECT url FROM pago_comprobantes WHERE pago_id = ? ORDER BY created_at, id LIMIT 1');
    $s->bind_param('i', $pagoId);
    $s->execute();
    $siguiente = $s->get_result()->fetch_row()[0] ?? null;
    $s->close();
    $s = $conn->prepare('UPDATE pagos SET comprobante_url = ? WHERE id = ? AND comprobante_url = ?');
    $s->bind_param('sis', $siguiente, $pagoId, $c['url']);
    $s->execute();
    $s->close();
    return true;
}

/** [pago_id => ['n' => cuántos, 'suma' => suma de montos capturados]] */
function pago_comprobantes_resumen(mysqli $conn, array $pagoIds): array
{
    $ids = array_values(array_filter(array_map('intval', $pagoIds)));
    if (!$ids) return [];
    pago_comprobantes_asegurar_esquema($conn);
    $res = [];
    $r = $conn->query('SELECT pago_id, COUNT(*) n, COALESCE(SUM(monto),0) suma FROM pago_comprobantes WHERE pago_id IN (' . implode(',', $ids) . ') GROUP BY pago_id');
    foreach ($r as $f) $res[(int) $f['pago_id']] = ['n' => (int) $f['n'], 'suma' => (float) $f['suma']];
    return $res;
}

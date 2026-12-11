<?php
// Imprime una <tr> de la tabla de pagos, con sus acciones — compartido
// entre pagos.php (pestaña Pendientes) y pagos_usuario.php (todo lo de un
// usuario), para no duplicar la lógica de qué botones mostrar según
// origen/estado/tipo. $volverQs (opcional) es la query string a la que
// regresar tras una acción (ej. "tab=pendientes" o "usuario_id=23") — se
// manda como campo oculto para que _pagos_acciones.php sepa a dónde
// redirigir en el caso sin-Ajax.
function pf_presentacion_estado_pago(array $p): array
{
    $estado = (string) ($p['estado'] ?? '');
    $metodo = (string) ($p['metodo_pago'] ?? '');
    $esMembresia = ($p['origen'] ?? '') === 'membresia';

    if (!empty($p['es_combo'])) {
        if ($estado === 'activa') return ['Compra combinada confirmada', 'bg-success', 'La membresía y el contenido forman una sola operación de Stripe.', ''];
        if ($estado === 'pendiente') return ['Compra combinada no completada', 'bg-secondary', 'Stripe todavía no confirmó la compra combinada.', ''];
        if ($estado === 'cancelada') return ['Combo · membresía cancelada', 'bg-secondary', '', ''];
        if ($estado === 'vencida') return ['Combo · membresía vencida', 'bg-danger', '', ''];
    }

    if ($estado === 'pendiente' && $metodo === 'stripe') {
        return [
            $esMembresia ? 'Suscripción no completada' : 'Pago no completado',
            'bg-secondary',
            'Stripe no confirmó ningún cobro. No requiere aprobación del administrador; abre el enlace de Stripe para consultar el estado técnico.',
        ];
    }
    if ($estado === 'pendiente') {
        return [
            'Pendiente de revisión',
            'bg-warning text-dark',
            'Requiere revisar el comprobante y confirmar o rechazar manualmente.',
        ];
    }

    $etiquetas = [
        'confirmado' => ['Pago confirmado', 'bg-success'],
        'rechazado' => ['Pago rechazado', 'bg-danger'],
        'activa' => ['Membresía activa', 'bg-success'],
        'gracia' => ['Membresía en gracia', 'bg-warning text-dark'],
        'cancelada' => ['Membresía cancelada', 'bg-secondary'],
        'vencida' => ['Membresía vencida', 'bg-danger'],
    ];
    [$texto, $clase] = $etiquetas[$estado] ?? [$estado ?: 'Sin estado', 'bg-secondary'];
    return [$texto, $clase, '', ''];
}

function pf_url_stripe_pago(array $p): ?string
{
    if (($p['metodo_pago'] ?? '') !== 'stripe') {
        return null;
    }

    $prefijoModo = ($p['modo'] ?? 'live') === 'prueba' ? 'test/' : '';
    $comboSubscriptionId = trim((string) ($p['combo_suscripcion_id'] ?? ''));
    if (str_starts_with($comboSubscriptionId, 'sub_')) {
        return 'https://dashboard.stripe.com/' . $prefijoModo . 'subscriptions/' . rawurlencode($comboSubscriptionId);
    }
    if (($p['origen'] ?? '') === 'membresia') {
        $id = trim((string) ($p['stripe_subscription_id'] ?? ''));
        return str_starts_with($id, 'sub_')
            ? 'https://dashboard.stripe.com/' . $prefijoModo . 'subscriptions/' . rawurlencode($id)
            : null;
    }

    $id = trim((string) ($p['transaccion_id'] ?? ''));
    return str_starts_with($id, 'pi_')
        ? 'https://dashboard.stripe.com/' . $prefijoModo . 'payments/' . rawurlencode($id)
        : null;
}

/** Correcciones («Editar compra») de un pago, cargadas una sola vez por página. */
function pf_pago_ediciones(int $pagoId, bool $esPago): array
{
    static $todas = null;
    if (!$esPago) return [];
    if ($todas === null) {
        global $conn;
        require_once __DIR__ . '/../../backend/pagos_edicion.php';
        pagos_edicion_asegurar_esquema($conn);
        $todas = [];
        foreach ($conn->query('SELECT e.*, u.username_cache admin FROM pagos_ediciones e LEFT JOIN usuarios_perfil u ON u.id=e.admin_id ORDER BY e.id DESC') as $e) $todas[(int) $e['pago_id']][] = $e;
    }
    return $todas[$pagoId] ?? [];
}

/** Cuántos comprobantes tiene cada compra y la suma de los montos capturados (una consulta para toda la tabla). */
function pf_pago_comprobantes(int $pagoId): array
{
    static $todos = null;
    if ($todos === null) {
        global $conn;
        require_once __DIR__ . '/../../backend/pago_comprobantes.php';
        pago_comprobantes_asegurar_esquema($conn);
        $todos = [];
        foreach ($conn->query('SELECT pago_id, COUNT(*) n, COALESCE(SUM(monto),0) suma, SUM(monto IS NOT NULL) con_monto FROM pago_comprobantes GROUP BY pago_id') as $f) {
            $todos[(int) $f['pago_id']] = ['n' => (int) $f['n'], 'suma' => (float) $f['suma'], 'con_monto' => (int) $f['con_monto']];
        }
    }
    return $todos[$pagoId] ?? ['n' => 0, 'suma' => 0.0, 'con_monto' => 0];
}

/**
 * Cupón, promoción o regalo con que se hizo la compra (pedido 2026-12-10): badge
 * bajo el monto; en el regalo, quién lo regaló. '' si se pagó precio completo.
 */
function pf_descuentos_pago(array $p): string
{
    global $conn;
    $h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
    $val = static fn($tipo, $v) => $tipo === 'porcentaje' ? rtrim(rtrim(number_format((float) $v, 2), '0'), '.') . '%' : '$' . number_format((float) $v, 2);
    $out = [];
    try {
        if (!empty($p['cupon_id'])) {
            $s = $conn->prepare('SELECT codigo, tipo_descuento, valor, origen FROM cupones WHERE id = ?');
            $id = (int) $p['cupon_id']; $s->bind_param('i', $id); $s->execute(); $c = $s->get_result()->fetch_assoc(); $s->close();
            $out[] = '<span class="badge bg-primary-subtle text-primary-emphasis border" title="Cupón' . ($c ? ' (' . $h($c['origen']) . ')' : '') . '"><i class="bi bi-ticket-perforated"></i> Cupón ' . $h($c['codigo'] ?? '#' . $id) . ($c ? ' · −' . $val($c['tipo_descuento'], $c['valor']) : '') . '</span>';
        }
        if (!empty($p['promocion_id'])) {
            $s = $conn->prepare('SELECT nombre, tipo_descuento, valor FROM promociones WHERE id = ?');
            $id = (int) $p['promocion_id']; $s->bind_param('i', $id); $s->execute(); $c = $s->get_result()->fetch_assoc(); $s->close();
            $out[] = '<span class="badge bg-info-subtle text-info-emphasis border"><i class="bi bi-megaphone"></i> ' . $h($c['nombre'] ?? 'Promoción') . ($c ? ' · −' . $val($c['tipo_descuento'], $c['valor']) : '') . '</span>';
        }
        if (!empty($p['regalo_id'])) {
            $s = $conn->prepare('SELECT r.codigo, t.descuento_pct, u.username_cache, u.email_cache FROM regalos r LEFT JOIN regalo_tipos_descuento t ON t.id = r.tipo_descuento_id LEFT JOIN usuarios_perfil u ON u.id = r.usuario_da_id WHERE r.id = ?');
            $id = (int) $p['regalo_id']; $s->bind_param('i', $id); $s->execute(); $c = $s->get_result()->fetch_assoc(); $s->close();
            $out[] = '<span class="badge bg-warning-subtle text-warning-emphasis border" title="' . $h('Código ' . ($c['codigo'] ?? '') . ($c && $c['email_cache'] ? ' · ' . $c['email_cache'] : '')) . '">🎁 ' . ($c && $c['descuento_pct'] !== null ? 'Regalo −' . $h(rtrim(rtrim((string) $c['descuento_pct'], '0'), '.')) . '%' : 'Regalo') . ($c && $c['username_cache'] ? ' de ' . $h($c['username_cache']) : '') . '</span>';
        }
    } catch (Throwable $e) {
        return '';
    }
    return $out ? '<div class="d-flex flex-column align-items-start gap-1 mt-1">' . implode('', $out) . '</div>' : '';
}

function pf_pintar_fila_pago(array $p, array $estadoBadge, string $volverQs = ''): void
{
    [$estadoTexto, $estadoClase, $estadoAyuda, $estadoDetalle] = array_pad(pf_presentacion_estado_pago($p), 4, '');
    $stripeUrl = pf_url_stripe_pago($p);
    // Compra con tarjeta no completada: por qué, según Stripe (caché 30 min).
    $estadoMotivo = null;
    if (($p['estado'] ?? '') === 'pendiente' && ($p['metodo_pago'] ?? '') === 'stripe') {
        global $conn;
        require_once __DIR__ . '/../../backend/pagos_diagnostico.php';
        try { $estadoMotivo = pago_diag_motivo($conn, $p); } catch (Throwable $e) { $estadoMotivo = null; }
    }
    ?>
    <tr>
      <td><a href="../../index.php?action=perfil_publico&usuario=<?= (int) $p['usuario_id'] ?>" target="_blank"><?= htmlspecialchars((string) $p['username_cache']) ?></a><br><span class="text-muted small"><?= htmlspecialchars((string) $p['email_cache']) ?></span></td>
      <td><?= htmlspecialchars($p['tipo']) ?></td>
      <td>
        <?php if ($p['origen'] === 'pago' && $p['curso_id']): ?>
          <a href="../../index.php?action=curso&slug=<?= urlencode($p['curso_slug']) ?>" target="_blank"><?= htmlspecialchars((string) $p['articulo']) ?></a>
        <?php elseif ($p['origen'] === 'pago' && $p['evento_id']): ?>
          <a href="../../index.php?action=evento&slug=<?= urlencode($p['evento_slug']) ?>" target="_blank"><?= htmlspecialchars((string) $p['articulo']) ?></a>
        <?php elseif ($p['origen'] === 'pago' && $p['producto_id']): ?>
          <a href="../../index.php?action=producto&slug=<?= urlencode($p['producto_slug']) ?>" target="_blank"><?= htmlspecialchars((string) $p['articulo']) ?></a>
        <?php else: ?>
          <?= htmlspecialchars((string) $p['articulo']) ?>
        <?php endif; ?>
        <?php $peEd = pf_pago_ediciones((int) $p['id'], ($p['origen'] ?? '') === 'pago'); if ($peEd): $pe0 = $peEd[0]; $peA = json_decode((string) $pe0['antes'], true) ?: []; ?>
          <div class="small text-muted mt-1" title="<?= htmlspecialchars('Motivo: ' . $pe0['motivo'], ENT_QUOTES) ?>"><i class="bi bi-pencil"></i> Corregido por <?= htmlspecialchars((string) $pe0['admin']) ?> el <?= htmlspecialchars(date('d/m/Y', strtotime($pe0['created_at']))) ?> (antes: <?= htmlspecialchars((string) ($peA['articulo'] ?? '—')) ?>, $<?= number_format((float) ($peA['monto'] ?? 0), 2) ?><?= isset($peA['metodo']) && $peA['metodo'] !== $p['metodo_pago'] ? ', ' . htmlspecialchars($peA['metodo']) : '' ?>)<?= count($peEd) > 1 ? ' · ' . count($peEd) . ' correcciones' : '' ?></div>
        <?php endif; ?>
      </td>
      <td><?= $p['cantidad'] !== null ? (int) $p['cantidad'] : '—' ?></td>
      <td>$<?= number_format((float) $p['monto'], 2) ?><?= pf_descuentos_pago($p) ?></td>
      <td>
        <?php if ($stripeUrl): ?>
          <a href="<?= htmlspecialchars($stripeUrl, ENT_QUOTES) ?>" target="_blank" rel="noopener noreferrer" title="Abrir esta operación en Stripe">
            Stripe <i class="bi bi-box-arrow-up-right"></i>
          </a>
        <?php else: ?>
          <?= htmlspecialchars($p['metodo_pago']) ?>
        <?php endif; ?>
      </td>
      <td><?= htmlspecialchars(date('d/m/Y H:i', strtotime($p['created_at']))) ?></td>
      <td data-ajax-estado>
        <span class="badge <?= htmlspecialchars($estadoClase, ENT_QUOTES) ?>"<?= $estadoAyuda !== '' ? ' title="' . htmlspecialchars($estadoAyuda, ENT_QUOTES) . '"' : '' ?>><?= htmlspecialchars($estadoTexto) ?></span>
        <?php if ($estadoDetalle !== ''): ?><div class="small mt-1"><?= htmlspecialchars($estadoDetalle) ?></div><?php endif; ?>
        <?php if ($estadoMotivo): ?><div class="small mt-1 text-body-secondary" style="max-width:22rem"><i class="bi bi-info-circle"></i> <strong>Por qué:</strong> <?= htmlspecialchars($estadoMotivo) ?></div><?php endif; ?>
        <?php if (($p['modo'] ?? 'live') === 'prueba'): ?><span class="badge bg-dark" title="Pago hecho en modo prueba de Stripe — no es dinero real">🧪 prueba</span><?php endif; ?>
      </td>
      <td>
        <?php if ($p['origen'] === 'pago' && (($p['metodo_pago'] ?? '') === 'transferencia' || pf_pago_comprobantes((int) $p['id'])['n'] > 0)): $pc = pf_pago_comprobantes((int) $p['id']); ?>
          <?php if ($pc['n'] === 1 && $p['comprobante_url']): ?><a href="../../<?= htmlspecialchars($p['comprobante_url']) ?>" target="_blank" data-comprobante-zoom>Comprobante</a><br><?php endif; ?>
          <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" data-pago-comprobantes="<?= (int) $p['id'] ?>" title="Ver todos los comprobantes de esta compra o agregar otro (pagos en partes)">
            <i class="bi bi-receipt"></i> <?= $pc['n'] > 1 ? $pc['n'] . ' comprobantes' : ($pc['n'] === 1 ? 'Agregar otro' : 'Agregar comprobante') ?>
          </button>
          <?php if ($pc['con_monto'] > 0): ?><div class="small <?= $pc['suma'] + 0.005 >= (float) $p['monto'] ? 'text-success' : 'text-warning-emphasis' ?>">Suman $<?= number_format($pc['suma'], 2) ?> de $<?= number_format((float) $p['monto'], 2) ?></div><?php endif; ?>
        <?php elseif ($p['comprobante_url']): ?><a href="../../<?= htmlspecialchars($p['comprobante_url']) ?>" target="_blank" data-comprobante-zoom>Comprobante</a><?php endif; ?>
        <?php if ($p['direccion_envio']): ?><div class="small text-muted"><?= nl2br(htmlspecialchars($p['direccion_envio'])) ?></div><?php endif; ?>
        <?php if (!empty($p['whatsapp_telefono'])): ?>
          <div class="small text-muted" title="Puede no ser el WhatsApp del titular de la cuenta — lo escribió quien mandó el comprobante, verifica antes de confirmar si algo se ve raro.">
            <i class="bi bi-whatsapp"></i> <?= htmlspecialchars($p['whatsapp_telefono']) ?>
          </div>
        <?php endif; ?>
      </td>
      <td class="d-flex gap-2">
        <?php if ($p['origen'] === 'membresia'): ?>
          <a href="membresias.php" class="btn btn-sm btn-outline-primary">Gestionar</a>
        <?php else: ?>
          <?php
          // Confirmar/Rechazar a mano solo tiene sentido para transferencia
          // — el admin es quien de verdad decide viendo el comprobante. Un
          // pago con tarjeta pendiente nunca necesita esto: si el cobro se
          // completó, Stripe ya lo confirmó solo (checkout.php/webhook); si
          // sigue pendiente es un intento incompleto (ver pestaña
          // "Incompletos" en pagos.php), no una decisión pendiente.
          ?>
          <?php if ($p['estado'] === 'pendiente' && $p['metodo_pago'] === 'transferencia'): ?>
            <form method="post" data-ajax="accion" data-confirm="¿Confirmar este pago por transferencia? Verifica primero el comprobante — esta acción otorga el acceso de inmediato.">
              <?= csrf_field() ?>
              <input type="hidden" name="pago_id" value="<?= (int) $p['id'] ?>">
              <input type="hidden" name="accion" value="validar_pago">
              <input type="hidden" name="estado" value="confirmado">
              <?php if ($volverQs !== ''): ?><input type="hidden" name="volver_qs" value="<?= htmlspecialchars($volverQs, ENT_QUOTES) ?>"><?php endif; ?>
              <button class="btn btn-sm btn-success">Confirmar</button>
            </form>
            <form method="post" data-ajax="accion">
              <?= csrf_field() ?>
              <input type="hidden" name="pago_id" value="<?= (int) $p['id'] ?>">
              <input type="hidden" name="accion" value="validar_pago">
              <input type="hidden" name="estado" value="rechazado">
              <?php if ($volverQs !== ''): ?><input type="hidden" name="volver_qs" value="<?= htmlspecialchars($volverQs, ENT_QUOTES) ?>"><?php endif; ?>
              <button class="btn btn-sm btn-danger">Rechazar</button>
            </form>
          <?php endif; ?>
          <?php if ($p['origen'] === 'pago' && empty($p['es_combo']) && trim((string) ($p['combo_suscripcion_id'] ?? '')) === '' && ($p['curso_id'] || $p['evento_id'] || $p['producto_id'])): ?>
            <button type="button" class="btn btn-sm btn-outline-primary" data-pago-editar="<?= htmlspecialchars(json_encode(['id' => (int) $p['id'], 'usuario' => (string) $p['username_cache'], 'tipo' => $p['curso_id'] ? 'curso' : ($p['evento_id'] ? 'evento' : 'producto'), 'item_id' => (int) ($p['curso_id'] ?: $p['evento_id'] ?: $p['producto_id']), 'articulo' => (string) $p['articulo'], 'monto' => (float) $p['monto'], 'cantidad' => $p['cantidad'] !== null ? (int) $p['cantidad'] : 1, 'estado' => (string) $p['estado'], 'metodo' => (string) $p['metodo_pago'], 'stripe_url' => $stripeUrl, 'comprobante_url' => $p['comprobante_url'] ? '../../' . $p['comprobante_url'] : null]), ENT_QUOTES) ?>"><i class="bi bi-pencil"></i> Editar compra</button>
          <?php endif; ?>
          <?php if ($p['origen'] === 'pago' && $p['producto_id'] && $p['estado'] === 'confirmado'): ?>
            <form method="post" data-ajax="accion" data-confirm="¿Quitar el acceso de <?= htmlspecialchars((string) $p['username_cache'], ENT_QUOTES) ?> a este producto? Dejará de verlo como comprado, aunque el registro del pago se conserva.">
              <?= csrf_field() ?>
              <input type="hidden" name="pago_id" value="<?= (int) $p['id'] ?>">
              <input type="hidden" name="accion" value="revocar_acceso_producto">
              <?php if ($volverQs !== ''): ?><input type="hidden" name="volver_qs" value="<?= htmlspecialchars($volverQs, ENT_QUOTES) ?>"><?php endif; ?>
              <button class="btn btn-sm btn-outline-warning">Quitar acceso</button>
            </form>
          <?php endif; ?>
          <?php
          // Borrar la fila también revoca el acceso si el pago era de un
          // producto y estaba confirmado (usuario_compro_producto() solo
          // mira si existe la fila) — a diferencia de "Quitar acceso", acá
          // se pierde el historial completo, sin dejar rastro de quién lo
          // quitó. El aviso lo deja explícito para que no sea una sorpresa.
          $eliminarRevocaAcceso = $p['origen'] === 'pago' && $p['producto_id'] && $p['estado'] === 'confirmado';
          $mensajeEliminar = $eliminarRevocaAcceso
              ? '¿Eliminar este pago? Como está confirmado, esto también le quita el acceso al producto a ' . (string) $p['username_cache'] . ' — a diferencia de «Quitar acceso», aquí se pierde el historial del pago por completo. Esta acción no se puede deshacer.'
              : '¿Eliminar este pago? Esta acción no se puede deshacer.';
          ?>
          <form method="post" data-ajax="eliminar" data-confirm="<?= htmlspecialchars($mensajeEliminar, ENT_QUOTES) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="pago_id" value="<?= (int) $p['id'] ?>">
            <input type="hidden" name="accion" value="eliminar_pago">
            <?php if ($volverQs !== ''): ?><input type="hidden" name="volver_qs" value="<?= htmlspecialchars($volverQs, ENT_QUOTES) ?>"><?php endif; ?>
            <button class="btn btn-sm btn-outline-danger">Eliminar</button>
          </form>
        <?php endif; ?>
      </td>
    </tr>
    <?php
}

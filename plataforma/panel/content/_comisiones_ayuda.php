<?php
// «¿Cómo funcionan tus comisiones y retiros?» al final de Promueve y gana.
// Los números salen de la configuración real (comision_config y comision_rangos).
$ayPct = static fn($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
$ayRed = (int) ($cfg['red_activa'] ?? 0);
$ayRangos = $ayRed ? red_rangos($conn) : [];
?>
<div class="card border-0 shadow-sm mt-4" id="comisionesAyuda"><div class="card-body">
  <h3 class="h5 mb-3">¿Cómo funcionan tus comisiones y retiros?</h3>
  <div class="accordion" id="ayudaComisiones">
    <div class="accordion-item"><h4 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#ayEstados">El camino de una comisión</button></h4>
      <div id="ayEstados" class="accordion-collapse collapse" data-bs-parent="#ayudaComisiones"><div class="accordion-body small">
        <ol class="mb-2">
          <li><strong>Esperando pago:</strong> alguien compró con tu enlace (o es cliente de tu red), pero su pago aún no se confirma (por ejemplo, un OXXO o una transferencia sin validar).</li>
          <li><strong>En espera (retención):</strong> el pago ya se confirmó. La comisión espera <strong><?= htmlspecialchars(comisiones_texto_retencion($cfg)) ?></strong> antes de liberarse.</li>
          <li><strong>Disponible:</strong> pasó la retención; ya puedes pedir que te la paguemos.</li>
          <li><strong>Solicitada:</strong> la incluiste en una solicitud de retiro y estamos procesando la transferencia.</li>
          <li><strong>Pagada:</strong> te la transferimos; en «Retiros» ves la referencia SPEI.</li>
        </ol>
        <p class="mb-0"><strong>Cancelada:</strong> si la compra se reembolsa, se rechaza o se cancela antes de pagarte, la comisión se cancela y no suma a tu saldo.</p>
      </div></div></div>
    <div class="accordion-item"><h4 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#ayRetencion">¿Qué es la retención?</button></h4>
      <div id="ayRetencion" class="accordion-collapse collapse" data-bs-parent="#ayudaComisiones"><div class="accordion-body small">
        <p>Es un periodo de seguridad de <strong><?= htmlspecialchars(comisiones_texto_retencion($cfg)) ?></strong> desde que se confirma el pago de la compra. Sirve por si la persona pide un reembolso o su banco desconoce el cargo: así no se pagan comisiones de ventas que después se caen.</p>
        <p class="mb-0">Al terminar ese plazo la comisión pasa sola a <strong>Disponible</strong>. En la tabla de comisiones ves la fecha en que se libera cada una.</p>
      </div></div></div>
    <div class="accordion-item"><h4 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#ayRetiros">¿Cómo cobro?</button></h4>
      <div id="ayRetiros" class="accordion-collapse collapse" data-bs-parent="#ayudaComisiones"><div class="accordion-body small">
        <ol class="mb-2">
          <li>Guarda tus datos para SPEI: titular, banco y CLABE de 18 dígitos (se guardan cifrados).</li>
          <li>Cuando tu saldo <strong>Disponible</strong> llegue a <strong>$<?= number_format((float) $cfg['minimo_retiro'], 2) ?> MXN</strong>, pulsa «Solicitar».</li>
          <li>Se solicita todo tu saldo disponible de una vez; solo puede haber una solicitud abierta a la vez.</li>
          <li>Hacemos la transferencia SPEI y te avisamos con la referencia. En tu primer retiro validamos que la cuenta esté a tu nombre.</li>
        </ol>
        <p class="mb-0">Si rechazamos una solicitud (por ejemplo, por datos bancarios incorrectos) te avisamos el motivo y el dinero vuelve a tu saldo disponible.</p>
      </div></div></div>
    <?php if ($ayRed): ?>
    <div class="accordion-item"><h4 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#ayPlan">Plan de la red y rangos</button></h4>
      <div id="ayPlan" class="accordion-collapse collapse" data-bs-parent="#ayudaComisiones"><div class="accordion-body small">
        <p>Ganas en <strong>3 niveles</strong> sobre ventas reales (compras pagadas por clientes; no hay compra obligatoria ni cuota de inscripción):</p>
        <ul>
          <li><strong>Nivel 1 – tus ventas:</strong> el % de cada contenido (lo ves en «Enlaces para compartir»).<?= (int) ($cfg['cliente_permanente'] ?? 0) ? ' Las personas de tu red son tus clientes: sus compras cuentan como tuyas aunque no usen tu enlace.' : '' ?></li>
          <li><strong>Nivel 2 – ventas de tus directos:</strong> <?= $ayPct($cfg['nivel2_pct']) ?>% de cada venta.</li>
          <li><strong>Nivel 3 – ventas de los directos de tus directos:</strong> <?= $ayPct($cfg['nivel3_pct']) ?>% de cada venta.</li>
        </ul>
        <p>Tu <strong>rango</strong> define cuántos niveles cobras. Se calcula con lo del mes en curso o el mes pasado (el mejor de los dos):</p>
        <div class="table-responsive"><table class="table table-sm align-middle mb-2"><thead><tr><th>Rango</th><th>Mis ventas del mes</th><th>Ventas del grupo</th><th>Directos activos</th><th>Cobras</th></tr></thead><tbody>
          <?php foreach ($ayRangos as $r): ?><tr><td><strong><?= htmlspecialchars($r['nombre']) ?></strong></td><td><?= (float) $r['min_ventas_personales'] > 0 ? '$' . number_format((float) $r['min_ventas_personales'], 0) : '—' ?></td><td><?= (float) $r['min_ventas_grupo'] > 0 ? '$' . number_format((float) $r['min_ventas_grupo'], 0) : '—' ?></td><td><?= (int) $r['min_directos_activos'] ?: '—' ?></td><td><?= (int) $r['niveles'] ?> nivel<?= (int) $r['niveles'] === 1 ? '' : 'es' ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
        <p class="mb-0"><strong>Ventas del grupo</strong> = tus ventas + las de tu red hasta 3 niveles. <strong>Directo activo</strong> = persona que tú invitaste y que hizo al menos una venta en el mes. Solo cuentan ventas con el pago confirmado.</p>
      </div></div></div>
    <?php endif; ?>
  </div>
</div></div>

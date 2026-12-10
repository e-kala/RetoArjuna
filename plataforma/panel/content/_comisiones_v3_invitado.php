<?php
// Promueve y gana para quien tiene una invitación a un equipo pendiente y aún no
// es promotor(a) activo(a) (pedido 2026-12-09): la invitación y los beneficios
// van en UNA sola tarjeta. Primero la invitación (Aceptar / No, gracias),
// debajo qué obtiene y cómo funciona. Sustituye a las tarjetas «Invitaciones a
// un equipo» (_comisiones_v11.php) y «Beneficios» (_comisiones_v3.php) en ese
// caso; lo incluye _comisiones_v3_pagina.php. Los formularios son los mismos
// (accion=red11_inv_responder).
$invH = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES);
$invVarias = count($v11Recibidas) > 1;
$invBeneficios = [
    ['bi-link-45deg', 'Tu enlace y kit de promoción', 'Mensajes, imágenes y tu QR, listos para compartir.'],
    ['bi-cash-coin', 'Comisiones', 'Por las ventas elegibles con tu enlace, conforme al plan vigente.'],
    ['bi-people', 'Tu cartera y tu equipo', 'Tus clientes y, si quieres, tu propio equipo de promotores.'],
    ['bi-gift', 'Regalos', 'Regala los cursos y eventos habilitados aunque no los hayas adquirido.'],
];
$invPasos = ['Aceptas la invitación y completas tu registro: tu alta es inmediata.', 'Un(a) promotor(a) certificado(a) te da la orientación básica.', 'Si quieres, sigues formándote con otros promotores.'];
?>
<div class="card border-0 shadow-sm mb-4 overflow-hidden" id="comisionesConoce">
  <div class="card-body p-0">
    <div class="p-3 p-md-4 bg-warning-subtle border-bottom" id="redInvitaciones">
      <div class="small text-uppercase fw-semibold text-warning-emphasis mb-2" style="letter-spacing:.04em"><i class="bi bi-envelope-heart me-1"></i><?= $invVarias ? 'Tienes invitaciones' : 'Tienes una invitación' ?></div>
      <?php foreach ($v11Recibidas as $inv): $invNombre = (string) $inv['patrocinador_nombre']; ?>
      <div class="d-flex flex-wrap align-items-center gap-3<?= $invVarias ? ' bg-body rounded-3 p-2 mb-2' : '' ?>">
        <div class="d-flex align-items-center gap-3 flex-grow-1" style="min-width:240px">
        <span class="rounded-circle bg-dark text-white d-inline-flex align-items-center justify-content-center fw-semibold flex-shrink-0" style="width:44px;height:44px;font-size:1.1rem" aria-hidden="true"><?= $invH(mb_strtoupper(mb_substr($invNombre, 0, 1))) ?></span>
        <div>
          <div class="<?= $invVarias ? '' : 'fs-5 ' ?>lh-sm"><strong><?= $invH($invNombre) ?></strong> te invitó a su equipo de promotores</div>
          <div class="small text-muted mt-1">Vigente hasta el <?= $invH(date('d/m/Y', strtotime((string) $inv['expira_at']))) ?></div>
        </div>
        </div>
        <div class="d-flex gap-2 align-items-center">
          <form method="post" data-ajax-form class="m-0"><?= csrf_field() ?><input type="hidden" name="accion" value="red11_inv_responder"><input type="hidden" name="invitacion_id" value="<?= (int) $inv['id'] ?>"><input type="hidden" name="respuesta" value="aceptar"><button class="btn btn-dark px-4"><i class="bi bi-check-lg me-1"></i>Aceptar</button></form>
          <form method="post" data-ajax-form class="m-0"><?= csrf_field() ?><input type="hidden" name="accion" value="red11_inv_responder"><input type="hidden" name="invitacion_id" value="<?= (int) $inv['id'] ?>"><input type="hidden" name="respuesta" value="rechazar"><button class="btn btn-link text-secondary text-decoration-none">No, gracias</button></form>
        </div>
      </div>
      <?php endforeach; ?>
      <p class="small text-muted mb-0 mt-2">Al aceptar aparece aquí mismo el formulario para completar tu registro. Unirte a un equipo no cambia tus compras ni tu acceso<?= $invVarias ? '; puedes aceptar solo una' : '' ?>.</p>
    </div>

    <div class="p-3 p-md-4">
      <h3 class="h5 mb-1">Lo que obtienes como promotor(a) Arjuna</h3>
      <p class="small text-muted mb-3">Promueve y gana es el programa de colaboración comercial de Academia Arjuna. No necesitas comprar cursos ni tener una membresía.</p>
      <div class="row row-cols-1 row-cols-sm-2 g-3 mb-4">
        <?php foreach ($invBeneficios as [$icono, $titulo, $texto]): ?>
        <div class="col"><div class="d-flex gap-3">
          <span class="rounded-3 bg-body-secondary d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width:40px;height:40px"><i class="bi <?= $icono ?> fs-5"></i></span>
          <div><div class="fw-semibold small"><?= $invH($titulo) ?></div><div class="small text-muted"><?= $invH($texto) ?></div></div>
        </div></div>
        <?php endforeach; ?>
      </div>

      <h4 class="h6 mb-3">Cómo funciona</h4>
      <ol class="list-unstyled row row-cols-1 row-cols-md-3 g-3 mb-0">
        <?php foreach ($invPasos as $i => $paso): ?>
        <li class="col"><div class="d-flex gap-2 align-items-start h-100 border rounded-3 p-3">
          <span class="badge rounded-pill bg-dark flex-shrink-0"><?= $i + 1 ?></span><span class="small"><?= $invH($paso) ?></span>
        </div></li>
        <?php endforeach; ?>
      </ol>
    </div>

    <div class="px-3 px-md-4 py-3 border-top small text-muted"><i class="bi bi-info-circle me-1"></i>¿Solo quieres compartir algo que te gustó? Usa <strong>Regalar</strong> desde el curso o evento que adquiriste: no necesitas incorporarte a este programa y no hay comisiones.</div>
  </div>
</div>

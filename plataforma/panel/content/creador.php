<?php
// Creación de contenidos: propuestas sobre los cursos/eventos que la persona
// tiene permitidos (o nuevos, si tiene ese permiso). Flujo: borrador →
// revisión → aprobado → publicado. Quien crea NO publica: lo hace administración.
require_once __DIR__ . '/../../backend/roles_arjuna.php';
if (!roles_tiene($conn, $usuarioPerfilId, 'creador')) { echo '<div class="alert alert-secondary">Esta sección es para creadores de contenido.</div>'; return; }
$h = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES);
$permisos = roles_creador_permisos($conn, $usuarioPerfilId);
$propuestas = roles_propuestas_de($conn, $usuarioPerfilId);
$editar = null;
foreach ($propuestas as $p) if ((int) ($_GET['p'] ?? 0) === (int) $p['id'] && in_array($p['estado'], ['borrador', 'rechazado'], true)) $editar = $p;
$badge = ['borrador' => 'bg-secondary', 'revision' => 'bg-warning text-dark', 'aprobado' => 'bg-info text-dark', 'publicado' => 'bg-success', 'rechazado' => 'bg-danger'];
include __DIR__ . '/_roles_flash.php';
?>
<h2 class="h4 mb-1">Mis contenidos</h2>
<p class="text-muted">Propón contenido nuevo o cambios a lo que tienes asignado. Administración revisa, aprueba y publica.</p>
<?php if (!$permisos): ?><div class="alert alert-secondary">Aún no tienes contenidos asignados para editar.</div><?php else: ?>
<div class="card border-0 shadow-sm mb-4" id="creadorForm"><div class="card-body">
  <h3 class="h5"><?= $editar ? 'Editar propuesta' : 'Nueva propuesta' ?></h3>
  <?php if ($editar && $editar['notas_revision']): ?><div class="alert alert-warning small">Cambios pedidos: <?= $h($editar['notas_revision']) ?></div><?php endif; ?>
  <form method="post" data-ajax-form><?= csrf_field() ?><input type="hidden" name="accion" value="rol_propuesta"><?php if ($editar): ?><input type="hidden" name="propuesta_id" value="<?= (int) $editar['id'] ?>"><?php endif; ?>
    <?php if (!$editar): ?>
    <div class="mb-2"><label class="form-label small fw-semibold" for="crSobre">Sobre</label><select class="form-select" id="crSobre" required>
      <?php foreach ($permisos as $pm): ?><option value="<?= $h($pm['tipo'] . ':' . (int) $pm['contenido_id']) ?>"><?= (int) $pm['contenido_id'] ? $h(ROLES_PROGRAMAS[$pm['tipo']] . ': ' . $pm['titulo']) : $h(ROLES_PROGRAMAS[$pm['tipo']] . ' nuevo') ?></option><?php endforeach; ?>
    </select><input type="hidden" name="tipo"><input type="hidden" name="contenido_id"></div>
    <?php endif; ?>
    <div class="mb-2"><label class="form-label small fw-semibold" for="crTitulo">Título</label><input class="form-control" name="titulo" id="crTitulo" maxlength="150" required value="<?= $h($editar['titulo'] ?? '') ?>"></div>
    <div class="mb-2"><label class="form-label small fw-semibold" for="crDesc">Descripción</label><textarea class="form-control" name="descripcion" id="crDesc" rows="4"><?= $h($editar['descripcion'] ?? '') ?></textarea></div>
    <div class="mb-3"><label class="form-label small fw-semibold" for="crCont">Contenido / temario</label><textarea class="form-control" name="contenido" id="crCont" rows="6"><?= $h($editar['contenido'] ?? '') ?></textarea><div class="form-text">Precio, fechas, acceso y comisiones los define administración.</div></div>
    <div class="d-flex gap-2"><button class="btn btn-outline-dark" name="enviar" value="">Guardar borrador</button><button class="btn btn-dark" name="enviar" value="1">Enviar a revisión</button></div>
  </form>
</div></div>
<script>(function(){const s=document.getElementById('crSobre');if(!s)return;const f=s.form;function sync(){const[t,c]=s.value.split(':');f.tipo.value=t;f.contenido_id.value=c}s.addEventListener('change',sync);sync();})();</script>
<?php endif; ?>
<?php if ($propuestas): ?>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Propuesta</th><th>Sobre</th><th>Estado</th><th>Actualizada</th><th></th></tr></thead><tbody>
<?php foreach ($propuestas as $p): ?><tr><td class="fw-semibold"><?= $h($p['titulo']) ?></td><td class="small"><?= $h(ROLES_PROGRAMAS[$p['tipo']]) ?><?= $p['contenido_id'] ? '' : ' nuevo' ?></td><td><span class="badge <?= $badge[$p['estado']] ?>"><?= $h(ROLES_PROPUESTA_ESTADOS[$p['estado']]) ?></span></td><td class="small"><?= $h(date('d/m/Y H:i', strtotime((string) $p['updated_at']))) ?></td><td class="text-end"><?php if (in_array($p['estado'], ['borrador', 'rechazado'], true)): ?><a class="btn btn-sm btn-outline-secondary" href="?action=creador&amp;p=<?= (int) $p['id'] ?>">Editar</a><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>

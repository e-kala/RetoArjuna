<?php
require_once __DIR__.'/../../backend/auth.php';require_once __DIR__.'/../../backend/comisiones.php';require_once __DIR__.'/../../backend/mailer.php';require_role('admin');requerir_csrf_form();comisiones_asegurar_esquema($conn);comisiones_liberar_vencidas($conn);$mensaje='';$error='';
if($_SERVER['REQUEST_METHOD']==='POST')try{$accion=$_POST['accion']??'';
 if(in_array($accion,['pagar_retiro','rechazar_retiro'],true)&&red3_on($conn)){$s=$conn->prepare('SELECT p.usuario_id FROM comision_retiros r JOIN comision_promotores p ON p.id=r.promotor_id WHERE r.id=?');$rid=(int)($_POST['retiro_id']??0);$s->bind_param('i',$rid);$s->execute();$ru=(int)($s->get_result()->fetch_row()[0]??0);$s->close();red3_no_propio((int)$_SESSION['usuario_perfil_id'],$ru,'tu propio retiro');}
 if(str_starts_with($accion,'red3_')){$mensaje=red3_admin_accion($conn,$accion,$_POST,(int)$_SESSION['usuario_perfil_id']);}
 elseif(str_starts_with($accion,'red11_')){$mensaje=red11_admin_accion($conn,$accion,$_POST,(int)$_SESSION['usuario_perfil_id']);}
 elseif(str_starts_with($accion,'red_')){$mensaje=red_admin_accion($conn,$accion,$_POST,(int)$_SESSION['usuario_perfil_id']);}
 elseif(str_starts_with($accion,'plan_')||str_starts_with($accion,'v11_')){$mensaje=planes_admin_accion($conn,$accion,$_POST,(int)$_SESSION['usuario_perfil_id']);}
 elseif($accion==='venta_reembolso'){$mensaje=planes_admin_reembolso($conn,$_POST,(int)$_SESSION['usuario_perfil_id']);}
 elseif($accion==='config'){$activo=isset($_POST['activo'])?1:0;$generalActiva=isset($_POST['general_activa'])?1:0;$conn->query('UPDATE comision_config SET general_activa='.$generalActiva.' WHERE id=1');$pct=min(100,max(0,(float)$_POST['porcentaje']));$atrib=max(1,(int)$_POST['dias_atribucion']);$ret=max(0,(int)$_POST['dias_retencion']);$min=max(0,(float)$_POST['minimo']);$s=$conn->prepare('UPDATE comision_config SET activo=?,porcentaje_default=?,dias_atribucion=?,dias_retencion=?,minimo_retiro=? WHERE id=1');$s->bind_param('idiid',$activo,$pct,$atrib,$ret,$min);$s->execute();$s->close();$mensaje='Configuración actualizada.';}
 elseif($accion==='estado_promotor'){red11_cambiar_estado_promotor($conn,(int)$_POST['promotor_id'],(string)($_POST['estado']??''),(string)($_POST['motivo']??''),(int)$_SESSION['usuario_perfil_id']);$mensaje='Estado del promotor actualizado.';}
 elseif($accion==='pagar_retiro'){$id=(int)$_POST['retiro_id'];$referencia=trim((string)$_POST['referencia']);$comprobante=trim((string)($_POST['comprobante_url']??''));if($referencia==='')throw new RuntimeException('Captura la referencia de la transferencia.');$s=$conn->prepare("SELECT r.promotor_id,p.usuario_id,p.clabe_cifrada,u.email_cache FROM comision_retiros r JOIN comision_promotores p ON p.id=r.promotor_id JOIN usuarios_perfil u ON u.id=p.usuario_id WHERE r.id=? AND r.estado='solicitado'");$s->bind_param('i',$id);$s->execute();$r=$s->get_result()->fetch_assoc();$s->close();if(!$r)throw new RuntimeException('La solicitud ya fue procesada.');$admin=(int)$_SESSION['usuario_perfil_id'];$conn->begin_transaction();$s=$conn->prepare("UPDATE comision_retiros SET estado='pagado',referencia=?,comprobante_url=?,procesado_at=NOW(),procesado_por=? WHERE id=? AND estado='solicitado'");$s->bind_param('ssii',$referencia,$comprobante,$admin,$id);$s->execute();$s->close();$s=$conn->prepare("UPDATE comisiones SET estado='pagada' WHERE retiro_id=? AND estado='solicitada'");$s->bind_param('i',$id);$s->execute();$s->close();$s=$conn->prepare('UPDATE comision_promotores SET datos_validados_at=COALESCE(datos_validados_at,NOW()),datos_validados_por=COALESCE(datos_validados_por,?) WHERE id=?');$s->bind_param('ii',$admin,$r['promotor_id']);$s->execute();$s->close();$conn->commit();notificacion_crear((int)$r['usuario_id'],'aviso_admin','Pago de comisión realizado','Tu retiro fue pagado. Referencia: '.$referencia,BASE_URL.'/panel/dashboard.php?action=comisiones');if($r['email_cache'])enviar_email((int)$r['usuario_id'],$r['email_cache'],'Pago de comisión realizado',plantilla_email('Pago de comisión realizado','Tu retiro de comisiones fue pagado.<br><strong>Referencia:</strong> '.htmlspecialchars($referencia),'Ver mis comisiones',SITE_URL.'/panel/dashboard.php?action=comisiones'),'comision_pagada');$mensaje='Retiro marcado como pagado.';}
 elseif($accion==='rechazar_retiro'){$id=(int)$_POST['retiro_id'];$nota=trim((string)($_POST['nota']??''));$conn->begin_transaction();$s=$conn->prepare("UPDATE comision_retiros SET estado='rechazado',nota=?,procesado_at=NOW(),procesado_por=? WHERE id=? AND estado='solicitado'");$admin=(int)$_SESSION['usuario_perfil_id'];$s->bind_param('sii',$nota,$admin,$id);$s->execute();if(!$s->affected_rows)throw new RuntimeException('La solicitud ya fue procesada.');$s->close();$s=$conn->prepare("UPDATE comisiones SET estado='disponible',retiro_id=NULL WHERE retiro_id=? AND estado='solicitada'");$s->bind_param('i',$id);$s->execute();$s->close();$conn->commit();
  // Avisar a la persona: antes el rechazo no le llegaba y solo veía su saldo regresar.
  $s=$conn->prepare('SELECT r.monto,p.usuario_id,u.email_cache FROM comision_retiros r JOIN comision_promotores p ON p.id=r.promotor_id JOIN usuarios_perfil u ON u.id=p.usuario_id WHERE r.id=?');$s->bind_param('i',$id);$s->execute();$rr=$s->get_result()->fetch_assoc();$s->close();
  if($rr){$motivo=$nota!==''?$nota:'sin detalle';notificacion_crear((int)$rr['usuario_id'],'aviso_admin','Solicitud de retiro rechazada','Motivo: '.$motivo.'. Los $'.number_format((float)$rr['monto'],2).' regresaron a tu saldo disponible; corrige lo necesario y vuelve a solicitarlo.',BASE_URL.'/panel/dashboard.php?action=comisiones');if($rr['email_cache'])enviar_email((int)$rr['usuario_id'],$rr['email_cache'],'Solicitud de retiro rechazada',plantilla_email('Solicitud de retiro rechazada','Revisamos tu solicitud de retiro por <strong>$'.number_format((float)$rr['monto'],2).' MXN</strong> y no pudimos procesarla.<br><strong>Motivo:</strong> '.htmlspecialchars($motivo).'<br><br>El monto regresó a tu saldo disponible. Corrige lo necesario y vuelve a solicitarlo.','Ver mis comisiones',SITE_URL.'/panel/dashboard.php?action=comisiones'),'comision_rechazada');}
  $mensaje='Solicitud rechazada, saldo devuelto y persona avisada.';}
 elseif($accion==='regla'){[$tipo,$item]=array_pad(explode(':',(string)($_POST['contenido']??''),2),2,0);$item=(int)$item;if(!in_array($tipo,['curso','evento','producto','membresia'],true)||!$item)throw new RuntimeException('Elige el contenido.');if(($v=comisiones_regla_validar_post($_POST))!=='')throw new RuntimeException($v);if(!isset($_POST['com_especifica'])&&!comisiones_regla($conn,$tipo,$item))throw new RuntimeException('Activa «Usar comisión específica» para crear la regla.');comisiones_regla_guardar_post($conn,$tipo,$item,$_POST);$mensaje='Comisión específica guardada.';}
 elseif($accion==='regla_switch'){$id=(int)$_POST['regla_id'];$v=isset($_POST['activo'])?1:0;$s=$conn->prepare('UPDATE comision_reglas SET activo=? WHERE id=?');$s->bind_param('ii',$v,$id);$s->execute();$s->close();$mensaje=$v?'Comisión específica activada.':'Comisión específica apagada: ese contenido usa la general.';}
 elseif($accion==='elegible'){$excluir=($_POST['valor']??'')==='0';$n=0;foreach((array)($_POST['items']??[]) as $clave){[$t,$i]=array_pad(explode(':',(string)$clave,2),2,0);if(in_array($t,['curso','evento','producto'],true)&&(int)$i>0){comisiones_set_excluir($conn,$t,(int)$i,$excluir);$n++;}}$mensaje=$n===1?($excluir?'Contenido excluido: ya no aparece para promotores ni paga comisión.':'Contenido elegible de nuevo para promotores.'):($excluir?"{$n} contenidos excluidos para promotores.":"{$n} contenidos elegibles de nuevo.");}
 elseif($accion==='regla_quitar'){comisiones_regla_quitar($conn,(int)$_POST['regla_id']);$mensaje='Regla específica quitada. La elegibilidad del contenido no cambió.';}
}catch(Throwable $e){$conn->rollback();$error=$e->getMessage();}
$cfg=comisiones_config($conn);$retiros=$conn->query("SELECT r.*,p.titular,p.banco,p.clabe_cifrada,p.clabe_ultimos4,p.datos_validados_at,u.username_cache,u.email_cache FROM comision_retiros r JOIN comision_promotores p ON p.id=r.promotor_id JOIN usuarios_perfil u ON u.id=p.usuario_id ORDER BY FIELD(r.estado,'solicitado','pagado','rechazado'),r.id DESC LIMIT 100")->fetch_all(MYSQLI_ASSOC);$promotores=$conn->query("SELECT p.*,u.username_cache,u.email_cache,u.es_prueba,rp.patrocinador_id,pu.username_cache patrocinador_nombre,(SELECT COUNT(*) FROM red_patrocinios x WHERE x.patrocinador_id=p.usuario_id) directos,COUNT(CASE WHEN c.nivel=1 AND ".red_sql_venta_real('c','cu')." THEN 1 END) ventas,COALESCE(SUM(CASE WHEN c.nivel=1 AND ".red_sql_venta_real('c','cu')." THEN c.monto_base ELSE 0 END),0) vendido,COALESCE(SUM(CASE WHEN ".red_sql_venta_real('c','cu')." THEN c.monto_comision ELSE 0 END),0) generado FROM comision_promotores p JOIN usuarios_perfil u ON u.id=p.usuario_id LEFT JOIN red_patrocinios rp ON rp.usuario_id=p.usuario_id LEFT JOIN usuarios_perfil pu ON pu.id=rp.patrocinador_id LEFT JOIN comisiones c ON c.promotor_id=p.id LEFT JOIN usuarios_perfil cu ON cu.id=c.comprador_id GROUP BY p.id ORDER BY generado DESC, directos DESC")->fetch_all(MYSQLI_ASSOC);
$retiroIds=array_map(fn($r)=>(int)$r['id'],$retiros);$retiroDetalle=[];
if($retiroIds){foreach($conn->query("SELECT c.retiro_id,c.nivel,c.monto_comision,c.created_at,COALESCE(cu.titulo,ev.titulo,pr.nombre,m.nombre,'Contenido') item FROM comisiones c LEFT JOIN cursos cu ON c.tipo='curso' AND cu.id=c.item_id LEFT JOIN eventos ev ON c.tipo='evento' AND ev.id=c.item_id LEFT JOIN productos pr ON c.tipo='producto' AND pr.id=c.item_id LEFT JOIN membresias m ON c.tipo='membresia' AND m.id=c.item_id WHERE c.retiro_id IN (".implode(',',$retiroIds).") ORDER BY c.id") as $c)$retiroDetalle[(int)$c['retiro_id']][]=$c;}
$rangosLista=red_rangos($conn);$pageTitle='Comisiones';include __DIR__.'/_header.php';
?>
<h1 class="h4 mb-1">Programa de comisiones</h1><p class="text-muted small mb-3">Centro de control para activar contenidos, definir reglas y comprobar lo que el promotor verá en su kit.</p><?php if($mensaje):?><div class="alert alert-success"><?=htmlspecialchars($mensaje)?></div><?php endif;?><?php if($error):?><div class="alert alert-danger"><?=htmlspecialchars($error)?></div><?php endif;?>
<?php $ceAdmin=true; include __DIR__.'/../content/_comprobar_enlace.php'; ?>
<div class="accordion pf-admin-accordion" id="comisionesAdmin"><div class="accordion-item"><h2 class="accordion-header"><button class="accordion-button" data-bs-toggle="collapse" data-bs-target="#conf">Configuración</button></h2><div id="conf" class="accordion-collapse collapse show"><div class="accordion-body"><p class="small text-muted mb-3">La comisión específica tiene prioridad sobre la general cuando está vigente.</p><form method="post" class="row g-3"><?=csrf_field()?><input type="hidden" name="accion" value="config">
<div class="col-md-6"><div class="border rounded-3 p-3 h-100 d-flex justify-content-between gap-3"><div><label class="fw-semibold" for="ca">Programa activo</label><div class="small text-muted">Permite el acceso a Promueve y gana. Pausado: el kit y los enlaces quedan vacíos; las comisiones ya generadas no cambian.</div></div><div class="form-check form-switch fs-4 mb-0"><input class="form-check-input" type="checkbox" role="switch" name="activo" id="ca" <?=(int)$cfg['activo']?'checked':''?>></div></div></div>
<div class="col-md-6"><div class="border rounded-3 p-3 h-100 d-flex justify-content-between gap-3"><div><label class="fw-semibold" for="cga">Comisión general activa</label><div class="small text-muted">Apagada: solo pagan las reglas específicas vigentes.</div></div><div class="form-check form-switch fs-4 mb-0"><input class="form-check-input" type="checkbox" role="switch" name="general_activa" id="cga" <?=(int)($cfg['general_activa']??1)?'checked':''?>></div></div></div>
<div class="col-6 col-lg-3"><label class="form-label small fw-semibold" for="cPct">Comisión general</label><div class="input-group"><input type="number" step=".01" min="0" max="100" name="porcentaje" id="cPct" class="form-control" value="<?=rtrim(rtrim($cfg['porcentaje_default'],'0'),'.')?>"><span class="input-group-text">%</span></div></div>
<div class="col-6 col-lg-3"><label class="form-label small fw-semibold" for="cAtr">Atribución</label><div class="input-group"><input type="number" min="1" name="dias_atribucion" id="cAtr" class="form-control" value="<?=$cfg['dias_atribucion']?>"><span class="input-group-text">días</span></div><div class="form-text">Cuánto dura la referencia del enlace en el navegador del cliente.</div></div>
<div class="col-6 col-lg-3"><label class="form-label small fw-semibold" for="cRet">Retención</label><div class="input-group"><input type="number" min="0" name="dias_retencion" id="cRet" class="form-control" value="<?=$cfg['dias_retencion']?>"><span class="input-group-text">días</span></div><div class="form-text">Días que cada comisión espera, desde que se confirma el pago, antes de poder cobrarse. Colchón por reembolsos o contracargos.</div></div>
<div class="col-6 col-lg-3"><label class="form-label small fw-semibold" for="cMin">Retiro mínimo</label><div class="input-group"><span class="input-group-text">$</span><input type="number" step=".01" min="0" name="minimo" id="cMin" class="form-control" value="<?=$cfg['minimo_retiro']?>"></div></div>
<div class="col-12"><button class="btn btn-primary">Guardar</button></div></form></div></div></div>
<?php if(is_file(__DIR__.'/_kit_promotor_elegibles.php'))include __DIR__.'/_kit_promotor_elegibles.php';?><?php include __DIR__.'/_comisiones_vse_seccion.php';?><?php include __DIR__.'/_comisiones_reglas_seccion.php';?><?php include __DIR__.'/_comisiones_red_seccion.php';?><?php include __DIR__.'/_comisiones_planes_seccion.php';?><?php include __DIR__.'/_comisiones_relaciones_seccion.php';?><?php include __DIR__.'/_comisiones_v3_seccion.php';?>
<?php $retPend=count(array_filter($retiros,fn($r)=>$r['estado']==='solicitado'));$retTotPend=array_sum(array_map(fn($r)=>$r['estado']==='solicitado'?(float)$r['monto']:0,$retiros));$abrirRet=in_array($_POST['accion']??'',['pagar_retiro','rechazar_retiro'],true);?>
<div class="accordion-item"><h2 class="accordion-header"><button class="accordion-button <?=$abrirRet?'':'collapsed'?>" data-bs-toggle="collapse" data-bs-target="#ret">Retiros<?php if($retPend):?> <span class="badge bg-warning text-dark ms-2"><?=$retPend?> por pagar · $<?=number_format($retTotPend,2)?></span><?php endif;?></button></h2><div id="ret" class="accordion-collapse collapse <?=$abrirRet?'show':''?>"><div class="accordion-body">
<div class="alert alert-light border small"><strong>Cómo funciona:</strong> la persona pide todo su saldo <em>disponible</em> (ya pasó la retención de <?=(int)$cfg['dias_retencion']?> días desde que se confirmó cada compra) cuando llega al mínimo de $<?=number_format((float)$cfg['minimo_retiro'],2)?>. Haz la transferencia SPEI y márcala como pagada con la referencia: le llega aviso y correo. Si la rechazas, el dinero vuelve a su saldo y se le avisa el motivo. En el primer retiro valida que la cuenta esté a su nombre.</div>
<div class="btn-group btn-group-sm mb-3" role="group" aria-label="Filtrar retiros" id="retFiltro"><?php foreach([''=>'Todos','solicitado'=>'Por pagar','pagado'=>'Pagados','rechazado'=>'Rechazados'] as $k=>$t):?><button type="button" class="btn btn-outline-dark <?=$k===($retPend?'solicitado':'')?'active':''?>" data-ret-filtro="<?=$k?>"><?=$t?></button><?php endforeach;?></div>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Persona</th><th>Monto</th><th>Cuenta SPEI</th><th>Estado</th><th>Acciones</th></tr></thead><tbody><?php foreach($retiros as $r):$clabe=comisiones_descifrar($r['clabe_cifrada']);?>
<tr data-ret-estado="<?=htmlspecialchars($r['estado'])?>"><td><?=htmlspecialchars($r['username_cache'])?><br><small class="text-muted"><?=htmlspecialchars((string)$r['email_cache'])?></small><br><small><?=$r['datos_validados_at']?'<span class="text-success">Datos validados</span>':'<span class="text-warning">Primer retiro: validar que la cuenta sea suya</span>'?></small></td>
<td><strong>$<?=number_format((float)$r['monto'],2)?></strong><?php if(!empty($r['recalculado_at'])&&$r['estado']==='solicitado'):?><br><span class="badge bg-warning text-dark">Recalculado por reembolso: revisa antes de transferir</span><?php endif;?><br><small class="text-muted"><?=htmlspecialchars(date('d/m/Y H:i',strtotime($r['solicitado_at'])))?></small><?php if(!empty($retiroDetalle[(int)$r['id']])):?><details class="small mt-1"><summary><?=count($retiroDetalle[(int)$r['id']])?> comisión(es)</summary><ul class="mb-0 ps-3"><?php foreach($retiroDetalle[(int)$r['id']] as $c):?><li><?=htmlspecialchars($c['item'])?> · <?=(int)$c['nivel']===1?'directa':'nivel '.(int)$c['nivel']?> · $<?=number_format((float)$c['monto_comision'],2)?></li><?php endforeach;?></ul></details><?php endif;?></td>
<td><?=htmlspecialchars((string)$r['titular'])?><br><?=htmlspecialchars((string)$r['banco'])?><br><code><?=htmlspecialchars($clabe)?></code><?php if($clabe!==''):?> <button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-copiar-clabe="<?=htmlspecialchars($clabe)?>">copiar</button><?php endif;?></td>
<td><span class="badge <?=['solicitado'=>'bg-warning text-dark','pagado'=>'bg-success','rechazado'=>'bg-danger'][$r['estado']]??'bg-secondary'?>"><?=htmlspecialchars(['solicitado'=>'por pagar','pagado'=>'pagado','rechazado'=>'rechazado'][$r['estado']]??$r['estado'])?></span><?php if($r['procesado_at']):?><br><small class="text-muted"><?=htmlspecialchars(date('d/m/Y',strtotime($r['procesado_at'])))?></small><?php endif;?></td>
<td><?php if($r['estado']==='solicitado'):?><form method="post" class="d-flex flex-wrap gap-1 mb-1"><?=csrf_field()?><input type="hidden" name="accion" value="pagar_retiro"><input type="hidden" name="retiro_id" value="<?=$r['id']?>"><input class="form-control form-control-sm" name="referencia" placeholder="Referencia SPEI" required><input class="form-control form-control-sm" name="comprobante_url" placeholder="URL del comprobante (opcional)"><button class="btn btn-sm btn-success" onclick="return confirm('¿Confirmas que la transferencia ya fue realizada?')">Marcar pagado</button></form><form method="post" class="d-flex gap-1"><?=csrf_field()?><input type="hidden" name="accion" value="rechazar_retiro"><input type="hidden" name="retiro_id" value="<?=$r['id']?>"><input class="form-control form-control-sm" name="nota" placeholder="Motivo (se le envía)" required><button class="btn btn-sm btn-outline-danger">Rechazar</button></form><?php elseif($r['estado']==='pagado'):?>Ref. <strong><?=htmlspecialchars((string)$r['referencia'])?></strong><?php if(!empty($r['comprobante_url'])):?><br><a href="<?=htmlspecialchars($r['comprobante_url'])?>" target="_blank" rel="noopener" class="small">comprobante</a><?php endif;?><?php else:?><small>Motivo: <?=htmlspecialchars((string)($r['nota']?:'—'))?></small><?php endif;?></td></tr><?php endforeach;?>
<?php if(!$retiros):?><tr><td colspan="5" class="text-muted text-center">No hay solicitudes.</td></tr><?php endif;?><tr id="retVacio" hidden><td colspan="5" class="text-muted text-center">No hay retiros en este estado.</td></tr></tbody></table></div></div></div></div>
<div class="accordion-item"><h2 class="accordion-header"><button class="accordion-button <?=($_POST['accion']??'')==='red_rango_minimo'||($_POST['accion']??'')==='estado_promotor'?'':'collapsed'?>" data-bs-toggle="collapse" data-bs-target="#pro">Promotores</button></h2><div id="pro" class="accordion-collapse collapse <?=($_POST['accion']??'')==='red_rango_minimo'||($_POST['accion']??'')==='estado_promotor'?'show':''?>"><div class="accordion-body">
<p class="small text-muted">Ventas y montos cuentan solo ventas reales. «Rango mínimo» garantiza un rango aunque aún no lo alcance por ventas (útil para arrancar a una líder), con motivo y, si quieres, fecha de vencimiento; si logra uno más alto, vale el más alto. Estados: invitado (aún no acepta términos), activo, suspendido y retirado; suspendido/retirado no generan comisiones nuevas y conservan su historial.</p>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Persona</th><th>Código</th><th>Rango</th><th>Patrocinador(a)</th><th>Red</th><th>Ventas reales</th><th>Comisiones</th><th>Estado</th></tr></thead><tbody><?php foreach($promotores as $p):$rg=(int)($cfg['red_activa']??0)?red_rango($conn,(int)$p['usuario_id']):null;?><tr>
<td><?=htmlspecialchars($p['username_cache'])?><?=(int)$p['es_prueba']?' <span class="badge bg-secondary">prueba</span>':''?><br><small><?=htmlspecialchars($p['email_cache'])?></small></td><td><code><?=$p['codigo']?></code></td>
<td><?php if($rg):?><span class="badge bg-dark"><?=htmlspecialchars($rg['rango']['nombre'])?></span><?php endif;?><?php if($p['rango_minimo_id']):$rmN='';foreach($rangosLista as $rl)if((int)$rl['id']===(int)$p['rango_minimo_id'])$rmN=$rl['nombre'];$rmVencido=$p['rango_minimo_vence']&&strtotime($p['rango_minimo_vence'])<=time();?><div class="small <?=$rmVencido?'text-decoration-line-through text-muted':''?>">Mín. <?=htmlspecialchars($rmN)?><?=$p['rango_minimo_vence']?' · hasta '.date('d/m/Y',strtotime($p['rango_minimo_vence'])):''?></div><?php if($p['rango_minimo_motivo']):?><div class="small text-muted text-truncate" style="max-width:180px" title="<?=htmlspecialchars($p['rango_minimo_motivo'])?>"><?=htmlspecialchars($p['rango_minimo_motivo'])?></div><?php endif;?><?php endif;?></td>
<td><?=$p['patrocinador_id']?htmlspecialchars($p['patrocinador_nombre']):'<span class="text-muted">—</span>'?></td>
<td><a href="?red_arbol=<?=(int)$p['usuario_id']?>#redPatro"><?=(int)$p['directos']?> directo(s)</a></td>
<td><?=(int)$p['ventas']?> · $<?=number_format((float)$p['vendido'],2)?></td><td>$<?=number_format((float)$p['generado'],2)?></td>
<td><?php $peEst=$p['estado']==='bloqueado'?'suspendido':$p['estado'];?><span class="badge <?=['activo'=>'bg-success','invitado'=>'bg-warning text-dark','suspendido'=>'bg-danger','retirado'=>'bg-secondary'][$peEst]??'bg-light'?>"><?=RED11_ROLES_PROMOTOR[$peEst]??$peEst?></span><div class="small text-muted">Términos: <?=$p['terminos_version']===null?'sin aceptar':($p['terminos_version']==='legado'?'legado':htmlspecialchars($p['terminos_version']))?></div><?php if($p['estado_motivo']):?><div class="small text-muted text-truncate" style="max-width:160px" title="<?=htmlspecialchars($p['estado_motivo'])?>"><?=htmlspecialchars($p['estado_motivo'])?></div><?php endif;?>
<button type="button" class="btn btn-sm btn-outline-secondary mt-1" data-promotor-editar="<?=htmlspecialchars(json_encode(['id'=>(int)$p['id'],'nombre'=>$p['username_cache'],'estado'=>$peEst,'rango_minimo_id'=>(int)$p['rango_minimo_id'],'vence'=>$p['rango_minimo_vence']?substr($p['rango_minimo_vence'],0,10):'','motivo_rango'=>(string)$p['rango_minimo_motivo']],JSON_UNESCAPED_UNICODE),ENT_QUOTES)?>">Editar</button></td></tr><?php endforeach;?></tbody></table></div></div></div></div>
<script>
(function(){
  var filtros=document.querySelectorAll('[data-ret-filtro]'),vacio=document.getElementById('retVacio');
  function aplicar(estado){var n=0;document.querySelectorAll('tr[data-ret-estado]').forEach(function(tr){var ver=!estado||tr.dataset.retEstado===estado;tr.hidden=!ver;if(ver)n++;});if(vacio)vacio.hidden=n>0||!document.querySelector('tr[data-ret-estado]');filtros.forEach(function(b){b.classList.toggle('active',b.dataset.retFiltro===estado);});}
  filtros.forEach(function(b){b.addEventListener('click',function(){aplicar(b.dataset.retFiltro);});});
  var activo=document.querySelector('[data-ret-filtro].active');aplicar(activo?activo.dataset.retFiltro:'');
  document.querySelectorAll('[data-copiar-clabe]').forEach(function(b){b.addEventListener('click',function(){navigator.clipboard.writeText(b.dataset.copiarClabe).then(function(){b.textContent='copiada';setTimeout(function(){b.textContent='copiar';},1500);}).catch(function(){b.textContent='selecciónala a mano';});});});
})();
</script>
<script>
// Secciones en tarjetas: cada .accordion-item de #comisionesAdmin se vuelve una tarjeta;
// su contenido se muestra en un solo panel debajo, sin recargar. Sin JS queda el acordeón.
// Los paneles conservan la clase «collapse show» (los partials abren el suyo por hash con
// bootstrap.Collapse.show(), que así no hace nada); la visibilidad la manda `hidden`.
(function () {
  var acc = document.getElementById('comisionesAdmin');
  if (!acc) return;
  var info = {
    conf: ['bi-sliders', 'Programa, % general, atribución, retención y retiro mínimo'],
    ele: ['bi-grid-3x3-gap', 'Qué cursos, eventos y productos pueden promover'],
    reg: ['bi-percent', 'Un % propio por contenido y su vigencia'],
    redPlan: ['bi-diagram-3', 'Niveles 2 y 3, cliente permanente y rangos'],
    redPatro: ['bi-people', 'Asignar patrocinador(a), árboles e historial'],
    redVentas: ['bi-receipt', 'Ventas y comisiones, con filtro de ventas reales'],
    ret: ['bi-bank', 'Solicitudes de pago por SPEI'],
    pro: ['bi-person-badge', 'Rango, red y ventas de cada promotor'],
    planes: ['bi-layers', 'Arquitectura v1.1: planes por producto, tope, base sin IVA, reembolsos'],
    relaciones: ['bi-diagram-3', 'v1.1: origen comercial, invitaciones, reparto 70/30, descuentos y becas, rangos'],
    rolesv3: ['bi-shield-check', 'v3: migración de automáticos, reserva por suspensión, fondo y controversias']
  };
  var alias = { reglas: 'reg', elegibles: 'ele' };
  var rejilla = document.createElement('div');
  rejilla.className = 'row row-cols-2 row-cols-lg-4 g-2 g-md-3 mb-3';
  rejilla.setAttribute('role', 'tablist');
  rejilla.setAttribute('aria-label', 'Secciones de comisiones');
  var marco = document.createElement('div');
  marco.className = 'card border-0 shadow-sm mb-4';
  var cuerpo = document.createElement('div');
  cuerpo.className = 'card-body p-3 p-md-4';
  marco.appendChild(cuerpo);
  var tarjetas = [], paneles = [], inicial = null;

  Array.prototype.forEach.call(acc.querySelectorAll(':scope > .accordion-item'), function (item) {
    var boton = item.querySelector('.accordion-button'), panel = item.querySelector(':scope > .accordion-collapse');
    if (!boton || !panel || !panel.id) return;
    var id = panel.id, datos = info[id] || ['bi-folder2', ''];
    // conf, ele y reg vienen abiertas siempre (diseño del acordeón); otra abierta por el servidor
    // (tras guardar, buscar o filtrar en ella) es la que se muestra. Si no hay, Configuración.
    if (panel.classList.contains('show') && ['conf', 'ele', 'reg'].indexOf(id) === -1) inicial = id;
    var col = document.createElement('div'); col.className = 'col';
    var t = document.createElement('button');
    t.type = 'button'; t.id = 'tarjeta-' + id; t.className = 'card h-100 w-100 text-start border p-2 p-md-3 bg-body';
    t.setAttribute('role', 'tab'); t.setAttribute('aria-controls', id); t.setAttribute('aria-selected', 'false');
    t.innerHTML = '<span class="d-flex flex-column flex-md-row align-items-start gap-2 gap-md-3"><i class="bi ' + datos[0] + ' fs-4 text-warning" aria-hidden="true"></i>'
      + '<span class="d-block"><span class="d-block fw-bold">' + boton.innerHTML + '</span>'
      + (datos[1] ? '<span class="d-block small text-muted mt-1">' + datos[1] + '</span>' : '') + '</span></span>';
    // Los textos secundarios del encabezado (p. ej. «2 elegibles · 0 excluidos») se ven igual en la tarjeta.
    t.addEventListener('click', function () { abrir(id, true); });
    col.appendChild(t); rejilla.appendChild(col); tarjetas.push(t);
    panel.classList.add('show');
    panel.setAttribute('role', 'tabpanel'); panel.setAttribute('aria-labelledby', t.id);
    panel.hidden = true;
    cuerpo.appendChild(panel); paneles.push(panel);
  });
  if (!tarjetas.length) return;
  acc.hidden = true;
  acc.parentNode.insertBefore(rejilla, acc);
  acc.parentNode.insertBefore(marco, acc);

  function abrir(id, desplazar) {
    var hay = false;
    paneles.forEach(function (p) { p.hidden = p.id !== id; if (p.id === id) hay = true; });
    if (!hay) return;
    marco.hidden = false;
    tarjetas.forEach(function (t) {
      var activa = t.getAttribute('aria-controls') === id;
      t.setAttribute('aria-selected', activa ? 'true' : 'false');
      // Estilo en línea: el tema del admin pisa border-warning de Bootstrap en .card.
      t.style.borderColor = activa ? '#f7931e' : ''; t.style.boxShadow = activa ? '0 0 0 2px #f7931e' : ''; t.style.backgroundColor = activa ? 'rgba(247,147,30,.08)' : '';
    });
    try { history.replaceState(null, '', location.pathname + location.search + '#' + id); } catch (e) {}
    if (desplazar) marco.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
  function desdeHash() { var h = location.hash.slice(1); h = alias[h] || h; if (h && document.getElementById(h) && info[h] !== undefined) { abrir(h, false); return true; } return false; }
  window.addEventListener('hashchange', desdeHash);
  if (!desdeHash()) abrir(inicial || 'conf', false);
})();
</script>
</div></div>
<?php include __DIR__.'/_footer.php';?>

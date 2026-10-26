<?php
require_once __DIR__.'/../../backend/auth.php';
require_once __DIR__.'/../../backend/quiz_dinamico.php';
require_role('admin'); requerir_csrf_form();

$id=(int)($_GET['id']??$_POST['id']??0);
$quiz=['titulo'=>'','descripcion'=>'','estado'=>'borrador'];
if($id){$s=$conn->prepare('SELECT * FROM quiz_dinamico WHERE id=?');$s->bind_param('i',$id);$s->execute();$quiz=$s->get_result()->fetch_assoc()?:$quiz;$s->close();}
$bloqueado = $id ? quiz_dinamico_tiene_sesiones($conn, $id) : false;

$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    $titulo=trim($_POST['titulo']??'');
    $descripcion=trim($_POST['descripcion']??'');
    $estado=$_POST['estado']==='publicado'?'publicado':'borrador';

    if($titulo===''){
        $error='El título es obligatorio.';
    } else {
        $conn->begin_transaction();
        try{
            if($id){
                $s=$conn->prepare('UPDATE quiz_dinamico SET titulo=?,descripcion=?,estado=? WHERE id=?');
                $s->bind_param('sssi',$titulo,$descripcion,$estado,$id);
            } else {
                $s=$conn->prepare('INSERT INTO quiz_dinamico(titulo,descripcion,estado) VALUES(?,?,?)');
                $s->bind_param('sss',$titulo,$descripcion,$estado);
            }
            $s->execute();
            $id=$id?:$s->insert_id;
            $s->close();

            if(!$bloqueado){
                // Reemplazo total de preguntas/opciones (igual que
                // ruta_form.php con sus items) — el mapeo temp_id -> id_real
                // se construye en dos pasadas porque una opción puede
                // apuntar a una pregunta que todavía no existía al insertarla.
                $s=$conn->prepare('DELETE FROM quiz_dinamico_preguntas WHERE quiz_id=?');
                $s->bind_param('i',$id); $s->execute(); $s->close();

                $pTempIds=$_POST['pregunta_temp_id']??[];
                $pTipos=$_POST['pregunta_tipo']??[];
                $pEnunciados=$_POST['pregunta_enunciado']??[];
                $pAyudas=$_POST['pregunta_ayuda']??[];
                $pSiguientesTemp=$_POST['pregunta_siguiente_temp_id']??[];

                $mapaIdReal=[]; // temp_id (string) => id real (int)
                $preguntaInicialTemp=trim((string)($_POST['pregunta_inicial_temp_id']??''));

                $sIns=$conn->prepare('INSERT INTO quiz_dinamico_preguntas(quiz_id,tipo,enunciado,ayuda,orden) VALUES(?,?,?,?,?)');
                foreach($pTempIds as $i=>$tempId){
                    $tempId=trim((string)$tempId);
                    $enunciado=trim((string)($pEnunciados[$i]??''));
                    if($tempId===''||$enunciado==='')continue;
                    $tipoP=in_array($pTipos[$i]??'',['opcion_unica','texto_libre'],true)?$pTipos[$i]:'opcion_unica';
                    $ayuda=trim((string)($pAyudas[$i]??''))?:null;
                    $orden=$i+1;
                    $sIns->bind_param('isssi',$id,$tipoP,$enunciado,$ayuda,$orden);
                    $sIns->execute();
                    $mapaIdReal[$tempId]=$sIns->insert_id;
                }
                $sIns->close();

                // Opciones: arrays paralelos propios, con opcion_pregunta_temp_id
                // indicando a qué pregunta (por temp_id) pertenece cada opción.
                $oPreguntaTemp=$_POST['opcion_pregunta_temp_id']??[];
                $oTextos=$_POST['opcion_texto']??[];
                $oSiguientesTemp=$_POST['opcion_siguiente_temp_id']??[];
                $ordenPorPregunta=[];
                $sInsOp=$conn->prepare('INSERT INTO quiz_dinamico_opciones(pregunta_id,texto,orden) VALUES(?,?,?)');
                $mapaOpcionIdReal=[]; // índice del array opcion_* => id real, para la 2a pasada de siguiente_pregunta_id
                foreach($oPreguntaTemp as $i=>$tempId){
                    $tempId=trim((string)$tempId);
                    $texto=trim((string)($oTextos[$i]??''));
                    if($tempId===''||$texto===''||!isset($mapaIdReal[$tempId]))continue;
                    $preguntaIdReal=$mapaIdReal[$tempId];
                    $ordenPorPregunta[$tempId]=($ordenPorPregunta[$tempId]??0)+1;
                    $sInsOp->bind_param('isi',$preguntaIdReal,$texto,$ordenPorPregunta[$tempId]);
                    $sInsOp->execute();
                    $mapaOpcionIdReal[$i]=$sInsOp->insert_id;
                }
                $sInsOp->close();

                // 2a pasada: fijar siguiente_pregunta_id de preguntas texto_libre
                $sUpdP=$conn->prepare('UPDATE quiz_dinamico_preguntas SET siguiente_pregunta_id=? WHERE id=?');
                foreach($pTempIds as $i=>$tempId){
                    $tempId=trim((string)$tempId);
                    if($tempId===''||!isset($mapaIdReal[$tempId]))continue;
                    $destTemp=trim((string)($pSiguientesTemp[$i]??''));
                    $destId=($destTemp!==''&&isset($mapaIdReal[$destTemp]))?$mapaIdReal[$destTemp]:null;
                    $preguntaIdReal=$mapaIdReal[$tempId];
                    $sUpdP->bind_param('ii',$destId,$preguntaIdReal);
                    $sUpdP->execute();
                }
                $sUpdP->close();

                // 2a pasada: fijar siguiente_pregunta_id de cada opción
                $sUpdOp=$conn->prepare('UPDATE quiz_dinamico_opciones SET siguiente_pregunta_id=? WHERE id=?');
                foreach($oPreguntaTemp as $i=>$tempId){
                    if(!isset($mapaOpcionIdReal[$i]))continue;
                    $destTemp=trim((string)($oSiguientesTemp[$i]??''));
                    $destId=($destTemp!==''&&isset($mapaIdReal[$destTemp]))?$mapaIdReal[$destTemp]:null;
                    $opcionIdReal=$mapaOpcionIdReal[$i];
                    $sUpdOp->bind_param('ii',$destId,$opcionIdReal);
                    $sUpdOp->execute();
                }
                $sUpdOp->close();

                $preguntaInicialId=($preguntaInicialTemp!==''&&isset($mapaIdReal[$preguntaInicialTemp]))?$mapaIdReal[$preguntaInicialTemp]:null;
                $s=$conn->prepare('UPDATE quiz_dinamico SET pregunta_inicial_id=? WHERE id=?');
                $s->bind_param('ii',$preguntaInicialId,$id);
                $s->execute(); $s->close();

                $preguntasGuardadas=quiz_dinamico_preguntas($conn,$id);
                $errorGrafo=quiz_dinamico_validar_grafo($preguntasGuardadas,$preguntaInicialId);
                if($errorGrafo!==null){
                    throw new RuntimeException($errorGrafo);
                }
            }

            $conn->commit();
            if(es_peticion_ajax()){echo json_encode(['success'=>true,'redirect'=>'quiz_dinamico.php']);exit;}
            header('Location: quiz_dinamico.php'); exit;
        }catch(Throwable $e){
            $conn->rollback();
            $error=$e instanceof RuntimeException ? $e->getMessage() : 'No se pudo guardar el quiz.';
        }
    }
    if(es_peticion_ajax()&&$error!==''){
        echo json_encode(['success'=>false,'mensaje'=>$error]); exit;
    }
}

$preguntas = $id ? quiz_dinamico_preguntas($conn, $id) : [];
// El JS trabaja con temp_id estables: para preguntas ya existentes se usa
// su id real (como string) como temp_id, así los selects de "siguiente
// pregunta" funcionan igual para preguntas nuevas y existentes.
$preguntasParaJs = array_map(static function ($p) {
    return [
        'temp_id' => (string) $p['id'],
        'tipo' => $p['tipo'],
        'enunciado' => $p['enunciado'],
        'ayuda' => $p['ayuda'],
        'siguiente_temp_id' => $p['siguiente_pregunta_id'] !== null ? (string) $p['siguiente_pregunta_id'] : '',
        'opciones' => array_map(static function ($o) {
            return [
                'texto' => $o['texto'],
                'siguiente_temp_id' => $o['siguiente_pregunta_id'] !== null ? (string) $o['siguiente_pregunta_id'] : '',
            ];
        }, $p['opciones']),
    ];
}, $preguntas);
$preguntaInicialActual = $id ? (string) ($quiz['pregunta_inicial_id'] ?? '') : '';

$pageTitle=$id?'Editar quiz dinámico':'Nuevo quiz dinámico'; include __DIR__.'/_header.php';
?>
<h1 class="h4 mb-3"><?=htmlspecialchars($pageTitle)?></h1>
<?php if(!empty($error)):?><div class="alert alert-danger"><?=htmlspecialchars($error)?></div><?php endif;?>
<?php if($bloqueado):?><div class="alert alert-warning">Este quiz ya tiene sesiones de usuarios registradas: su estructura de preguntas y opciones ya no se puede editar aquí para no invalidar ese historial. Solo puedes cambiar título, descripción y estado.</div><?php endif;?>

<form method="post" data-ajax-form class="row g-3" id="formQuiz"><?=csrf_field()?><input type="hidden" name="id" value="<?=$id?>">
<div class="col-md-8"><label class="form-label">Título</label><input class="form-control" name="titulo" required value="<?=htmlspecialchars($quiz['titulo'])?>"></div>
<div class="col-md-4"><label class="form-label">Estado</label><select class="form-select" name="estado"><option value="borrador" <?=$quiz['estado']==='borrador'?'selected':''?>>Borrador</option><option value="publicado" <?=$quiz['estado']==='publicado'?'selected':''?>>Publicado</option></select></div>
<div class="col-12"><label class="form-label">Descripción</label><textarea class="form-control" rows="3" name="descripcion"><?=htmlspecialchars($quiz['descripcion'])?></textarea></div>

<?php if(!$bloqueado):?>
<div class="col-12">
  <div class="d-flex justify-content-between align-items-center">
    <h2 class="h5 mb-0">Preguntas</h2>
    <button type="button" id="agregarPregunta" class="btn btn-sm btn-outline-primary">+ Agregar pregunta</button>
  </div>
  <div class="form-text mb-2">Cada opción (o cada pregunta de texto libre) puede elegir a qué pregunta salta después. Deja "— Terminar quiz —" para cerrar el cuestionario ahí.</div>
  <div class="mb-3">
    <label class="form-label">Pregunta inicial</label>
    <select class="form-select" id="preguntaInicial" name="pregunta_inicial_temp_id" style="max-width:420px"></select>
  </div>
  <div id="preguntas"></div>
</div>
<?php else: ?>
  <input type="hidden" name="pregunta_inicial_temp_id" value="<?=htmlspecialchars($preguntaInicialActual)?>">
<?php endif; ?>

<div class="col-12"><button class="btn btn-success">Guardar quiz</button></div>
</form>

<?php if(!$bloqueado):?>
<template id="tplPregunta">
  <div class="card p-3 mb-3 quiz-pregunta">
    <div class="row g-2">
      <div class="col-md-3">
        <label class="form-label small">Tipo</label>
        <select class="form-select form-select-sm pregunta-tipo" name="pregunta_tipo[]">
          <option value="opcion_unica">Opción única</option>
          <option value="texto_libre">Texto libre</option>
        </select>
      </div>
      <div class="col-md-9 d-flex justify-content-end align-items-start gap-1">
        <button type="button" class="btn btn-sm subir">↑</button>
        <button type="button" class="btn btn-sm bajar">↓</button>
        <button type="button" class="btn btn-sm text-danger quitar">× Quitar</button>
      </div>
      <div class="col-12">
        <label class="form-label small">Enunciado</label>
        <input class="form-control" name="pregunta_enunciado[]" required placeholder="¿Qué quieres preguntar?">
        <input type="hidden" name="pregunta_temp_id[]" class="pregunta-temp-id">
      </div>
      <div class="col-12">
        <label class="form-label small">Ayuda / instrucción (opcional)</label>
        <input class="form-control" name="pregunta_ayuda[]">
      </div>
      <div class="col-12 pregunta-bloque-texto-libre d-none">
        <label class="form-label small">Siguiente pregunta (texto libre)</label>
        <select class="form-select form-select-sm pregunta-siguiente" name="pregunta_siguiente_temp_id[]"></select>
      </div>
      <div class="col-12 pregunta-bloque-opciones">
        <div class="d-flex justify-content-between align-items-center">
          <label class="form-label small mb-0">Opciones de respuesta</label>
          <button type="button" class="btn btn-sm btn-outline-secondary agregar-opcion">+ Agregar opción</button>
        </div>
        <div class="opciones-lista"></div>
      </div>
    </div>
  </div>
</template>
<template id="tplOpcion">
  <div class="row g-2 align-items-end mb-2 quiz-opcion">
    <div class="col-md-5"><input class="form-control form-control-sm" name="opcion_texto[]" placeholder="Texto de la opción" required></div>
    <div class="col-md-5"><select class="form-select form-select-sm opcion-siguiente" name="opcion_siguiente_temp_id[]"></select></div>
    <div class="col-md-2"><button type="button" class="btn btn-sm btn-outline-danger quitar-opcion w-100">× Quitar</button></div>
    <input type="hidden" name="opcion_pregunta_temp_id[]" class="opcion-pregunta-temp-id">
  </div>
</template>
<script>
(function(){
  const inicial = <?=json_encode($preguntasParaJs)?>;
  const inicialPreguntaInicialId = <?=json_encode($preguntaInicialActual)?>;
  const box = document.getElementById('preguntas');
  const tplPregunta = document.getElementById('tplPregunta');
  const tplOpcion = document.getElementById('tplOpcion');
  const selPreguntaInicial = document.getElementById('preguntaInicial');
  let contador = 0;
  const preguntaCards = []; // { tempId, row, enunciadoInput }

  function etiquetaPregunta(tempId){
    const c = preguntaCards.find(p => p.tempId === tempId);
    const texto = c ? (c.enunciadoInput.value || '(sin enunciado)') : '';
    return (texto.length > 40 ? texto.slice(0,40)+'…' : texto);
  }

  function repoblarTodosLosSelects(){
    const opciones = ['<option value="">— Terminar quiz —</option>']
      .concat(preguntaCards.map(p => `<option value="${p.tempId}">${$('<div>').text(etiquetaPregunta(p.tempId)).html()}</option>`));
    document.querySelectorAll('.pregunta-siguiente, .opcion-siguiente').forEach(sel => {
      const actual = sel.value;
      sel.innerHTML = opciones.join('');
      sel.value = actual;
    });
    const opcionesInicial = preguntaCards.map(p => `<option value="${p.tempId}">${$('<div>').text(etiquetaPregunta(p.tempId)).html()}</option>`);
    const actualInicial = selPreguntaInicial.value;
    selPreguntaInicial.innerHTML = opcionesInicial.join('');
    selPreguntaInicial.value = actualInicial;
  }

  // Pendientes de "siguiente pregunta" que no se pudieron fijar al crear la
  // tarjeta porque la pregunta destino (si está más adelante en la lista)
  // todavía no existía como <option> — se re-aplican todas al final, una
  // vez que inicial.forEach(agregarPregunta) terminó de crear las N tarjetas.
  const pendientesSiguiente = []; // { selector: HTMLSelectElement, tempId: string }

  function agregarOpcion(row, datos = {}){
    const n = tplOpcion.content.cloneNode(true);
    const r = n.querySelector('.quiz-opcion');
    r.querySelector('[name="opcion_texto[]"]').value = datos.texto || '';
    r.querySelector('.opcion-pregunta-temp-id').value = row.dataset.tempId;
    r.querySelector('.quitar-opcion').onclick = () => { r.remove(); };
    row.querySelector('.opciones-lista').appendChild(n);
    const selOpcion = row.querySelector('.opciones-lista').lastElementChild.querySelector('.opcion-siguiente');
    repoblarTodosLosSelects();
    if (datos.siguiente_temp_id) pendientesSiguiente.push({ selector: selOpcion, tempId: datos.siguiente_temp_id });
  }

  function actualizarTipoVisible(row){
    const tipo = row.querySelector('.pregunta-tipo').value;
    row.querySelector('.pregunta-bloque-texto-libre').classList.toggle('d-none', tipo !== 'texto_libre');
    row.querySelector('.pregunta-bloque-opciones').classList.toggle('d-none', tipo !== 'opcion_unica');
  }

  function agregarPregunta(datos = {}){
    contador++;
    const tempId = datos.temp_id || ('nueva' + contador);
    const n = tplPregunta.content.cloneNode(true);
    const row = n.querySelector('.quiz-pregunta');
    row.dataset.tempId = tempId;
    row.querySelector('.pregunta-temp-id').value = tempId;
    row.querySelector('.pregunta-tipo').value = datos.tipo || 'opcion_unica';
    const enunciadoInput = row.querySelector('[name="pregunta_enunciado[]"]');
    enunciadoInput.value = datos.enunciado || '';
    row.querySelector('[name="pregunta_ayuda[]"]').value = datos.ayuda || '';
    enunciadoInput.oninput = () => repoblarTodosLosSelects();
    row.querySelector('.pregunta-tipo').onchange = () => actualizarTipoVisible(row);
    row.querySelector('.quitar').onclick = () => {
      row.remove();
      const idx = preguntaCards.findIndex(p => p.tempId === tempId);
      if (idx !== -1) preguntaCards.splice(idx, 1);
      repoblarTodosLosSelects();
    };
    row.querySelector('.subir').onclick = () => { if (row.previousElementSibling) box.insertBefore(row, row.previousElementSibling); };
    row.querySelector('.bajar').onclick = () => { if (row.nextElementSibling) box.insertBefore(row.nextElementSibling, row); };
    row.querySelector('.agregar-opcion').onclick = () => agregarOpcion(row);
    box.appendChild(n);
    preguntaCards.push({ tempId, row, enunciadoInput });
    actualizarTipoVisible(row);
    (datos.opciones || []).forEach(op => agregarOpcion(row, op));
    repoblarTodosLosSelects();
    const selSiguiente = row.querySelector('.pregunta-siguiente');
    if (datos.siguiente_temp_id) pendientesSiguiente.push({ selector: selSiguiente, tempId: datos.siguiente_temp_id });
  }

  document.getElementById('agregarPregunta').onclick = () => agregarPregunta();
  inicial.forEach(agregarPregunta);
  // Ahora que todas las preguntas ya existen como <option>, se puede fijar
  // con seguridad cualquier "siguiente pregunta" que apuntara hacia adelante.
  pendientesSiguiente.forEach(p => { p.selector.value = p.tempId; });
  if (inicialPreguntaInicialId) selPreguntaInicial.value = inicialPreguntaInicialId;
})();
</script>
<?php endif; ?>
<?php include __DIR__.'/_footer.php'; ?>

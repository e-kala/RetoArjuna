<?php
require_once __DIR__.'/../../backend/auth.php';
require_once __DIR__.'/../../backend/quiz_dinamico.php';
require_once __DIR__.'/../../backend/wizard_ubicaciones.php';
require_role('admin'); requerir_csrf_form();
quiz_dinamico_asegurar_esquema($conn);

$id=(int)($_GET['id']??$_POST['id']??0);
$quiz=['titulo'=>'','descripcion'=>'','estado'=>'borrador','ia_activa'=>0,'ia_objetivo'=>'','ia_reglas'=>'','ia_max_preguntas'=>6];
if($id){$s=$conn->prepare('SELECT * FROM quiz_dinamico WHERE id=?');$s->bind_param('i',$id);$s->execute();$quiz=$s->get_result()->fetch_assoc()?:$quiz;$s->close();}
$bloqueado = $id ? quiz_dinamico_tiene_sesiones($conn, $id) : false;
wizard_ubicaciones_asegurar_esquema($conn);
$funcionesQuiz = $id ? recurso_funciones_de($conn, 'wizard', $id) : ['principal' => null, 'secundarias' => []];
// Con sesiones, la función ya asignada forma parte de la definición protegida:
// para cambiarla se clona el Wizard. Si aún no tiene, sí se puede asignar.
$funcionesBloqueadas = $bloqueado && $funcionesQuiz['principal'];
$iaConfigurada = defined('OPENAI_API_KEY') && config_esta_lista((string)OPENAI_API_KEY) && trim((string)OPENAI_API_KEY) !== '';
$tiposPreguntaValidos=['opcion_unica','opcion_multiple','lista','texto_corto','texto_libre','numero','fecha'];
$tiposConOpciones=['opcion_unica','opcion_multiple','lista'];
$tiposRamaPorOpcion=['opcion_unica','lista'];

$error='';
require_once __DIR__.'/../../backend/wizard_cadenas.php';
wizard_cadenas_asegurar_esquema($conn);
if($id){$s=$conn->prepare('SELECT * FROM quiz_dinamico WHERE id=?');$s->bind_param('i',$id);$s->execute();$quiz=$s->get_result()->fetch_assoc()?:$quiz;$s->close();}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'config_conexion') {
    $cfgBloq = $bloqueado && !empty($quiz['config_definida_at']);
    $opFija = $bloqueado && !empty($quiz['pregunta_para_que_id']);
    $menuArea = array_key_exists($_POST['menu_area'] ?? '', WIZARD_MENU_AREA) ? $_POST['menu_area'] : 'ninguno';
    $menuCambio = array_key_exists($_POST['menu_cambio'] ?? '', WIZARD_MENU_CAMBIO) ? $_POST['menu_cambio'] : 'ninguno';
    $menuAcc = array_key_exists($_POST['menu_acciones'] ?? '', WIZARD_MENU_ACCIONES) ? $_POST['menu_acciones'] : 'ninguno';
    $op = $opFija ? 'para_que' : (array_key_exists($_POST['operacion'] ?? '', WIZARD_OPERACIONES) ? $_POST['operacion'] : 'contexto');
    $pregOrigen = (int) ($_POST['operacion_pregunta_id'] ?? 0) ?: null;
    $metodo = array_key_exists($_POST['metodo_validacion'] ?? '', WIZARD_METODOS_VALIDACION) ? $_POST['metodo_validacion'] : 'pendiente';
    $objetivo = trim((string) ($_POST['objetivo_pedagogico'] ?? '')) ?: null;
    $criterio = trim((string) ($_POST['criterio_observable'] ?? '')) ?: null;
    if ($pregOrigen) {
        $st = $conn->prepare("SELECT 1 FROM quiz_dinamico_preguntas WHERE id=? AND quiz_id=? AND sesion_id IS NULL AND tipo IN ('texto_corto','texto_libre')");
        $st->bind_param('ii', $pregOrigen, $id);
        $st->execute();
        if (!$st->get_result()->fetch_row()) $pregOrigen = null;
        $st->close();
    }
    if (in_array($op, ['para_que', 'asociar_accion', 'agregar_accion'], true) && $menuCambio === 'ninguno') $menuCambio = $op === 'para_que' ? 'permitir_nuevo' : 'existente';
    if ($cfgBloq) $error = 'La configuración está protegida porque el Wizard ya tiene sesiones. Clónalo para cambiarla.';
    elseif ($op === 'para_que' && !$pregOrigen) $error = 'El para qué necesita una pregunta de texto de este Wizard.';
    elseif (in_array($op, ['agregar_accion', 'crear_cambio'], true) && !$pregOrigen) $error = 'Elige la pregunta de texto cuyo contenido se guardará.';
    elseif ($op === 'asociar_accion' && $menuAcc === 'ninguno') $error = 'Para relacionar el resultado con una acción, activa el menú de acciones del cambio.';
    elseif ($op === 'crear_cambio' && $menuArea === 'ninguno') $menuArea = 'al_crear';
    if (!$error) {
        $paraQue = $op === 'para_que' ? $pregOrigen : null;
        $origen = $op === 'para_que' ? null : $pregOrigen;
        $st = $conn->prepare('UPDATE quiz_dinamico SET menu_area=?, menu_cambio=?, menu_acciones=?, operacion=?, operacion_pregunta_id=?, pregunta_para_que_id=?, objetivo_pedagogico=?, criterio_observable=?, metodo_validacion=?, config_definida_at=IF(?=1, NOW(), config_definida_at) WHERE id=?');
        $marcar = $bloqueado ? 1 : 0;
        $st->bind_param('ssssiisssii', $menuArea, $menuCambio, $menuAcc, $op, $origen, $paraQue, $objetivo, $criterio, $metodo, $marcar, $id);
        $st->execute();
        $st->close();
        header('Location: quiz_dinamico_form.php?id=' . $id . '&config=1#vinculoParaQue');
        exit;
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'vincular_para_que') {
    $pregunta = (int) ($_POST['pregunta_para_que_id'] ?? 0) ?: null;
    $elegible = !$pregunta;
    if ($pregunta && $id) {
        $stmt = $conn->prepare("SELECT 1 FROM quiz_dinamico_preguntas WHERE id=? AND quiz_id=?
            AND sesion_id IS NULL AND tipo IN ('texto_corto','texto_libre')");
        $stmt->bind_param('ii', $pregunta, $id);
        $stmt->execute();
        $elegible = (bool) $stmt->get_result()->fetch_row();
        $stmt->close();
    }
    if (!$id || !$elegible) {
        $error = 'El para qué necesita una pregunta de texto de este Wizard.';
    } else {
        $stmt = $conn->prepare('UPDATE quiz_dinamico SET pregunta_para_que_id=? WHERE id=?');
        $stmt->bind_param('ii', $pregunta, $id);
        $stmt->execute();
        $stmt->close();
        header('Location: quiz_dinamico_form.php?id=' . $id . '#vinculoParaQue');
        exit;
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $esAutosave=($_POST['accion_autosave']??'')==='1';
    $titulo=trim($_POST['titulo']??'');
    $descripcion=trim($_POST['descripcion']??'');
    $estado=$_POST['estado']==='publicado'?'publicado':'borrador';
    $iaActiva=isset($_POST['ia_activa'])?1:0;
    $iaObjetivo=trim((string)($_POST['ia_objetivo']??''));
    $iaReglas=trim((string)($_POST['ia_reglas']??''));
    $iaMaxPreguntas=max(1,min(20,(int)($_POST['ia_max_preguntas']??6)));
    if (isset($_POST['cierre_configurado'])) {
        $iaGenerarResumen = isset($_POST['ia_generar_resumen']) ? 1 : 0;
        $iaGenerarPreguntas = isset($_POST['ia_generar_preguntas']) ? 1 : 0;
        $mostrarRespuestas = isset($_POST['mostrar_respuestas']) ? 1 : 0;
    } else {
        $iaGenerarResumen = 1;
        $iaGenerarPreguntas = 1;
        $mostrarRespuestas = 1;
    }
    // W02: modalidad obligatoria (Chat o Bloques). «Híbrida» solo se conserva
    // en los Wizards que ya la tenían; no se migra sola.
    $presentacionPrevia = $id ? (string) ($quiz['presentacion'] ?? 'formulario') : '';
    $presentacion = (string) ($_POST['presentacion'] ?? '');
    if ($presentacion === '' && $esAutosave) $presentacion = $presentacionPrevia ?: 'formulario';
    $presentacionValida = in_array($presentacion, ['formulario', 'conversacion'], true)
        || ($presentacion === 'hibrida' && $presentacionPrevia === 'hibrida');

    if($titulo===''){
        $error='El título es obligatorio.';
    } elseif (!$presentacionValida) {
        $error='Elige la modalidad del wizard: Chat o Bloques.';
    } else {
        $conn->begin_transaction();
        try{
            if($id){
                $s=$conn->prepare('UPDATE quiz_dinamico SET titulo=?,descripcion=?,estado=?,ia_activa=?,ia_objetivo=?,ia_reglas=?,ia_max_preguntas=?,ia_generar_resumen=?,ia_generar_preguntas=?,mostrar_respuestas=?,presentacion=? WHERE id=?');
                $s->bind_param('sssissiiiisi',$titulo,$descripcion,$estado,$iaActiva,$iaObjetivo,$iaReglas,$iaMaxPreguntas,$iaGenerarResumen,$iaGenerarPreguntas,$mostrarRespuestas,$presentacion,$id);
            } else {
                $s=$conn->prepare('INSERT INTO quiz_dinamico(titulo,descripcion,estado,ia_activa,ia_objetivo,ia_reglas,ia_max_preguntas,ia_generar_resumen,ia_generar_preguntas,mostrar_respuestas,presentacion) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
                $s->bind_param('sssissiiiis',$titulo,$descripcion,$estado,$iaActiva,$iaObjetivo,$iaReglas,$iaMaxPreguntas,$iaGenerarResumen,$iaGenerarPreguntas,$mostrarRespuestas,$presentacion);
            }
            $s->execute();
            $id=$id?:$s->insert_id;
            $s->close();
            if(!$funcionesBloqueadas && array_key_exists('funcion_principal',$_POST)){
                recurso_funciones_guardar($conn,'wizard',(int)$id,(int)($_POST['funcion_principal']??0)?:null,(array)($_POST['funcion_secundarias']??[]));
            }

            if(!$bloqueado){
                // Reemplazo total de preguntas/opciones (igual que
                // ruta_form.php con sus items) — el mapeo temp_id -> id_real
                // se construye en dos pasadas porque una opción puede
                // apuntar a una pregunta que todavía no existía al insertarla.
                // Cualquier preview apunta a los IDs anteriores y debe
                // retirarse antes de reconstruir el grafo.
                quiz_dinamico_limpiar_previews($conn,$id);
                $s=$conn->prepare('DELETE FROM quiz_dinamico_preguntas WHERE quiz_id=?');
                $s->bind_param('i',$id); $s->execute(); $s->close();

                $pTempIds=$_POST['pregunta_temp_id']??[];
                $pTipos=$_POST['pregunta_tipo']??[];
                $pEnunciados=$_POST['pregunta_enunciado']??[];
                $pAyudas=$_POST['pregunta_ayuda']??[];
                $pSiguientesTemp=$_POST['pregunta_siguiente_temp_id']??[];
                $pIaAdaptativas=$_POST['pregunta_ia_adaptativa']??[];
                $pIaInstrucciones=$_POST['pregunta_ia_instrucciones']??[];
                $pNarrar=$_POST['pregunta_narrar']??[];
                $pNarracionTexto=$_POST['pregunta_narracion']??[];
                $pNarracionModo=$_POST['pregunta_narracion_modo']??[];
                $pInformativa=$_POST['pregunta_solo_informativa']??[];
                $pObjetivo=$_POST['pregunta_objetivo']??[];
                $pCriterio=$_POST['pregunta_criterio']??[];
                $pCubierto=$_POST['pregunta_permite_cubierto']??[];
                $pProtegido=$_POST['pregunta_bloque_protegido']??[];
                $pOrientar=$_POST['pregunta_orientar']??[];
                $pOrientacion=$_POST['pregunta_orientacion']??[];
                $pMostrarCambios=$_POST['pregunta_mostrar_cambios']??[];
                $pMostrarAcciones=$_POST['pregunta_mostrar_acciones']??[];
                $pOmitir=$_POST['pregunta_permite_omitir']??[];
                $pNivel=$_POST['pregunta_ia_nivel']??[];
                $pTerminal=$_POST['pregunta_etapa_terminal']??[];
                $pComparar=$_POST['pregunta_comparar']??[];
                $compararPorTemp=[];

                $mapaIdReal=[]; // temp_id (string) => id real (int)
                $preguntaInicialTemp=trim((string)($_POST['pregunta_inicial_temp_id']??''));

                $sIns=$conn->prepare('INSERT INTO quiz_dinamico_preguntas(quiz_id,tipo,enunciado,ayuda,orden,ia_adaptativa,ia_instrucciones,narrar_pregunta,narracion_texto,narracion_modo,orientar_pregunta,orientacion_texto,mostrar_cambios,mostrar_acciones,permite_omitir,solo_informativa,objetivo_bloque,criterio_avance,permite_cubierto,bloque_protegido,ia_nivel,etapa_terminal) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                foreach($pTempIds as $i=>$tempId){
                    $tempId=trim((string)$tempId);
                    $enunciado=trim((string)($pEnunciados[$i]??''));
                    if($tempId===''||$enunciado==='')continue;
                    $tipoP=in_array($pTipos[$i]??'',$tiposPreguntaValidos,true)?$pTipos[$i]:'opcion_unica';
                    $ayuda=trim((string)($pAyudas[$i]??''))?:null;
                    $orden=$i+1;
                    $iaAdaptativa=(int)($pIaAdaptativas[$i]??0)===1?1:0;
                    $iaInstrucciones=trim((string)($pIaInstrucciones[$i]??''))?:null;
                    $narrar=(int)($pNarrar[$i]??0)===1?1:0;
                    $narracionTexto=trim((string)($pNarracionTexto[$i]??''))?:null;
                    $narracionModo=($pNarracionModo[$i]??'')==='literal'?'literal':'esencia';
                    $soloInformativa=(int)($pInformativa[$i]??0)===1?1:0;
                    $objetivoBloque=trim((string)($pObjetivo[$i]??''))?:null;
                    $criterioAvance=trim((string)($pCriterio[$i]??''))?:null;
                    $permiteCubierto=(int)($pCubierto[$i]??0)===1?1:0;
                    $bloqueProtegido=(int)($pProtegido[$i]??0)===1?1:0;
                    $orientar=(int)($pOrientar[$i]??0)===1?1:0;
                    $orientacionTexto=trim((string)($pOrientacion[$i]??''))?:null;
                    $mostrarCambios=(int)($pMostrarCambios[$i]??0)===1?1:0;
                    $mostrarAcciones=(int)($pMostrarAcciones[$i]??0)===1?1:0;
                    $permiteOmitir=(int)($pOmitir[$i]??0)===1?1:0;
                    $iaNivel=in_array($pNivel[$i]??'',array_keys(wizard_ia_niveles()),true)?$pNivel[$i]:($iaAdaptativa?'bifurcacion':'protegido');
                    $iaAdaptativa=$iaNivel==='protegido'?0:1;
                    $etapaTerminal=(int)($pTerminal[$i]??0)===1?1:0;
                    $compararPorTemp[$tempId]=(string)($pComparar[$i]??'');
                    $sIns->bind_param('isssiisissisiiiissiisi',$id,$tipoP,$enunciado,$ayuda,$orden,$iaAdaptativa,$iaInstrucciones,$narrar,$narracionTexto,$narracionModo,$orientar,$orientacionTexto,$mostrarCambios,$mostrarAcciones,$permiteOmitir,$soloInformativa,$objetivoBloque,$criterioAvance,$permiteCubierto,$bloqueProtegido,$iaNivel,$etapaTerminal);
                    $sIns->execute();
                    $mapaIdReal[$tempId]=$sIns->insert_id;
                }
                $sIns->close();

                // Opciones: arrays paralelos propios, con opcion_pregunta_temp_id
                // indicando a qué pregunta (por temp_id) pertenece cada opción.
                $oPreguntaTemp=$_POST['opcion_pregunta_temp_id']??[];
                $oTextos=$_POST['opcion_texto']??[];
                $oSiguientesTemp=$_POST['opcion_siguiente_temp_id']??[];
                $tipoPorTemp=[];
                foreach($pTempIds as $i=>$tempIdTipo){
                    $tempIdTipo=trim((string)$tempIdTipo);
                    if($tempIdTipo!=='')$tipoPorTemp[$tempIdTipo]=in_array($pTipos[$i]??'',$tiposPreguntaValidos,true)?$pTipos[$i]:'opcion_unica';
                }
                $ordenPorPregunta=[];
                $sInsOp=$conn->prepare('INSERT INTO quiz_dinamico_opciones(pregunta_id,texto,orden) VALUES(?,?,?)');
                $mapaOpcionIdReal=[]; // índice del array opcion_* => id real, para la 2a pasada de siguiente_pregunta_id
                foreach($oPreguntaTemp as $i=>$tempId){
                    $tempId=trim((string)$tempId);
                    $texto=trim((string)($oTextos[$i]??''));
                    if($tempId===''||$texto===''||!isset($mapaIdReal[$tempId])||!in_array($tipoPorTemp[$tempId]??'',$tiposConOpciones,true))continue;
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

                // Tarjeta comparativa: sus fuentes llegan por temp_id y se traducen a ids reales.
                $sCmp=$conn->prepare('UPDATE quiz_dinamico_preguntas SET comparar_json=? WHERE id=?');
                foreach($compararPorTemp as $tempId=>$cmpJson){
                    if(!isset($mapaIdReal[$tempId]))continue;
                    $propia=$mapaIdReal[$tempId];
                    $cmp=wizard_comparar_normalizar($cmpJson,static fn(string $f)=>(isset($mapaIdReal[$f])&&$mapaIdReal[$f]!==$propia)?(int)$mapaIdReal[$f]:null);
                    $sCmp->bind_param('si',$cmp,$propia);$sCmp->execute();
                }
                $sCmp->close();

                // 2a pasada: fijar siguiente_pregunta_id de cada opción
                $sUpdOp=$conn->prepare('UPDATE quiz_dinamico_opciones SET siguiente_pregunta_id=? WHERE id=?');
                foreach($oPreguntaTemp as $i=>$tempId){
                    if(!isset($mapaOpcionIdReal[$i]))continue;
                    $permiteRutaOpcion=in_array($tipoPorTemp[trim((string)$tempId)]??'',$tiposRamaPorOpcion,true);
                    $destTemp=$permiteRutaOpcion?trim((string)($oSiguientesTemp[$i]??'')):'';
                    $destId=($destTemp!==''&&isset($mapaIdReal[$destTemp]))?$mapaIdReal[$destTemp]:null;
                    $opcionIdReal=$mapaOpcionIdReal[$i];
                    $sUpdOp->bind_param('ii',$destId,$opcionIdReal);
                    $sUpdOp->execute();
                }
                $sUpdOp->close();

                $preguntaInicialId=($preguntaInicialTemp!==''&&isset($mapaIdReal[$preguntaInicialTemp]))?$mapaIdReal[$preguntaInicialTemp]:null;
                $preguntaParaQueTemp = (string) ($quiz['pregunta_para_que_id'] ?? '');
                $preguntaParaQueId = $mapaIdReal[$preguntaParaQueTemp] ?? null;
                if ($preguntaParaQueTemp !== '' && (!$preguntaParaQueId || !in_array($tipoPorTemp[$preguntaParaQueTemp], ['texto_corto','texto_libre'], true))) {
                    throw new RuntimeException('Quita primero la vinculación con Mi proceso si quieres eliminar o cambiar el tipo de esa pregunta.');
                }
                $s=$conn->prepare('UPDATE quiz_dinamico SET pregunta_inicial_id=?,pregunta_para_que_id=? WHERE id=?');
                $s->bind_param('iii',$preguntaInicialId,$preguntaParaQueId,$id);
                $s->execute(); $s->close();

                $preguntasGuardadas=quiz_dinamico_preguntas($conn,$id);
                $errorGrafo=quiz_dinamico_validar_grafo($preguntasGuardadas,$preguntaInicialId);
                if($errorGrafo!==null){
                    throw new RuntimeException($errorGrafo);
                }
                // Una pregunta de opciones sin opciones deja a la persona sin cómo
                // avanzar. El autoguardado no la bloquea (se están escribiendo).
                if(!$esAutosave){
                    foreach($preguntasGuardadas as $n=>$pg){
                        if(in_array($pg['tipo'],$tiposConOpciones,true)&&empty($pg['opciones'])&&empty($pg['mostrar_cambios'])&&empty($pg['mostrar_acciones'])){
                            throw new RuntimeException('La pregunta '.($n+1).' («'.mb_strimwidth((string)$pg['enunciado'],0,60,'…').'») es de opciones pero no tiene ninguna: agrégale opciones o cámbiala a texto.');
                        }
                    }
                }
            } else {
                // Con historial existente no se reescribe el grafo, pero el
                // admin sí puede activar y afinar la orientación de cada paso.
                $pIds=$_POST['pregunta_existente_id']??[];
                $pIa=$_POST['pregunta_existente_ia_adaptativa']??[];
                $pInst=$_POST['pregunta_existente_ia_instrucciones']??[];
                $pMc=$_POST['pregunta_existente_mostrar_cambios']??[];
                $pMa=$_POST['pregunta_existente_mostrar_acciones']??[];
                $pOm=$_POST['pregunta_existente_permite_omitir']??[];
                $pNarrar=$_POST['pregunta_existente_narrar']??[];
                $pNarracionTexto=$_POST['pregunta_existente_narracion']??[];
                $pNarracionModo=$_POST['pregunta_existente_narracion_modo']??[];
                $pInformativa=$_POST['pregunta_existente_solo_informativa']??[];
                $pObjetivo=$_POST['pregunta_existente_objetivo']??[];
                $pCriterio=$_POST['pregunta_existente_criterio']??[];
                $pCubierto=$_POST['pregunta_existente_permite_cubierto']??[];
                $pProtegido=$_POST['pregunta_existente_bloque_protegido']??[];
                $pNivel=$_POST['pregunta_existente_ia_nivel']??[];
                $pTerminal=$_POST['pregunta_existente_etapa_terminal']??[];
                $pComparar=$_POST['pregunta_existente_comparar']??[];
                $idsDelQuiz=array_map(static fn($pp)=>(int)$pp['id'],quiz_dinamico_preguntas($conn,$id));
                $sIa=$conn->prepare('UPDATE quiz_dinamico_preguntas SET ia_adaptativa=?,ia_instrucciones=?,mostrar_cambios=?,mostrar_acciones=?,permite_omitir=?,narrar_pregunta=?,narracion_texto=?,narracion_modo=?,solo_informativa=?,objetivo_bloque=?,criterio_avance=?,permite_cubierto=?,bloque_protegido=?,ia_nivel=?,etapa_terminal=?,comparar_json=? WHERE id=? AND quiz_id=? AND sesion_id IS NULL');
                foreach($pIds as $i=>$preguntaExistenteId){
                    $preguntaExistenteId=(int)$preguntaExistenteId;
                    $adaptativa=(int)($pIa[$i]??0)===1?1:0;
                    $instruccion=trim((string)($pInst[$i]??''))?:null;
                    $mostrarCambios=(int)($pMc[$i]??0)===1?1:0;
                    $mostrarAcciones=(int)($pMa[$i]??0)===1?1:0;
                    $permiteOmitir=(int)($pOm[$i]??0)===1?1:0;
                    $narrar=(int)($pNarrar[$i]??0)===1?1:0;
                    $narracionTexto=trim((string)($pNarracionTexto[$i]??''))?:null;
                    $narracionModo=($pNarracionModo[$i]??'')==='literal'?'literal':'esencia';
                    $soloInformativa=(int)($pInformativa[$i]??0)===1?1:0;
                    $objetivoBloque=trim((string)($pObjetivo[$i]??''))?:null;
                    $criterioAvance=trim((string)($pCriterio[$i]??''))?:null;
                    $permiteCubierto=(int)($pCubierto[$i]??0)===1?1:0;
                    $bloqueProtegido=(int)($pProtegido[$i]??0)===1?1:0;
                    $iaNivel=in_array($pNivel[$i]??'',array_keys(wizard_ia_niveles()),true)?$pNivel[$i]:($adaptativa?'bifurcacion':'protegido');
                    $adaptativa=$iaNivel==='protegido'?0:1;
                    $etapaTerminal=(int)($pTerminal[$i]??0)===1?1:0;
                    $comparar=wizard_comparar_normalizar((string)($pComparar[$i]??''),static fn(string $f)=>(in_array((int)$f,$idsDelQuiz,true)&&(int)$f!==$preguntaExistenteId)?(int)$f:null);
                    $sIa->bind_param('isiiiississiisisii',$adaptativa,$instruccion,$mostrarCambios,$mostrarAcciones,$permiteOmitir,$narrar,$narracionTexto,$narracionModo,$soloInformativa,$objetivoBloque,$criterioAvance,$permiteCubierto,$bloqueProtegido,$iaNivel,$etapaTerminal,$comparar,$preguntaExistenteId,$id);$sIa->execute();
                }
                $sIa->close();
            }

            $conn->commit();
            if(es_peticion_ajax()){
                $respuesta=['success'=>true,'id'=>(int)$id];
                if(!$esAutosave)$respuesta['redirect']='quiz_dinamico.php';
                echo json_encode($respuesta);exit;
            }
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
$preguntasSinOpciones = [];
foreach ($preguntas as $n => $pg) if (in_array($pg['tipo'], $tiposConOpciones, true) && empty($pg['opciones']) && empty($pg['mostrar_cambios']) && empty($pg['mostrar_acciones'])) $preguntasSinOpciones[] = $n + 1;
// El JS trabaja con temp_id estables: para preguntas ya existentes se usa
// su id real (como string) como temp_id, así los selects de "siguiente
// pregunta" funcionan igual para preguntas nuevas y existentes.
$preguntasParaJs = array_map(static function ($p) {
    return [
        'temp_id' => (string) $p['id'],
        'tipo' => $p['tipo'],
        'enunciado' => $p['enunciado'],
        'ayuda' => $p['ayuda'],
        'ia_adaptativa' => (int)($p['ia_adaptativa']??0),
        'ia_instrucciones' => $p['ia_instrucciones']??'',
        'narrar_pregunta' => (int)($p['narrar_pregunta']??0),
        'narracion_texto' => $p['narracion_texto']??'',
        'narracion_modo' => ($p['narracion_modo'] ?? 'esencia') === 'literal' ? 'literal' : 'esencia',
        'solo_informativa' => (int)($p['solo_informativa']??0),
        'objetivo_bloque' => $p['objetivo_bloque']??'',
        'criterio_avance' => $p['criterio_avance']??'',
        'permite_cubierto' => (int)($p['permite_cubierto']??0),
        'bloque_protegido' => (int)($p['bloque_protegido']??0),
        'ia_nivel' => wizard_ia_nivel($p),
        'etapa' => wizard_etapa_de($p),
        'comparar_json' => (string)($p['comparar_json']??''),
        'orientar_pregunta' => (int)($p['orientar_pregunta']??0),
        'orientacion_texto' => $p['orientacion_texto']??'',
        'mostrar_cambios' => (int)($p['mostrar_cambios']??0),
        'mostrar_acciones' => (int)($p['mostrar_acciones']??0),
        'permite_omitir' => (int)($p['permite_omitir']??0),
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
// Piezas del editor compartidas por el modo completo (plantilla) y el bloqueado.
$htmlNivelIa = static function (array $p, string $nombre): string {
    $actual = $p ? wizard_ia_nivel($p) : 'protegido';
    $h = '<label class="form-label small fw-semibold mb-1">Intervención de Arjuna (IA) en este bloque</label>'
        . '<select class="form-select form-select-sm ia-nivel-select" name="' . $nombre . '">';
    foreach (wizard_ia_niveles() as $k => [$t, $d]) $h .= '<option value="' . $k . '" data-ayuda="' . htmlspecialchars($d) . '"' . ($k === $actual ? ' selected' : '') . '>' . htmlspecialchars($t) . '</option>';
    return $h . '</select><div class="form-text ia-nivel-ayuda mb-2">' . htmlspecialchars(wizard_ia_niveles()[$actual][1]) . '</div>';
};
$htmlEtapa = static function (array $p, string $prefijo): string {
    $actual = wizard_etapa_de($p);
    $h = '<label class="form-label small fw-semibold mb-1">Tipo de etapa</label><select class="form-select form-select-sm etapa-select">';
    foreach (wizard_etapas() as $k => [$t, $d]) $h .= '<option value="' . $k . '" data-ayuda="' . htmlspecialchars($d) . '"' . ($k === $actual ? ' selected' : '') . '>' . htmlspecialchars($t) . '</option>';
    $h .= '</select><div class="form-text etapa-ayuda mb-2">' . htmlspecialchars(wizard_etapas()[$actual][1]) . '</div>';
    foreach (['informativa' => 'solo_informativa', 'cubierto' => 'permite_cubierto', 'protegido' => 'bloque_protegido', 'terminal' => 'etapa_terminal'] as $clase => $col) {
        $h .= '<input type="hidden" class="' . $clase . '-valor" name="' . $prefijo . $col . '[]" value="' . (int) ($p[$col] ?? 0) . '">';
    }
    return $h;
};
$htmlComparar = static function (array $p, string $nombre): string {
    return '<div class="comparar-config border rounded p-2 mt-3">'
        . '<input type="hidden" class="comparar-valor" name="' . $nombre . '" value="' . htmlspecialchars((string) ($p['comparar_json'] ?? '')) . '">'
        . '<div class="form-check form-switch"><input class="form-check-input comparar-check" type="checkbox"><label class="form-check-label fw-semibold">Mostrar una tarjeta comparativa antes de la pregunta</label></div>'
        . '<div class="form-text">Arjuna junta lo que la persona dijo en otros bloques y lo pone lado a lado. Distingue citas textuales de interpretaciones, no inventa (si falta información el campo queda vacío) y la persona puede corregir lo interpretado.</div>'
        . '<div class="comparar-detalle d-none mt-2">'
        . '<label class="form-label small mb-1">Qué se compara (un aspecto por renglón)</label>'
        . '<textarea class="form-control form-control-sm comparar-campos mb-2" rows="3" placeholder="Cómo me veo&#10;Qué experimento&#10;Cómo considero participar"></textarea>'
        . '<div class="form-text mb-2">Conviene separar sensación corporal, emoción, autopercepción, intención, conducta y apoyo: la IA no mezcla «quiero hacer» con «hago».</div>'
        . '<div class="form-check mb-2"><label class="form-check-label small"><input class="form-check-input comparar-esquema" type="checkbox"> Incluir el esquema en la tarjeta</label><div class="form-text">Muestra cada aspecto como un recorrido de una perspectiva a la otra, con su versión en texto.</div></div>'
        . '<div class="row g-2">'
        . implode('', array_map(static fn ($n) => '<div class="col-12 col-md-6"><input class="form-control form-control-sm comparar-titulo mb-1" placeholder="' . ($n === 1 ? 'Primera perspectiva' : ($n === 2 ? 'Segunda perspectiva' : 'Perspectiva ' . $n . ' (opcional)')) . '"><select multiple size="4" class="form-select form-select-sm comparar-fuentes" aria-label="Respuestas de la perspectiva ' . $n . '"></select></div>', [1, 2, 3]))
        . '</div><div class="form-text">Para cada perspectiva elige de qué respuestas sale (Ctrl o Cmd para elegir varias). Se necesitan al menos dos para comparar.</div>'
        . '</div></div>';
};

$pageTitle=$id?'Editar Wizard':'Nuevo Wizard'; include __DIR__.'/_header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div><h1 class="h4 mb-0"><?=htmlspecialchars($pageTitle)?><?php if($id):?> <span class="badge text-bg-light border fw-normal align-middle">ID <?=$id?> · versión <?=(int)($quiz['version']??1)?></span><?php endif;?></h1>
  <?php if($id): $ubicQuiz=wizard_ubicaciones_de($conn,$id);?><div class="small text-muted mt-1"><?php if(!empty($quiz['clonado_de_id'])):?>Clon de ID <?=(int)$quiz['clonado_de_id']?> · <?php endif;?><?php if($ubicQuiz):?>Vigente en: <?=htmlspecialchars(implode(' · ',array_map(fn($u)=>($u['curso_id']!==null?$u['curso_titulo']:$u['evento_titulo']).' › '.$u['leccion_titulo'],$ubicQuiz)))?><?php else:?>Sin destino<?php endif;?> · <a href="quiz_dinamico.php">Vincular o clonar en el módulo de Wizards</a></div><?php endif;?></div>
  <a id="btnVistaPreviaWizard" class="btn btn-outline-primary <?=$id?'':'d-none'?>" target="_blank" rel="noopener" href="../../index.php?action=quiz_dinamico&id=<?=$id?>&preview=1"><i class="bi bi-eye me-1"></i>Vista previa</a>
</div>
<?php if(!empty($error)):?><div class="alert alert-danger"><?=htmlspecialchars($error)?></div><?php endif;?>
<?php if(!$iaConfigurada):?><div class="alert alert-info"><strong>La estructura de IA está lista, pero falta la clave del entorno.</strong> Los Wizards seguirán guardando respuestas; sus resúmenes quedarán pendientes hasta definir <code>OPENAI_API_KEY</code> en el <code>config.local.php</code> privado del servidor.</div><?php endif;?>
<?php if(isset($_GET['config'])):?><div class="alert alert-success">Configuración de conexión guardada.</div><?php endif;?>
<?php if(isset($_GET['clonado'])):?><div class="alert alert-success">Clon creado con el ID <?=$id?>. Está en borrador y sin curso ni lección: adáptalo y después vincúlalo desde el <a href="quiz_dinamico.php">módulo de Wizards</a>.</div><?php endif;?>
<?php if($bloqueado):?><div class="alert alert-warning">Este Wizard ya tiene sesiones registradas: su estructura y rutas quedan bloqueadas para proteger el historial. Sí puedes activar la orientación con IA y ajustar sus reglas por pregunta. Para cambiar preguntas, rutas o su función, <strong>clónalo</strong> (ID nuevo); las sesiones existentes conservan este ID y versión.</div><?php endif;?>

<form method="post" data-ajax-form class="row g-3" id="formQuiz"><?=csrf_field()?><input type="hidden" name="id" value="<?=$id?>">
<?php if ($preguntasSinOpciones): ?><div class="col-12"><div class="alert alert-warning mb-0"><i class="bi bi-exclamation-triangle me-1"></i><?= count($preguntasSinOpciones) === 1 ? 'La pregunta ' . $preguntasSinOpciones[0] . ' es' : 'Las preguntas ' . implode(', ', $preguntasSinOpciones) . ' son' ?> de opciones pero no <?= count($preguntasSinOpciones) === 1 ? 'tiene' : 'tienen' ?> ninguna. Mientras tanto, la persona la responde escribiendo un texto.<?= $bloqueado ? ' Como el Wizard ya tiene sesiones, para agregarle opciones hay que clonarlo.' : ' Agrégale opciones o cámbiala a texto.' ?></div></div><?php endif; ?>
<div class="col-12"><div class="accordion" id="acordeonWizardConfig"><div class="accordion-item"><h2 class="accordion-header"><button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#secGeneral" aria-expanded="true" aria-controls="secGeneral">Datos generales</button></h2><div id="secGeneral" class="accordion-collapse collapse show" data-bs-parent="#acordeonWizardConfig"><div class="accordion-body"><div class="row g-3"><div class="col-md-8"><label class="form-label">Título</label><input class="form-control" name="titulo" required value="<?=htmlspecialchars($quiz['titulo'])?>"></div>
<div class="col-md-4"><label class="form-label">Estado</label><select class="form-select" name="estado"><option value="borrador" <?=$quiz['estado']==='borrador'?'selected':''?>>Borrador</option><option value="publicado" <?=$quiz['estado']==='publicado'?'selected':''?>>Publicado</option></select></div>
<div class="col-12"><label class="form-label">Descripción</label><textarea class="form-control" rows="3" name="descripcion"><?=htmlspecialchars($quiz['descripcion'])?></textarea></div>
<div class="col-md-6"><label class="form-label" for="presentacion">Modalidad del wizard <span class="text-danger">*</span></label>
  <?php $presentacionActual = $id ? (string) ($quiz['presentacion'] ?? 'formulario') : ''; ?>
  <select class="form-select" id="presentacion" name="presentacion" required>
    <?php if ($presentacionActual === ''): ?><option value="" selected disabled>Elige Chat o Bloques</option><?php endif; ?>
    <option value="conversacion" <?= $presentacionActual === 'conversacion' ? 'selected' : '' ?>>Chat</option>
    <option value="formulario" <?= $presentacionActual === 'formulario' ? 'selected' : '' ?>>Bloques</option>
    <?php if ($presentacionActual === 'hibrida'): ?><option value="hibrida" selected>Híbrida (versión anterior)</option><?php endif; ?>
  </select>
  <div class="form-text">Chat: cada pregunta y sus controles aparecen como mensajes, y con IA se puede preguntar sin avanzar. Bloques: una tarea a la vez, con el historial desplegable. La persona no elige la modalidad; los recorridos ya iniciados conservan la suya.</div></div>
<div class="col-12"><div class="border rounded p-3"><div class="fw-semibold mb-2"><i class="bi bi-tags me-1"></i>Funciones del discernimiento <a class="small fw-normal ms-2" href="wizard_funciones.php" target="_blank">Catálogo</a></div>
<?php if($funcionesBloqueadas): $nombresF=array_column(wizard_funciones_catalogo($conn,true),'nombre_publico','id');?>
  <p class="mb-1">Principal: <strong><?=htmlspecialchars($nombresF[$funcionesQuiz['principal']]??'')?></strong><?php if($funcionesQuiz['secundarias']):?> · Secundarias: <?=htmlspecialchars(implode(', ',array_map(fn($f)=>$nombresF[$f]??'',$funcionesQuiz['secundarias'])))?><?php endif;?></p>
  <div class="form-text">Protegidas porque el Wizard ya tiene sesiones. Para cambiarlas, clónalo.</div>
<?php else:?>
  <?=recurso_funciones_campos_html($conn,$funcionesQuiz['principal'],$funcionesQuiz['secundarias'],'funcion')?>
<?php endif;?>
</div></div>
</div></div></div></div><div class="accordion-item"><h2 class="accordion-header"><button class="accordion-button<?= (int)($quiz['ia_activa']??0)===1 ? '' : ' collapsed' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#secIA" aria-expanded="<?= (int)($quiz['ia_activa']??0)===1 ? 'true' : 'false' ?>" aria-controls="secIA">Inteligencia artificial</button></h2><div id="secIA" class="accordion-collapse collapse<?= (int)($quiz['ia_activa']??0)===1 ? ' show' : '' ?>" data-bs-parent="#acordeonWizardConfig"><div class="accordion-body"><div class="row g-3"><div class="col-12">
  <div class="card border-primary-subtle p-3">
    <div class="form-check form-switch">
      <input class="form-check-input" type="checkbox" role="switch" name="ia_activa" id="iaActiva" <?= (int)($quiz['ia_activa']??0)===1?'checked':'' ?>>
      <label class="form-check-label fw-semibold" for="iaActiva">Usar IA durante el recorrido y al finalizar</label>
    </div>
    <div class="form-text mb-2">Las preguntas que marques como adaptativas pueden interpretar la respuesta y crear la siguiente pregunta. Al terminar también puede generar el resumen.</div>
    <input type="hidden" name="cierre_configurado" value="1">
    <div class="form-check form-switch mt-3">
      <input class="form-check-input" type="checkbox" role="switch" name="ia_generar_resumen" id="iaGenerarResumen" <?= (int)($quiz['ia_generar_resumen']??1)===1?'checked':'' ?>>
      <label class="form-check-label" for="iaGenerarResumen">Generar resumen personal al terminar</label>
    </div>
    <div class="form-check form-switch">
      <input class="form-check-input" type="checkbox" role="switch" name="ia_generar_preguntas" id="iaGenerarPreguntas" <?= (int)($quiz['ia_generar_preguntas']??1)===1?'checked':'' ?>>
      <label class="form-check-label" for="iaGenerarPreguntas">Generar preguntas para seguir avanzando</label>
    </div>
    <div class="form-check form-switch mb-3">
      <input class="form-check-input" type="checkbox" role="switch" name="mostrar_respuestas" id="mostrarRespuestas" <?= (int)($quiz['mostrar_respuestas']??1)===1?'checked':'' ?>>
      <label class="form-check-label" for="mostrarRespuestas">Mostrar las respuestas guardadas al terminar</label>
    </div>
    <div class="form-text mb-2">Si apagas las preguntas para seguir avanzando, el recorrido termina en el resumen o en las respuestas, sin abrir otra exploración.</div>
    <label class="form-label small" for="iaObjetivo">Objetivo de la reflexión para la IA</label>
    <textarea class="form-control" rows="2" id="iaObjetivo" name="ia_objetivo" placeholder="Ejemplo: ayudar al usuario a identificar un cambio concreto y su siguiente paso."><?=htmlspecialchars((string)($quiz['ia_objetivo']??''))?></textarea>
    <label class="form-label small mt-3" for="iaReglas">Reglas y especificaciones del recorrido</label>
    <textarea class="form-control" rows="5" id="iaReglas" name="ia_reglas" placeholder="Ejemplo: avanza de lo general a lo concreto; no sugieras soluciones; pregunta primero por el área, luego por el cambio, después por el obstáculo y termina con un primer paso posible."><?=htmlspecialchars((string)($quiz['ia_reglas']??''))?></textarea>
    <div class="form-text">Estas reglas se guardan en la base y delimitan todas las preguntas nuevas que la IA puede redactar.</div>
    <label class="form-label small mt-3" for="iaMaxPreguntas">Máximo de preguntas creadas o contextualizadas por IA por recorrido</label>
    <input class="form-control" style="max-width:160px" type="number" min="1" max="20" id="iaMaxPreguntas" name="ia_max_preguntas" value="<?=max(1,min(20,(int)($quiz['ia_max_preguntas']??6)))?>">
  </div>
</div></div></div></div></div><div class="accordion-item"><h2 class="accordion-header"><button class="accordion-button<?=$bloqueado?'':' collapsed'?>" type="button" data-bs-toggle="collapse" data-bs-target="#secPreguntas" aria-expanded="<?=$bloqueado?'true':'false'?>" aria-controls="secPreguntas">Preguntas y ramas<?=$bloqueado?' <span class="badge text-bg-secondary ms-2">'.count($preguntas).' · solo lectura</span>':''?></button></h2><div id="secPreguntas" class="accordion-collapse collapse<?=$bloqueado?' show':''?>" data-bs-parent="#acordeonWizardConfig"><div class="accordion-body"><div class="row g-3"><?php if(!$bloqueado):?>
<div class="col-12">
  <div class="d-flex justify-content-between align-items-center">
    <h2 class="h5 mb-0">Preguntas</h2>
    <button type="button" id="agregarPregunta" class="btn btn-sm btn-outline-primary">+ Agregar pregunta</button>
  </div>
    <div class="form-text mb-2">Cada opción (o pregunta libre) define cuál será la siguiente pregunta. En un paso adaptativo, esta configuración también mantiene el flujo si la IA no está disponible.</div>
  <div class="mb-3">
    <label class="form-label">Pregunta inicial</label>
    <select class="form-select" id="preguntaInicial" name="pregunta_inicial_temp_id" style="max-width:420px"></select>
  </div>
  <div id="preguntas"></div>
</div>
<?php else: ?>
  <input type="hidden" name="pregunta_inicial_temp_id" value="<?=htmlspecialchars($preguntaInicialActual)?>">
  <div class="col-12">
    <h2 class="h5">Preguntas y ramas (solo lectura)</h2>
    <p class="form-text mt-0">Esta es la estructura con la que se han hecho las sesiones. Las preguntas, opciones y rutas no se editan aquí: para cambiarlas, clona el Wizard. Sí puedes ajustar la IA y la lista de cambios de cada pregunta.</p>
    <?php
      $numPregunta = []; foreach ($preguntas as $i => $pp) $numPregunta[(int) $pp['id']] = $i + 1;
      $tiposEtiqueta = ['opcion_unica' => 'Opción única', 'opcion_multiple' => 'Opción múltiple', 'lista' => 'Lista', 'texto_corto' => 'Texto corto', 'texto_libre' => 'Texto libre', 'numero' => 'Número', 'fecha' => 'Fecha'];
      $destino = static function ($sigId) use ($numPregunta): string {
          $sigId = (int) $sigId;
          if (!$sigId) return 'Termina el Wizard';
          return isset($numPregunta[$sigId]) ? 'Pregunta ' . $numPregunta[$sigId] : 'Pregunta #' . $sigId;
      };
    ?>
    <?php foreach($preguntas as $i => $p): ?>
      <div class="card p-3 mb-3">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
          <span class="badge text-bg-dark">Pregunta <?= $i + 1 ?></span>
          <span class="badge text-bg-light border"><?= htmlspecialchars($tiposEtiqueta[$p['tipo']] ?? $p['tipo']) ?></span>
          <?php if ((string) $p['id'] === $preguntaInicialActual): ?><span class="badge text-bg-warning">Inicial</span><?php endif; ?>
          <?php if ((int) $p['id'] === (int) ($quiz['pregunta_para_que_id'] ?? 0)): ?><span class="badge text-bg-info">Para qué</span><?php endif; ?>
        </div>
        <div class="fw-semibold"><?= nl2br(htmlspecialchars((string) $p['enunciado'])) ?></div>
        <?php if (trim((string) ($p['ayuda'] ?? '')) !== ''): ?><div class="small text-muted mt-1"><?= nl2br(htmlspecialchars((string) $p['ayuda'])) ?></div><?php endif; ?>
        <?php if (!empty($p['opciones'])): ?>
          <ul class="list-group list-group-flush small my-2">
            <?php foreach ($p['opciones'] as $op): ?>
              <li class="list-group-item px-0 d-flex justify-content-between gap-2"><span><?= htmlspecialchars((string) $op['texto']) ?></span><?php if (in_array($p['tipo'], $tiposRamaPorOpcion, true)): ?><span class="text-muted text-nowrap">→ <?= htmlspecialchars($destino($op['siguiente_pregunta_id'])) ?></span><?php endif; ?></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <?php if (in_array($p['tipo'], $tiposConOpciones, true) && empty($p['opciones']) && !empty($p['mostrar_cambios'])): ?><div class="small my-2"><span class="badge text-bg-warning">Opciones</span> los cambios de la persona (menú de cambios dentro de la pregunta)</div><?php elseif (in_array($p['tipo'], $tiposConOpciones, true) && empty($p['opciones']) && !empty($p['mostrar_acciones'])): ?><div class="small my-2"><span class="badge text-bg-warning">Opciones</span> las acciones de la persona (menú de acciones dentro de la pregunta)</div><?php endif; ?>
        <?php if (!in_array($p['tipo'], $tiposRamaPorOpcion, true) || empty($p['opciones'])): ?><div class="small text-muted mb-2">Siguiente: <?= htmlspecialchars($destino($p['siguiente_pregunta_id'])) ?></div><?php endif; ?>
        <hr class="my-2">
        <input type="hidden" name="pregunta_existente_id[]" value="<?=(int)$p['id']?>">
        <input type="hidden" class="ia-adaptativa-valor" name="pregunta_existente_ia_adaptativa[]" value="<?=(int)($p['ia_adaptativa']??0)?>">
        <?= $htmlNivelIa($p, 'pregunta_existente_ia_nivel[]') ?>
        <label class="form-label small">Instrucciones específicas para crear la siguiente pregunta</label>
        <textarea class="form-control" rows="2" name="pregunta_existente_ia_instrucciones[]" placeholder="Qué debe identificar o preguntar después, dentro de las reglas generales."><?=htmlspecialchars((string)($p['ia_instrucciones']??''))?></textarea>
        <input type="hidden" class="mostrar-cambios-valor" name="pregunta_existente_mostrar_cambios[]" value="<?=(int)($p['mostrar_cambios']??0)?>">
        <div class="form-check form-switch mt-3">
          <input class="form-check-input mostrar-cambios-check" type="checkbox" <?=(int)($p['mostrar_cambios']??0)===1?'checked':''?>>
          <label class="form-check-label fw-semibold">Mostrar al usuario la lista de sus cambios</label>
        </div>
        <div class="form-text">Antes de esta pregunta aparece la lista de cambios del usuario (resaltando el que está trabajando) y el botón «Agregar más cambios».</div>
        <input type="hidden" class="omitir-valor" name="pregunta_existente_permite_omitir[]" value="<?=(int)($p['permite_omitir']??0)?>">
        <div class="form-check form-switch mt-3">
          <input class="form-check-input omitir-check" type="checkbox" <?=(int)($p['permite_omitir']??0)===1?'checked':''?>>
          <label class="form-check-label fw-semibold">Permitir omitir esta pregunta</label>
        </div>
        <div class="form-text">En una pregunta de texto aparece «Pasar». En la última, «Terminar sin añadir nada». «paso» escrito o dicho también la omite y no entra en el resumen.</div>
        <input type="hidden" class="narrar-valor" name="pregunta_existente_narrar[]" value="<?=(int)($p['narrar_pregunta']??0)?>">
        <div class="form-check form-switch mt-3">
          <input class="form-check-input narrar-check" type="checkbox" <?=(int)($p['narrar_pregunta']??0)===1?'checked':''?>>
          <label class="form-check-label fw-semibold">Arjuna narra esta pregunta</label>
        </div>
        <label class="form-label small mt-2">Cómo la dice la voz en vivo</label>
        <select class="form-select form-select-sm mb-2" name="pregunta_existente_narracion_modo[]">
          <option value="esencia" <?= ($p['narracion_modo'] ?? 'esencia') !== 'literal' ? 'selected' : '' ?>>Con sus palabras</option>
          <option value="literal" <?= ($p['narracion_modo'] ?? '') === 'literal' ? 'selected' : '' ?>>Literalmente</option>
        </select>
        <label class="form-label small">Texto que narra</label>
        <textarea class="form-control" rows="2" name="pregunta_existente_narracion[]" placeholder="[Pausa de 3 segundos] no se pronuncia."><?=htmlspecialchars((string)($p['narracion_texto']??''))?></textarea>
        <div class="mt-3"><?= $htmlEtapa($p, 'pregunta_existente_') ?></div>
        <label class="form-label small mt-2">Objetivo de este bloque</label>
        <textarea class="form-control mb-2" rows="2" name="pregunta_existente_objetivo[]"><?=htmlspecialchars((string)($p['objetivo_bloque']??''))?></textarea>
        <label class="form-label small">Información necesaria para avanzar</label>
        <textarea class="form-control mb-2" rows="2" name="pregunta_existente_criterio[]"><?=htmlspecialchars((string)($p['criterio_avance']??''))?></textarea>
        <input type="hidden" class="mostrar-acciones-valor" name="pregunta_existente_mostrar_acciones[]" value="<?=(int)($p['mostrar_acciones']??0)?>">
        <div class="form-check form-switch mt-3">
          <input class="form-check-input mostrar-acciones-check" type="checkbox" <?=(int)($p['mostrar_acciones']??0)===1?'checked':''?>>
          <label class="form-check-label fw-semibold">Mostrar al usuario la lista de sus acciones</label>
        </div>
        <div class="form-text">Despliega las acciones de todos sus cambios, agrupadas por cambio, para que elija una, y la opción «Agregar una acción nueva» vinculada al cambio que escoja.</div>
        <?= $htmlComparar($p, 'pregunta_existente_comparar[]') ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?></div></div></div></div></div></div>

<div class="col-12 d-flex flex-wrap align-items-center gap-2"><button class="btn btn-success">Guardar Wizard</button><a id="btnProbarWizard" class="btn btn-outline-primary <?=$id?'':'d-none'?>" target="_blank" rel="noopener" href="../../index.php?action=quiz_dinamico&id=<?=$id?>&preview=1"><i class="bi bi-eye me-1"></i>Probar antes de publicar</a><span id="wizardAutosaveEstado" class="small" aria-live="polite"></span></div>
</form>

<?php if ($id): $cfgBloq = $bloqueado && !empty($quiz['config_definida_at']); $opFija = $bloqueado && !empty($quiz['pregunta_para_que_id']);
  $preguntasTexto = array_values(array_filter($preguntas ?? [], fn($p) => in_array($p['tipo'], ['texto_corto','texto_libre'], true)));
  $opActual = (string) ($quiz['operacion'] ?? 'contexto'); $pregOrigen = $opActual === 'para_que' ? (int) ($quiz['pregunta_para_que_id'] ?? 0) : (int) ($quiz['operacion_pregunta_id'] ?? 0);
  $selCfg = function (string $name, array $opciones, string $actual) use ($cfgBloq) { $h = '<select class="form-select" name="' . $name . '"' . ($cfgBloq ? ' disabled' : '') . '>'; foreach ($opciones as $k => $t) $h .= '<option value="' . htmlspecialchars($k) . '"' . ($k === $actual ? ' selected' : '') . '>' . htmlspecialchars($t) . '</option>'; return $h . '</select>'; }; ?>
<form method="post" class="card p-3 mt-4" id="vinculoParaQue">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= $id ?>">
  <input type="hidden" name="accion" value="config_conexion">
  <h2 class="h5 mb-1">Conexión con Mi proceso y aprendizaje</h2>
  <p class="small text-muted">Cada capa se configura por separado de la función. Las sesiones guardan la configuración con la que empezaron.</p>
  <?php if ($cfgBloq): ?><div class="alert alert-secondary small py-2">Configuración protegida: el Wizard ya tiene sesiones. Para cambiarla, clónalo (ID nuevo).</div><?php elseif ($bloqueado): ?><div class="alert alert-info small py-2">El Wizard ya tiene sesiones: esta configuración se puede definir <strong>una vez</strong>; después quedará protegida.<?= $opFija ? ' La operación «para qué» ya está en uso y se conserva.' : '' ?></div><?php endif; ?>
  <div class="fw-semibold mt-2">1 · Menús contextuales</div>
  <div class="row g-2 mt-1">
    <div class="col-md-4"><label class="form-label small">Menú de áreas</label><?= $selCfg('menu_area', WIZARD_MENU_AREA, (string) ($quiz['menu_area'] ?? 'ninguno')) ?><div class="form-text">Se pide al crear un cambio nuevo o al inicio; un cambio existente conserva su área.</div></div>
    <div class="col-md-4"><label class="form-label small">Selector de cambios</label><?= $selCfg('menu_cambio', WIZARD_MENU_CAMBIO, (string) ($quiz['menu_cambio'] ?? 'ninguno')) ?><div class="form-text">Un cambio con cadena en este curso se retoma en su Wizard y lección; uno nuevo empieza en el primer Wizard.</div></div>
    <div class="col-md-4"><label class="form-label small">Menú de acciones del cambio</label><?= $selCfg('menu_acciones', WIZARD_MENU_ACCIONES, (string) ($quiz['menu_acciones'] ?? 'ninguno')) ?><div class="form-text">Filtrado por el cambio confirmado; se puede no elegir acción.</div></div>
  </div>
  <div class="fw-semibold mt-3">2 · Operación y mapeo del resultado</div>
  <div class="row g-2 mt-1">
    <div class="col-md-7"><label class="form-label small">Qué hace el Wizard en Mi proceso</label><?php if ($opFija): ?><input type="hidden" name="operacion" value="para_que"><?php endif; ?><?= $opFija ? '<select class="form-select" disabled><option>' . htmlspecialchars(WIZARD_OPERACIONES['para_que']) . '</option></select>' : $selCfg('operacion', WIZARD_OPERACIONES, $opActual) ?></div>
    <div class="col-md-5"><label class="form-label small">Pregunta o variable de origen</label>
      <?php if ($opFija): ?><input type="hidden" name="operacion_pregunta_id" value="<?= (int) $quiz['pregunta_para_que_id'] ?>"><?php endif; ?>
      <select class="form-select" name="operacion_pregunta_id"<?= ($cfgBloq || $opFija) ? ' disabled' : '' ?>><option value="">Sin pregunta de origen</option><?php foreach ($preguntasTexto as $pt): ?><option value="<?= (int) $pt['id'] ?>"<?= (int) $pt['id'] === $pregOrigen ? ' selected' : '' ?>><?= htmlspecialchars(mb_strimwidth($pt['enunciado'], 0, 90, '…')) ?></option><?php endforeach; ?></select>
      <div class="form-text">Respuesta de texto que se guarda (para qué, acción nueva o cambio nuevo).</div></div>
  </div>
  <p class="form-text mb-0">Toda escritura se muestra a la persona y se guarda solo si la confirma. Todas las operaciones funcionan con o sin IA; con IA, el «para qué» se confirma al terminar el recorrido.</p>
  <div class="fw-semibold mt-3">3 · Objetivo y validación del aprendizaje</div>
  <div class="row g-2 mt-1">
    <div class="col-md-6"><label class="form-label small">Objetivo pedagógico</label><textarea class="form-control" rows="2" name="objetivo_pedagogico"<?= $cfgBloq ? ' disabled' : '' ?>><?= htmlspecialchars((string) ($quiz['objetivo_pedagogico'] ?? '')) ?></textarea></div>
    <div class="col-md-6"><label class="form-label small">Criterio observable</label><textarea class="form-control" rows="2" name="criterio_observable"<?= $cfgBloq ? ' disabled' : '' ?>><?= htmlspecialchars((string) ($quiz['criterio_observable'] ?? '')) ?></textarea></div>
    <div class="col-md-6"><label class="form-label small">Método de validación</label><?= $selCfg('metodo_validacion', WIZARD_METODOS_VALIDACION, (string) ($quiz['metodo_validacion'] ?? 'pendiente')) ?></div>
  </div>
  <p class="form-text">Sin objetivo y criterio, cada recorrido completado se registra como participación. Terminar el Wizard no valida por sí solo el aprendizaje (salvo la regla automática).</p>
  <?php if (!$cfgBloq): ?><div><button type="submit" class="btn btn-outline-primary">Guardar configuración</button></div><?php endif; ?>
</form>
<?php endif; ?>

<script>
// Selectores «Intervención de Arjuna» y «Tipo de etapa», y tarjeta comparativa (los dos modos del editor).
function wzBloqueDe(el){ return el.closest('.quiz-pregunta') || el.closest('.card'); }
function wzSincronizarNivel(sel){
  const b = wzBloqueDe(sel); if (!b) return;
  const h = b.querySelector('.ia-adaptativa-valor'); if (h) h.value = sel.value === 'protegido' ? '0' : '1';
  const a = b.querySelector('.ia-nivel-ayuda'); if (a) a.textContent = sel.selectedOptions[0]?.dataset.ayuda || '';
}
function wzSincronizarEtapa(sel){
  const b = wzBloqueDe(sel); if (!b) return;
  const v = sel.value;
  [['.informativa-valor','informativa'],['.cubierto-valor','opcional'],['.protegido-valor','obligatoria'],['.terminal-valor','terminal']].forEach(function(par){
    const h = b.querySelector(par[0]); if (h) h.value = v === par[1] ? '1' : '0';
  });
  const a = b.querySelector('.etapa-ayuda'); if (a) a.textContent = sel.selectedOptions[0]?.dataset.ayuda || '';
}
function wzCompararGuardar(box){
  const activa = box.querySelector('.comparar-check').checked;
  box.querySelector('.comparar-detalle').classList.toggle('d-none', !activa);
  const datos = { activa: activa ? 1 : 0,
    campos: box.querySelector('.comparar-campos').value.split('\n').map(t => t.trim()).filter(Boolean),
    esquema: box.querySelector('.comparar-esquema')?.checked ? 1 : 0,
    perspectivas: [] };
  const titulos = box.querySelectorAll('.comparar-titulo');
  box.querySelectorAll('.comparar-fuentes').forEach(function(sel, i){
    const fuentes = Array.from(sel.selectedOptions).map(o => o.value);
    if (fuentes.length) datos.perspectivas.push({ titulo: titulos[i].value.trim(), fuentes: fuentes });
  });
  box.querySelector('.comparar-valor').value = activa ? JSON.stringify(datos) : '';
}
// fuentes(): [{id, texto}] con las demás preguntas del Wizard.
function wzCompararMontar(box, fuentes){
  let datos = {};
  try { datos = JSON.parse(box.querySelector('.comparar-valor').value || '{}') || {}; } catch (e) { datos = {}; }
  box.querySelector('.comparar-check').checked = !!datos.activa;
  box.querySelector('.comparar-campos').value = (datos.campos || []).join('\n');
  const esq = box.querySelector('.comparar-esquema'); if (esq) esq.checked = !!datos.esquema;
  const titulos = box.querySelectorAll('.comparar-titulo');
  (datos.perspectivas || []).forEach(function(per, i){ if (titulos[i]) titulos[i].value = per.titulo || ''; });
  box._fuentes = fuentes;
  box._elegidas = [0, 1, 2].map(i => ((datos.perspectivas || [])[i]?.fuentes || []).map(String));
  wzCompararRefrescar(box);
  box.querySelector('.comparar-detalle').classList.toggle('d-none', !datos.activa);
  box.addEventListener('input', () => wzCompararGuardar(box));
  box.addEventListener('change', function(e){
    if (e.target.matches('.comparar-fuentes')) {
      const i = Array.from(box.querySelectorAll('.comparar-fuentes')).indexOf(e.target);
      box._elegidas[i] = Array.from(e.target.selectedOptions).map(o => o.value);
    }
    wzCompararGuardar(box);
  });
}
function wzCompararRefrescar(box){
  const lista = box._fuentes ? box._fuentes() : [];
  box.querySelectorAll('.comparar-fuentes').forEach(function(sel, i){
    const elegidas = (box._elegidas && box._elegidas[i]) || [];
    sel.innerHTML = '';
    lista.forEach(function(f){
      const o = document.createElement('option');
      o.value = String(f.id); o.textContent = f.texto; o.selected = elegidas.includes(String(f.id));
      sel.appendChild(o);
    });
  });
}
document.addEventListener('change', function(e){
  if (e.target.matches('.ia-nivel-select')) wzSincronizarNivel(e.target);
  if (e.target.matches('.etapa-select')) wzSincronizarEtapa(e.target);
});
</script>
<?php if(!$bloqueado):?>
<template id="tplPregunta">
  <div class="accordion-item quiz-pregunta">
    <h2 class="accordion-header">
      <button type="button" class="accordion-button collapsed pregunta-titulo" data-bs-toggle="collapse" aria-expanded="false">Pregunta</button>
    </h2>
    <div class="accordion-collapse collapse">
    <div class="accordion-body">
    <div class="row g-2">
      <div class="col-md-3">
        <label class="form-label small">Tipo</label>
        <select class="form-select form-select-sm pregunta-tipo" name="pregunta_tipo[]">
          <option value="opcion_unica">Opción única</option>
          <option value="opcion_multiple">Casillas (varias respuestas)</option>
          <option value="lista">Lista desplegable</option>
          <option value="texto_corto">Respuesta corta</option>
          <option value="texto_libre">Respuesta larga</option>
          <option value="numero">Número</option>
          <option value="fecha">Fecha</option>
        </select>
      </div>
      <div class="col-md-9 d-flex justify-content-end align-items-start gap-1">
        <button type="button" class="btn btn-sm subir">↑</button>
        <button type="button" class="btn btn-sm bajar">↓</button>
        <button type="button" class="btn btn-sm text-danger quitar">× Quitar</button>
      </div>
      <div class="col-12">
        <label class="form-label small">Enunciado</label>
        <textarea class="form-control" name="pregunta_enunciado[]" rows="2" required placeholder="¿Qué quieres preguntar? Puede ser un texto largo; usa **negritas** y saltos de línea."></textarea>
        <input type="hidden" name="pregunta_temp_id[]" class="pregunta-temp-id">
      </div>
      <div class="col-12">
        <label class="form-label small">Ayuda / instrucción (opcional)</label>
        <input class="form-control" name="pregunta_ayuda[]">
      </div>
      <div class="col-12 border rounded p-3 bg-light-subtle">
        <input type="hidden" class="orientar-valor" name="pregunta_orientar[]" value="0">
        <div class="form-check form-switch">
          <input class="form-check-input orientar-check" type="checkbox">
          <label class="form-check-label fw-semibold">Orientar al usuario antes de la pregunta</label>
        </div>
        <div class="form-text mb-2">Explica qué se pretende con esta pregunta. Se muestra al estudiante antes de preguntarle, y si la narración está activa, Arjuna también la dice.</div>
        <label class="form-label small">Explicación de la intención de la pregunta</label>
        <textarea class="form-control" rows="2" name="pregunta_orientacion[]" placeholder="Ejemplo: Aquí buscamos identificar el área de tu vida donde quieres empezar a cambiar."></textarea>
      </div>
      <div class="col-12 border rounded p-3 bg-light-subtle">
        <input type="hidden" class="mostrar-cambios-valor" name="pregunta_mostrar_cambios[]" value="0">
        <div class="form-check form-switch">
          <input class="form-check-input mostrar-cambios-check" type="checkbox">
          <label class="form-check-label fw-semibold">Mostrar al usuario la lista de sus cambios</label>
        </div>
        <div class="form-text">Antes de esta pregunta aparece la lista de cambios que el usuario tiene registrados (resaltando el que está trabajando) y el botón «Agregar más cambios».</div>
      </div>
      <div class="col-12 border rounded p-3 bg-light-subtle">
        <input type="hidden" class="mostrar-acciones-valor" name="pregunta_mostrar_acciones[]" value="0">
        <div class="form-check form-switch">
          <input class="form-check-input mostrar-acciones-check" type="checkbox">
          <label class="form-check-label fw-semibold">Mostrar al usuario la lista de sus acciones</label>
        </div>
        <div class="form-text">Despliega las acciones de todos sus cambios, agrupadas por cambio, para que elija una, y la opción «Agregar una acción nueva» vinculada al cambio que escoja. En una pregunta de opciones sin opciones propias, la acción elegida es la respuesta.</div>
        <?= $htmlComparar([], 'pregunta_comparar[]') ?>
      </div>
      <div class="col-12 border rounded p-3 bg-light-subtle">
        <input type="hidden" class="omitir-valor" name="pregunta_permite_omitir[]" value="0">
        <div class="form-check form-switch">
          <input class="form-check-input omitir-check" type="checkbox">
          <label class="form-check-label fw-semibold">Permitir omitir esta pregunta</label>
        </div>
        <div class="form-text">En una pregunta de texto aparece «Pasar». En la última, «Terminar sin añadir nada». Escribir o decir «paso» también la omite y no entra en el resumen.</div>
      </div>
      <div class="col-12 border rounded p-3 bg-light-subtle">
        <input type="hidden" class="ia-adaptativa-valor" name="pregunta_ia_adaptativa[]" value="0">
        <?= $htmlNivelIa([], 'pregunta_ia_nivel[]') ?>
        <label class="form-label small">Instrucciones específicas para el siguiente paso</label>
        <textarea class="form-control" rows="2" name="pregunta_ia_instrucciones[]" placeholder="Ejemplo: identifica el área elegida y pregunta qué cambio quiere poner en marcha ahí."></textarea>
      </div>
      <div class="col-12 border rounded p-3 bg-light-subtle">
        <input type="hidden" class="narrar-valor" name="pregunta_narrar[]" value="0">
        <div class="form-check form-switch">
          <input class="form-check-input narrar-check" type="checkbox">
          <label class="form-check-label fw-semibold">Arjuna narra esta pregunta</label>
        </div>
        <div class="form-text mb-2">El botón de reproducción lee el texto. El micrófono no vuelve a narrarlo si ya se escuchó.</div>
        <label class="form-label small">Cómo la dice la voz en vivo</label>
        <select class="form-select form-select-sm mb-2" name="pregunta_narracion_modo[]">
          <option value="esencia">Con sus palabras</option>
          <option value="literal">Literalmente</option>
        </select>
        <label class="form-label small">Texto que narra (opcional)</label>
        <textarea class="form-control" rows="2" name="pregunta_narracion[]" placeholder="Si lo dejas vacío, narra el enunciado. Una pausa se escribe [Pausa de 3 segundos] y no se pronuncia."></textarea>
      </div>
      <div class="col-12 border rounded p-3 bg-light-subtle">
        <?= $htmlEtapa([], 'pregunta_') ?>
      </div>
      <div class="col-12 border rounded p-3 bg-light-subtle">
        <label class="form-label small">Objetivo de este bloque</label>
        <textarea class="form-control mb-2" rows="2" name="pregunta_objetivo[]" placeholder="Qué tiene que quedar claro para poder avanzar."></textarea>
        <label class="form-label small">Información necesaria para avanzar</label>
        <textarea class="form-control mb-2" rows="2" name="pregunta_criterio[]" placeholder="Qué debe contener la respuesta para considerar el objetivo cubierto."></textarea>
        <div class="form-text">El servidor solo acepta un salto hacia una etapa opcional y nunca por encima de una obligatoria.</div>
      </div>
      <div class="col-12 pregunta-bloque-ruta-comun d-none">
        <label class="form-label small">Siguiente pregunta</label>
        <div class="form-text mb-1 ruta-comun-ayuda">Ruta común después de responder.</div>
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
    </div>
  </div>
</template>
<template id="tplOpcion">
  <div class="row g-2 align-items-end mb-2 quiz-opcion">
    <div class="col-md-5"><input class="form-control form-control-sm" name="opcion_texto[]" placeholder="Texto de la opción" required></div>
    <div class="col-md-5 opcion-ruta"><select class="form-select form-select-sm opcion-siguiente" name="opcion_siguiente_temp_id[]"></select></div>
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
  let cargandoInicial = true;
  const preguntaCards = []; // { tempId, row, enunciadoInput }

  function marcarCambioEstructural(){
    if (!cargandoInicial) document.getElementById('formQuiz').dispatchEvent(new Event('input', {bubbles:true}));
  }

  function etiquetaPregunta(tempId){
    const c = preguntaCards.find(p => p.tempId === tempId);
    const texto = c ? (c.enunciadoInput.value || '(sin enunciado)') : '';
    return (texto.length > 40 ? texto.slice(0,40)+'…' : texto);
  }

  function repoblarTodosLosSelects(){
    const opciones = ['<option value="">— Terminar Wizard —</option>']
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
    document.querySelectorAll('.quiz-pregunta .comparar-config').forEach(wzCompararRefrescar);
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
    r.querySelector('.quitar-opcion').onclick = () => { r.remove(); marcarCambioEstructural(); };
    row.querySelector('.opciones-lista').appendChild(n);
    const selOpcion = row.querySelector('.opciones-lista').lastElementChild.querySelector('.opcion-siguiente');
    repoblarTodosLosSelects();
    if (datos.siguiente_temp_id) pendientesSiguiente.push({ selector: selOpcion, tempId: datos.siguiente_temp_id });
    marcarCambioEstructural();
  }

  function actualizarTipoVisible(row){
    const tipo = row.querySelector('.pregunta-tipo').value;
    const conOpciones = ['opcion_unica','opcion_multiple','lista'].includes(tipo);
    const rutaPorOpcion = ['opcion_unica','lista'].includes(tipo);
    row.querySelector('.pregunta-bloque-ruta-comun').classList.toggle('d-none', rutaPorOpcion);
    row.querySelector('.pregunta-bloque-opciones').classList.toggle('d-none', !conOpciones);
    row.querySelectorAll('.opcion-ruta').forEach(el => el.classList.toggle('d-none', !rutaPorOpcion));
    row.querySelectorAll('[name="opcion_texto[]"]').forEach(el => { el.required = conOpciones; });
    const ayuda = row.querySelector('.ruta-comun-ayuda');
    if (ayuda) ayuda.textContent = tipo === 'opcion_multiple'
      ? 'Todas las combinaciones de casillas continúan por esta misma ruta.'
      : 'Ruta común después de responder.';
  }

  function actualizarTitulosPreguntas(){
    box.querySelectorAll('.quiz-pregunta').forEach((r, i) => {
      const enunciado = r.querySelector('[name="pregunta_enunciado[]"]').value.trim();
      r.querySelector('.pregunta-titulo').textContent = 'Pregunta ' + (i + 1) + (enunciado ? ': ' + enunciado : ' (sin enunciado todavía)');
    });
  }

  function agregarPregunta(datos = {}){
    contador++;
    const tempId = datos.temp_id || ('nueva' + contador);
    const n = tplPregunta.content.cloneNode(true);
    const row = n.querySelector('.quiz-pregunta');
    row.dataset.tempId = tempId;
    const idColapso = 'pregunta-colapso-' + tempId.replace(/[^a-zA-Z0-9_-]/g, '');
    const colapso = row.querySelector('.accordion-collapse');
    colapso.id = idColapso;
    colapso.dataset.bsParent = '#preguntas';
    const botonTitulo = row.querySelector('.pregunta-titulo');
    if ((datos.ia_nivel && datos.ia_nivel !== 'protegido') || datos.comparar_json || Number(datos.ia_adaptativa || 0) === 1 || Number(datos.narrar_pregunta || 0) === 1 || Number(datos.orientar_pregunta || 0) === 1 || Number(datos.mostrar_cambios || 0) === 1 || Number(datos.mostrar_acciones || 0) === 1 || Number(datos.permite_omitir || 0) === 1) {
      colapso.classList.add('show');
      botonTitulo.classList.remove('collapsed');
      botonTitulo.setAttribute('aria-expanded', 'true');
    }
    botonTitulo.dataset.bsTarget = '#' + idColapso;
    botonTitulo.setAttribute('aria-controls', idColapso);
    row.querySelector('.pregunta-temp-id').value = tempId;
    row.querySelector('.pregunta-tipo').value = datos.tipo || 'opcion_unica';
    const enunciadoInput = row.querySelector('[name="pregunta_enunciado[]"]');
    enunciadoInput.value = datos.enunciado || '';
    row.querySelector('[name="pregunta_ayuda[]"]').value = datos.ayuda || '';
    const nivelSel = row.querySelector('.ia-nivel-select');
    nivelSel.value = datos.ia_nivel || (Number(datos.ia_adaptativa || 0) === 1 ? 'bifurcacion' : 'protegido');
    const etapaSel = row.querySelector('.etapa-select');
    etapaSel.value = datos.etapa || 'normal';
    row.querySelector('[name="pregunta_ia_instrucciones[]"]').value = datos.ia_instrucciones || '';
    const narrarCheck = row.querySelector('.narrar-check');
    const narrarValor = row.querySelector('.narrar-valor');
    narrarCheck.checked = Number(datos.narrar_pregunta || 0) === 1;
    narrarValor.value = narrarCheck.checked ? '1' : '0';
    narrarCheck.onchange = () => { narrarValor.value = narrarCheck.checked ? '1' : '0'; };
    row.querySelector('[name="pregunta_narracion[]"]').value = datos.narracion_texto || '';
    const modoNarracion = row.querySelector('[name="pregunta_narracion_modo[]"]');
    if (modoNarracion) modoNarracion.value = datos.narracion_modo === 'literal' ? 'literal' : 'esencia';
    row.querySelector('[name="pregunta_objetivo[]"]').value = datos.objetivo_bloque || '';
    row.querySelector('[name="pregunta_criterio[]"]').value = datos.criterio_avance || '';
    row.querySelector('.comparar-valor').value = datos.comparar_json || '';
    const orientarCheck = row.querySelector('.orientar-check');
    const orientarValor = row.querySelector('.orientar-valor');
    orientarCheck.checked = Number(datos.orientar_pregunta || 0) === 1;
    orientarValor.value = orientarCheck.checked ? '1' : '0';
    orientarCheck.onchange = () => { orientarValor.value = orientarCheck.checked ? '1' : '0'; };
    row.querySelector('[name="pregunta_orientacion[]"]').value = datos.orientacion_texto || '';
    const cambiosCheck = row.querySelector('.mostrar-cambios-check');
    const cambiosValor = row.querySelector('.mostrar-cambios-valor');
    cambiosCheck.checked = Number(datos.mostrar_cambios || 0) === 1;
    cambiosValor.value = cambiosCheck.checked ? '1' : '0';
    cambiosCheck.onchange = () => { cambiosValor.value = cambiosCheck.checked ? '1' : '0'; };
    const accionesCheck = row.querySelector('.mostrar-acciones-check');
    const accionesValor = row.querySelector('.mostrar-acciones-valor');
    accionesCheck.checked = Number(datos.mostrar_acciones || 0) === 1;
    accionesValor.value = accionesCheck.checked ? '1' : '0';
    accionesCheck.onchange = () => { accionesValor.value = accionesCheck.checked ? '1' : '0'; };
    const omitirCheck = row.querySelector('.omitir-check');
    const omitirValor = row.querySelector('.omitir-valor');
    omitirCheck.checked = Number(datos.permite_omitir || 0) === 1;
    omitirValor.value = omitirCheck.checked ? '1' : '0';
    omitirCheck.onchange = () => { omitirValor.value = omitirCheck.checked ? '1' : '0'; };
    enunciadoInput.oninput = () => { repoblarTodosLosSelects(); actualizarTitulosPreguntas(); };
    row.querySelector('.pregunta-tipo').onchange = () => actualizarTipoVisible(row);
    row.querySelector('.quitar').onclick = () => {
      row.remove();
      const idx = preguntaCards.findIndex(p => p.tempId === tempId);
      if (idx !== -1) preguntaCards.splice(idx, 1);
      repoblarTodosLosSelects();
      actualizarTitulosPreguntas();
      marcarCambioEstructural();
    };
    row.querySelector('.subir').onclick = () => { if (row.previousElementSibling) { box.insertBefore(row, row.previousElementSibling); actualizarTitulosPreguntas(); marcarCambioEstructural(); } };
    row.querySelector('.bajar').onclick = () => { if (row.nextElementSibling) { box.insertBefore(row.nextElementSibling, row); actualizarTitulosPreguntas(); marcarCambioEstructural(); } };
    row.querySelector('.agregar-opcion').onclick = () => { agregarOpcion(row); actualizarTipoVisible(row); };
    box.appendChild(n);
    wzSincronizarNivel(nivelSel);
    wzSincronizarEtapa(etapaSel);
    wzCompararMontar(row.querySelector('.comparar-config'), () => preguntaCards.filter(p => p.tempId !== tempId).map(p => ({ id: p.tempId, texto: etiquetaPregunta(p.tempId).replace(/\*\*/g, '') })));
    preguntaCards.push({ tempId, row, enunciadoInput });
    actualizarTipoVisible(row);
    (datos.opciones || []).forEach(op => agregarOpcion(row, op));
    actualizarTipoVisible(row);
    repoblarTodosLosSelects();
    actualizarTitulosPreguntas();
    const selSiguiente = row.querySelector('.pregunta-siguiente');
    if (datos.siguiente_temp_id) pendientesSiguiente.push({ selector: selSiguiente, tempId: datos.siguiente_temp_id });
    marcarCambioEstructural();
  }

  document.getElementById('agregarPregunta').onclick = () => {
    agregarPregunta();
    const nueva = box.lastElementChild?.querySelector('.accordion-collapse');
    if (nueva) bootstrap.Collapse.getOrCreateInstance(nueva).show();
    box.lastElementChild?.querySelector('[name="pregunta_enunciado[]"]')?.focus();
  };
  inicial.forEach(agregarPregunta);
  // Ahora que todas las preguntas ya existen como <option>, se puede fijar
  // con seguridad cualquier "siguiente pregunta" que apuntara hacia adelante.
  pendientesSiguiente.forEach(p => { p.selector.value = p.tempId; });
  if (inicialPreguntaInicialId) selPreguntaInicial.value = inicialPreguntaInicialId;
  cargandoInicial = false;
})();
</script>
<?php endif; ?>
<?php if($bloqueado):?>
<script>
(function(){
  const fuentes = <?= json_encode(array_map(static fn ($pp, $i) => ['id' => (int) $pp['id'], 'texto' => 'Pregunta ' . ($i + 1) . ': ' . mb_strimwidth(str_replace('**', '', (string) $pp['enunciado']), 0, 70, '…')], $preguntas, array_keys($preguntas)), JSON_UNESCAPED_UNICODE) ?>;
  document.querySelectorAll('.card .comparar-config').forEach(function(box){
    const propia = Number(box.closest('.card').querySelector('[name="pregunta_existente_id[]"]')?.value || 0);
    wzCompararMontar(box, () => fuentes.filter(f => f.id !== propia));
  });
})();
[['.ia-adaptativa-check','.ia-adaptativa-valor'],['.mostrar-cambios-check','.mostrar-cambios-valor'],['.mostrar-acciones-check','.mostrar-acciones-valor'],['.omitir-check','.omitir-valor'],['.narrar-check','.narrar-valor'],['.informativa-check','.informativa-valor'],['.cubierto-check','.cubierto-valor'],['.protegido-check','.protegido-valor']].forEach(function(par){
  document.querySelectorAll(par[0]).forEach(function(check){
    check.addEventListener('change', function(){
      const card=check.closest('.card');
      const hidden=card ? card.querySelector(par[1]) : null;
      if(hidden) hidden.value=check.checked?'1':'0';
    });
  });
});
</script>
<?php endif; ?>
<script src="_autosave.js"></script>
<script>
PfAutosave.iniciar({
  formSelector:'#formQuiz',
  campoBandera:'accion_autosave',
  valorBandera:'1',
  requiereIdExistente:false,
  verificarSesionUrl:'../../backend/session_check.php',
  indicadorSelector:'#wizardAutosaveEstado',
  onGuardadoOk:function(data){
    const id=Number(data.id||0);
    if(!id)return;
    document.querySelector('#formQuiz input[name="id"]').value=String(id);
    ['btnVistaPreviaWizard','btnProbarWizard'].forEach(function(elementoId){
      const enlace=document.getElementById(elementoId);
      if(!enlace)return;
      enlace.href='../../index.php?action=quiz_dinamico&id='+id+'&preview=1';
      enlace.classList.remove('d-none');
    });
    const url=new URL(window.location.href);
    url.searchParams.set('id',String(id));
    history.replaceState({},'',url);
  }
});
</script>
<?php include __DIR__.'/_footer.php'; ?>

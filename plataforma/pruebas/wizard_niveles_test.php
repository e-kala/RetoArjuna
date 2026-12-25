<?php
// Niveles de IA por bloque, etapa terminal, copia completa al personalizar (narración) y tarjeta comparativa sin IA.
require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/backend/wizard_ia.php';
require_once dirname(__DIR__) . '/backend/wizard_recorrido.php';
require_once dirname(__DIR__) . '/backend/wizard_tarjeta.php';

$fallos = 0;
function t(string $n, bool $c): void { global $fallos; $fallos += prueba($n, $c); }
quiz_dinamico_asegurar_esquema($conn);
$conn->begin_transaction();
try {
$correo = 'fixture-niveles-' . bin2hex(random_bytes(4)) . '@example.com';
$nombre = 'FIXTURE niveles ' . bin2hex(random_bytes(3));
$stmt = $conn->prepare('INSERT INTO usuarios_perfil (username_cache, email_cache, es_prueba) VALUES (?, ?, 1)');
$stmt->bind_param('ss', $nombre, $correo); $stmt->execute(); $u = (int) $stmt->insert_id; $stmt->close();
$conn->query("INSERT INTO quiz_dinamico(titulo,estado,ia_activa) VALUES('FIXTURE wizard niveles','borrador',1)"); $q=$conn->insert_id;
$ins=function($e,$extra='') use($conn,$q){ $conn->query("INSERT INTO quiz_dinamico_preguntas(quiz_id,tipo,enunciado,orden) VALUES($q,'texto_libre','".$conn->real_escape_string($e)."',1)"); $id=$conn->insert_id; if($extra)$conn->query("UPDATE quiz_dinamico_preguntas SET $extra WHERE id=$id"); return $id;};
$q3=$ins('Pregunta de cierre', "ia_nivel='bifurcacion'");
$q2=$ins('Piensa en un momento concreto. ¿Qué notas?', "narrar_pregunta=1, narracion_texto='Piensa en un momento concreto. ¿Qué notas?', orientar_pregunta=1, orientacion_texto='Orienta', ayuda='Ayuda original', siguiente_pregunta_id=$q3, ia_nivel='personalizado'");
$q1=$ins('Inicio', "siguiente_pregunta_id=$q2, ia_nivel='bifurcacion'");
$q4=$ins('Enseñanza protegida **larga**', "ia_nivel='protegido', narrar_pregunta=1, narracion_texto='Guion propio [pausa 3s] distinto'");
$conn->query("INSERT INTO quiz_dinamico_sesiones(usuario_id,quiz_id,pregunta_actual_id,estado,es_preview,consentimiento_ia_at,iniciada_at) VALUES($u,$q,$q1,'en_progreso',1,NOW(),NOW())"); $s=$conn->insert_id;
// a) personalizar Q2
$id=wizard_ia_materializar_pregunta($conn,$s,$q,['accion'=>'usar_predefinida','fallback_id'=>$q2,'pregunta'=>'Imagina la reunión del jueves. ¿Qué notas?','ayuda'=>''],[]);
$r=$conn->query("SELECT * FROM quiz_dinamico_preguntas WHERE id=$id")->fetch_assoc();
t('copia personalizada conserva narración', $id!=$q2 && $r['narrar_pregunta']==1 && $r['narracion_texto']===null);
t('copia conserva orientación y ayuda', $r['orientar_pregunta']==1 && $r['orientacion_texto']==='Orienta' && $r['ayuda']==='Ayuda original');
t('copia sigue la ruta (Q3) y nivel', (int)$r['siguiente_pregunta_id']===$q3 && $r['ia_nivel']==='personalizado' && (int)$r['pregunta_origen_id']===$q2);
// b) personalizar el cierre
$id=wizard_ia_materializar_pregunta($conn,$s,$q,['accion'=>'usar_predefinida','fallback_id'=>$q3,'pregunta'=>'Cierre personalizado','ayuda'=>''],[]);
$r=$conn->query("SELECT siguiente_pregunta_id FROM quiz_dinamico_preguntas WHERE id=$id")->fetch_assoc();
t('copia del cierre termina (no repite el cierre)', $r['siguiente_pregunta_id']===null);
// c) literal / sin cambios -> bloque original
t('literal usa el bloque original', wizard_ia_materializar_pregunta($conn,$s,$q,['accion'=>'usar_predefinida','fallback_id'=>$q4,'pregunta'=>'reescrita','literal'=>true],[])===$q4);
t('mismo texto usa el bloque original', wizard_ia_materializar_pregunta($conn,$s,$q,['accion'=>'usar_predefinida','fallback_id'=>$q2,'pregunta'=>'Piensa en un momento concreto. ¿Qué notas?','ayuda'=>''],[])===$q2);
// d) guion propio se respeta
$conn->query("UPDATE quiz_dinamico_preguntas SET ia_nivel='personalizado' WHERE id=$q4");
$id=wizard_ia_materializar_pregunta($conn,$s,$q,['accion'=>'usar_predefinida','fallback_id'=>$q4,'pregunta'=>'Otra redacción'],[]);
t('guion propio del admin se respeta', $conn->query("SELECT narracion_texto FROM quiz_dinamico_preguntas WHERE id=$id")->fetch_row()[0]==='Guion propio [pausa 3s] distinto');
// e) pregunta nueva
$id=wizard_ia_materializar_pregunta($conn,$s,$q,['accion'=>'pregunta_nueva','fallback_id'=>$q2,'pregunta'=>'¿Puedes aclarar?','nivel_actual'=>'conversacion'],[]);
$r=$conn->query("SELECT * FROM quiz_dinamico_preguntas WHERE id=$id")->fetch_assoc();
t('aclaración vuelve a la ruta y hereda voz', (int)$r['siguiente_pregunta_id']===$q2 && $r['narrar_pregunta']==1 && $r['ia_nivel']==='conversacion');
// f) terminal
$conn->query("UPDATE quiz_dinamico_preguntas SET etapa_terminal=1 WHERE id=$q2");
t('etapa terminal cierra la ruta', quiz_dinamico_siguiente_predefinida($conn,$q2,null)===null && quiz_dinamico_siguiente_predefinida($conn,$q1,null)===$q2);
$conn->query("UPDATE quiz_dinamico_preguntas SET etapa_terminal=0 WHERE id=$q2");
// g) obligatorias
$conn->query("UPDATE quiz_dinamico_preguntas SET bloque_protegido=1 WHERE id=$q3");
t('detecta obligatoria por delante', wizard_quedan_obligatorias($conn,$q,$q2) && !wizard_quedan_obligatorias($conn,$q,$q4));
// h) gating de preparar_paso (sin llamar a la API)
$conn->query("UPDATE quiz_dinamico_preguntas SET ia_nivel='protegido' WHERE id=$q1");
$r=wizard_ia_preparar_paso($conn,$s,$u,$q1,null,'hola'); t('bloque protegido no pasa por la IA', $r['estado']==='no_aplica' && $r['fallback_id']===$q2);
$conn->query("UPDATE quiz_dinamico_sesiones SET pregunta_actual_id=$q3 WHERE id=$s");
$r=wizard_ia_preparar_paso($conn,$s,$u,$q3,null,'hola'); t('en el cierre no se inventa pregunta', $r['estado']==='no_aplica' && $r['fallback_id']===null);
$conn->query("UPDATE quiz_dinamico_preguntas SET ia_nivel='personalizado' WHERE id=$q1"); $conn->query("UPDATE quiz_dinamico_preguntas SET ia_nivel='protegido' WHERE id=$q2");
$conn->query("UPDATE quiz_dinamico_sesiones SET pregunta_actual_id=$q1 WHERE id=$s");
$r=wizard_ia_preparar_paso($conn,$s,$u,$q1,null,'hola'); t('personalizado + siguiente protegido = sin IA', $r['estado']==='no_aplica');
t('nivel deducido del interruptor viejo', wizard_ia_nivel(['ia_adaptativa'=>1])==='bifurcacion' && wizard_ia_nivel(['ia_adaptativa'=>0])==='protegido');
// i) tarjeta sin IA
$conn->query("INSERT INTO quiz_dinamico_respuestas(sesion_id,pregunta_id,texto_respuesta) VALUES($s,$q1,'No tengo las capacidades'),($s,$q2,'Soy un ser eterno')");
$cfg=json_decode(wizard_comparar_normalizar(json_encode(['activa'=>1,'campos'=>['Cómo me veo'],'perspectivas'=>[['titulo'=>'Primera','fuentes'=>[(string)$q1]],['titulo'=>'','fuentes'=>[(string)$q2,'999999']]]]),fn($f)=>in_array((int)$f,[$q1,$q2])?(int)$f:null),true);
t('normaliza config (descarta fuentes ajenas, pone título)', count($cfg['perspectivas'])===2 && $cfg['perspectivas'][1]['titulo']==='Perspectiva 2' && $cfg['perspectivas'][1]['fuentes']===[$q2]);
$tj=wizard_tarjeta_armar($conn,['id'=>$s,'ia_activa'=>0,'consentimiento_ia_at'=>null],$cfg);
t('tarjeta sin IA = citas literales', $tj['campos']===['Lo que dijiste'] && $tj['perspectivas'][0]['valores'][0]===['tipo'=>'cita','texto'=>'No tengo las capacidades']);
} catch (Throwable $e) {
    $fallos += prueba('sin excepciones', false, $e->getMessage());
} finally {
    $conn->rollback();
}
return $fallos;

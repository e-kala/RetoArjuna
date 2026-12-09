<?php

/** Programa de promotores y comisiones. No mueve dinero: mantiene el libro
 * contable y el flujo de solicitudes para pagos manuales por SPEI.
 * La red de mercadeo (patrocinios, rangos y niveles 2–3) vive en red_mercadeo.php. */

require_once __DIR__ . '/red_mercadeo.php';
require_once __DIR__ . '/comisiones_planes.php';

function comisiones_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;
    $sql = [
        "CREATE TABLE IF NOT EXISTS comision_config (id TINYINT UNSIGNED NOT NULL PRIMARY KEY, activo TINYINT(1) NOT NULL DEFAULT 1, porcentaje_default DECIMAL(5,2) NOT NULL DEFAULT 10.00, dias_atribucion SMALLINT UNSIGNED NOT NULL DEFAULT 30, dias_retencion SMALLINT UNSIGNED NOT NULL DEFAULT 15, minimo_retiro DECIMAL(10,2) NOT NULL DEFAULT 500.00, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "INSERT IGNORE INTO comision_config (id) VALUES (1)",
        "CREATE TABLE IF NOT EXISTS comision_promotores (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, usuario_id INT UNSIGNED NOT NULL, codigo VARCHAR(40) NOT NULL, estado ENUM('activo','bloqueado') NOT NULL DEFAULT 'activo', titular VARCHAR(180) NULL, banco VARCHAR(120) NULL, clabe_cifrada TEXT NULL, clabe_ultimos4 CHAR(4) NULL, datos_validados_at DATETIME NULL, datos_validados_por INT UNSIGNED NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_comision_promotor_usuario (usuario_id), UNIQUE KEY uq_comision_promotor_codigo (codigo), KEY idx_comision_promotor_estado (estado), CONSTRAINT fk_comision_promotor_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS comision_reglas (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, tipo ENUM('curso','evento','producto','membresia') NOT NULL, item_id INT UNSIGNED NOT NULL, activo TINYINT(1) NOT NULL DEFAULT 1, porcentaje DECIMAL(5,2) NULL, UNIQUE KEY uq_comision_regla_item (tipo,item_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS comisiones (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, promotor_id INT UNSIGNED NOT NULL, comprador_id INT UNSIGNED NOT NULL, pago_id INT UNSIGNED NULL, membresia_suscripcion_id INT UNSIGNED NULL, tipo ENUM('curso','evento','producto','membresia') NOT NULL, item_id INT UNSIGNED NOT NULL, monto_base DECIMAL(10,2) NOT NULL, porcentaje DECIMAL(5,2) NOT NULL, monto_comision DECIMAL(10,2) NOT NULL, estado ENUM('esperando_pago','pendiente','disponible','solicitada','pagada','cancelada') NOT NULL DEFAULT 'esperando_pago', disponible_at DATETIME NULL, retiro_id BIGINT UNSIGNED NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_comisiones_pago (pago_id), UNIQUE KEY uq_comisiones_membresia (membresia_suscripcion_id), KEY idx_comisiones_promotor_estado (promotor_id,estado), CONSTRAINT fk_comisiones_promotor FOREIGN KEY (promotor_id) REFERENCES comision_promotores(id) ON DELETE CASCADE, CONSTRAINT fk_comisiones_comprador FOREIGN KEY (comprador_id) REFERENCES usuarios_perfil(id) ON DELETE CASCADE, CONSTRAINT fk_comisiones_pago FOREIGN KEY (pago_id) REFERENCES pagos(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "ALTER TABLE comisiones ADD COLUMN IF NOT EXISTS membresia_suscripcion_id INT UNSIGNED NULL AFTER pago_id",
        // (El índice único por suscripción ahora es por suscripción+nivel: red_asegurar_esquema.)
        "CREATE TABLE IF NOT EXISTS comision_retiros (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, promotor_id INT UNSIGNED NOT NULL, monto DECIMAL(10,2) NOT NULL, estado ENUM('solicitado','pagado','rechazado') NOT NULL DEFAULT 'solicitado', referencia VARCHAR(190) NULL, comprobante_url VARCHAR(500) NULL, nota TEXT NULL, solicitado_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, procesado_at DATETIME NULL, procesado_por INT UNSIGNED NULL, KEY idx_comision_retiros_estado (estado), KEY idx_comision_retiros_promotor (promotor_id), CONSTRAINT fk_comision_retiro_promotor FOREIGN KEY (promotor_id) REFERENCES comision_promotores(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
    foreach ($sql as $consulta) {
        if (!$conn->query($consulta)) throw new RuntimeException('No se pudo preparar el sistema de comisiones: '.$conn->error);
    }
    // Comisión específica por contenido (2026-12-03): switch + % + vigencia, y
    // la general con su propio switch. Antes, comision_reglas.activo=0 quería
    // decir «este contenido no genera comisión»; ahora `activo` es el switch de
    // la específica y la exclusión vive en `excluir` — migración de una sola
    // vez al crear esa columna, para no cambiar lo ya configurado.
    $teniaExcluir=(bool)$conn->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='comision_reglas' AND COLUMN_NAME='excluir'")->fetch_row();
    foreach ([
        "ALTER TABLE comision_reglas ADD COLUMN IF NOT EXISTS excluir TINYINT(1) NOT NULL DEFAULT 0",
        "ALTER TABLE comision_reglas ADD COLUMN IF NOT EXISTS vigencia_desde DATETIME NULL",
        "ALTER TABLE comision_reglas ADD COLUMN IF NOT EXISTS vigencia_hasta DATETIME NULL",
        "ALTER TABLE comision_reglas ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP",
        "ALTER TABLE comision_config ADD COLUMN IF NOT EXISTS general_activa TINYINT(1) NOT NULL DEFAULT 1",
    ] as $consulta) {
        if (!$conn->query($consulta)) throw new RuntimeException('No se pudo preparar el sistema de comisiones: '.$conn->error);
    }
    if(!$teniaExcluir)$conn->query('UPDATE comision_reglas SET excluir=1 WHERE activo=0');
    $regla=$conn->query("SELECT DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='comisiones' AND CONSTRAINT_NAME='fk_comisiones_pago'")->fetch_assoc();
    if(($regla['DELETE_RULE']??'')!=='SET NULL'){$conn->query('ALTER TABLE comisiones DROP FOREIGN KEY fk_comisiones_pago');$conn->query('ALTER TABLE comisiones ADD CONSTRAINT fk_comisiones_pago FOREIGN KEY (pago_id) REFERENCES pagos(id) ON DELETE SET NULL');}
    $listo = true;
    red_asegurar_esquema($conn);
    planes_asegurar_esquema($conn);
}

function comisiones_config(mysqli $conn): array
{
    comisiones_asegurar_esquema($conn);
    return $conn->query('SELECT * FROM comision_config WHERE id=1')->fetch_assoc();
}

function comisiones_codigo_nuevo(mysqli $conn, int $usuarioId): string
{
    do {
        $codigo = 'ARJ'.strtoupper(substr(hash('sha256', $usuarioId.'|'.microtime(true).'|'.random_bytes(8)), 0, 9));
        $s=$conn->prepare('SELECT 1 FROM comision_promotores WHERE codigo=?');$s->bind_param('s',$codigo);$s->execute();$existe=(bool)$s->get_result()->fetch_row();$s->close();
    } while ($existe);
    return $codigo;
}

function comisiones_obtener_o_crear_promotor(mysqli $conn, int $usuarioId): array
{
    comisiones_asegurar_esquema($conn);
    $s=$conn->prepare('SELECT * FROM comision_promotores WHERE usuario_id=?');$s->bind_param('i',$usuarioId);$s->execute();$fila=$s->get_result()->fetch_assoc();$s->close();
    if ($fila) return $fila;
    // v1.1 (relaciones_v11): el promotor nuevo empieza «invitado» hasta aceptar los términos; con la bandera apagada entra como siempre (activo, términos «legado»).
    $v11=red11_flag($conn,'relaciones_v11')||(function_exists('red3_on')&&red3_on($conn));$estado=$v11?'invitado':'activo'; // v3 (DO01): alta siempre voluntaria
    $terminos=$v11?null:'legado';
    $codigo=comisiones_codigo_nuevo($conn,$usuarioId);$s=$conn->prepare('INSERT INTO comision_promotores(usuario_id,codigo,estado,terminos_version) VALUES(?,?,?,?)');$s->bind_param('isss',$usuarioId,$codigo,$estado,$terminos);$s->execute();$id=$s->insert_id;$s->close();
    $s=$conn->prepare('SELECT * FROM comision_promotores WHERE id=?');$s->bind_param('i',$id);$s->execute();$fila=$s->get_result()->fetch_assoc();$s->close();return $fila;
}

function comisiones_llave(): string
{
    return hash('sha256', 'reto-arjuna-comisiones|'.DB_NAME.'|'.DB_USER.'|'.DB_PASS, true);
}

function comisiones_cifrar(string $valor): string
{
    $iv=random_bytes(12);$tag='';$cifrado=openssl_encrypt($valor,'aes-256-gcm',comisiones_llave(),OPENSSL_RAW_DATA,$iv,$tag);
    if ($cifrado===false) throw new RuntimeException('No se pudieron proteger los datos bancarios.');
    return base64_encode($iv.$tag.$cifrado);
}

function comisiones_descifrar(?string $valor): string
{
    if (!$valor) return '';$bin=base64_decode($valor,true);if($bin===false||strlen($bin)<29)return '';
    return (string)openssl_decrypt(substr($bin,28),'aes-256-gcm',comisiones_llave(),OPENSSL_RAW_DATA,substr($bin,0,12),substr($bin,12,16));
}

function comisiones_firma_referencia(string $codigo, int $vence): string
{
    return hash_hmac('sha256',$codigo.'|'.$vence,comisiones_llave());
}

function comisiones_capturar_referencia(mysqli $conn): void
{
    $codigo=strtoupper(trim((string)($_GET['ref']??'')));if($codigo==='')return;
    comisiones_asegurar_esquema($conn);
    // v1.1 (relaciones_v11): también el enlace de un referente voluntario (promotor «invitado») deja origen, sin comisión.
    $estados=red11_flag($conn,'relaciones_v11')?"'activo','invitado'":"'activo'";
    $s=$conn->prepare("SELECT p.usuario_id,c.dias_atribucion FROM comision_promotores p JOIN comision_config c ON c.id=1 WHERE p.codigo=? AND p.estado IN ($estados) AND c.activo=1");$s->bind_param('s',$codigo);$s->execute();$fila=$s->get_result()->fetch_assoc();$s->close();if(!$fila)return;
    if(is_logged_in()&&(int)$_SESSION['usuario_perfil_id']===(int)$fila['usuario_id'])return;
    $vence=time()+max(1,(int)$fila['dias_atribucion'])*86400;$valor=$codigo.'|'.$vence.'|'.comisiones_firma_referencia($codigo,$vence);
    setcookie('arjuna_ref',$valor,['expires'=>$vence,'path'=>'/','secure'=>!empty($_SERVER['HTTPS']),'httponly'=>true,'samesite'=>'Lax']);$_COOKIE['arjuna_ref']=$valor;
}

/** Código de la cookie de referencia si está vigente y bien firmada. */
function comisiones_ref_cookie_codigo(): ?string
{
    $partes=explode('|',(string)($_COOKIE['arjuna_ref']??''));if(count($partes)!==3)return null;[$codigo,$vence,$firma]=$partes;$vence=(int)$vence;
    if($vence<time()||!hash_equals(comisiones_firma_referencia($codigo,$vence),$firma))return null;
    return $codigo;
}

/**
 * Quién cobra la venta directa: el promotor del enlace (cookie vigente) y, si
 * no hay enlace y está activo «cliente permanente», el patrocinador del
 * comprador en la red (red_mercadeo.php).
 */
function comisiones_promotor_atribuido(mysqli $conn, int $compradorId): ?array
{
    $codigo=comisiones_ref_cookie_codigo();
    if($codigo!==null){$s=$conn->prepare("SELECT p.* FROM comision_promotores p JOIN comision_config c ON c.id=1 WHERE p.codigo=? AND p.estado='activo' AND p.usuario_id<>? AND c.activo=1");$s->bind_param('si',$codigo,$compradorId);$s->execute();$fila=$s->get_result()->fetch_assoc();$s->close();if($fila)return $fila;}
    $cfg=comisiones_config($conn);if(!(int)$cfg['activo']||!(int)($cfg['red_activa']??0)||!(int)($cfg['cliente_permanente']??0))return null;
    $patrocinador=red_patrocinador_id($conn,$compradorId);if(!$patrocinador||$patrocinador===$compradorId)return null;
    $promotor=comisiones_obtener_o_crear_promotor($conn,$patrocinador);return ($promotor['estado']??'')==='activo'?$promotor:null;
}

function comisiones_regla(mysqli $conn, string $tipo, int $itemId): ?array
{
    comisiones_asegurar_esquema($conn);
    $s=$conn->prepare('SELECT * FROM comision_reglas WHERE tipo=? AND item_id=?');$s->bind_param('si',$tipo,$itemId);$s->execute();$r=$s->get_result()->fetch_assoc();$s->close();
    return $r?:null;
}

/** Estado de la específica: 'apagada' | 'programada' | 'vigente' | 'vencida' | 'excluido'. */
function comisiones_regla_estado(?array $r): string
{
    if(!$r)return 'apagada';
    if((int)$r['excluir'])return 'excluido';
    if(!(int)$r['activo'])return 'apagada';
    $ahora=date('Y-m-d H:i:s');
    if(!empty($r['vigencia_desde'])&&$ahora<$r['vigencia_desde'])return 'programada';
    if(!empty($r['vigencia_hasta'])&&$ahora>$r['vigencia_hasta'])return 'vencida';
    return 'vigente';
}

/**
 * % de comisión de un contenido, o null si no genera. Orden:
 * programa apagado → null; «Sin comisión» (excluir) → null; específica
 * activa y dentro de su vigencia → su %; si no, la general (si su switch
 * está activo) → % general; si no → null.
 */
function comisiones_porcentaje(mysqli $conn, string $tipo, int $itemId): ?float
{
    $cfg=comisiones_config($conn);if(!(int)$cfg['activo'])return null;
    if((int)($cfg['motor_planes']??0)){$res=planes_resolver($conn,$tipo,$itemId,$cfg);return $res&&$res['n1']>0?$res['n1']:null;} // motor v1.1: N1 del plan
    $r=comisiones_regla($conn,$tipo,$itemId);$estado=comisiones_regla_estado($r);
    if($estado==='excluido')return null;
    if(comisiones_item_gratuito($conn,$tipo,$itemId))return null; // lo gratuito nunca es elegible
    if($estado==='vigente')return (float)($r['porcentaje']!==null?$r['porcentaje']:$cfg['porcentaje_default']);
    return (int)($cfg['general_activa']??1)?(float)$cfg['porcentaje_default']:null;
}

/** true si el contenido es gratuito (o no existe): nunca genera comisión. */
function comisiones_item_gratuito(mysqli $conn, string $tipo, int $itemId): bool
{
    $sql=['curso'=>'SELECT (gratuito=1 OR precio<=0) g FROM cursos WHERE id=?','evento'=>'SELECT (gratuito=1 OR precio<=0) g FROM eventos WHERE id=?',
          'producto'=>'SELECT (precio<=0) g FROM productos WHERE id=?','membresia'=>'SELECT (precio<=0) g FROM membresias WHERE id=?'][$tipo]??null;
    if(!$sql)return true;
    $s=$conn->prepare($sql);$s->bind_param('i',$itemId);$s->execute();$r=$s->get_result()->fetch_assoc();$s->close();
    return !$r||(int)$r['g']===1;
}

/**
 * Marca o desmarca un contenido como «Sin comisión» (excluido para promotores:
 * se oculta del kit y no paga). Al volver a incluirlo, si la regla no guarda
 * nada más (sin específica ni vigencia), se borra para dejarlo en la general.
 */
function comisiones_set_excluir(mysqli $conn, string $tipo, int $itemId, bool $excluir): void
{
    if(!in_array($tipo,['curso','evento','producto','membresia'],true)||$itemId<=0)return;
    comisiones_asegurar_esquema($conn);$v=$excluir?1:0;
    $s=$conn->prepare('INSERT INTO comision_reglas(tipo,item_id,activo,excluir) VALUES(?,?,0,?) ON DUPLICATE KEY UPDATE excluir=VALUES(excluir)');$s->bind_param('sii',$tipo,$itemId,$v);$s->execute();$s->close();
    if(!$excluir){$s=$conn->prepare('DELETE FROM comision_reglas WHERE tipo=? AND item_id=? AND excluir=0 AND activo=0 AND porcentaje IS NULL AND vigencia_desde IS NULL AND vigencia_hasta IS NULL');$s->bind_param('si',$tipo,$itemId);$s->execute();$s->close();}
}

/**
 * Estado central de un contenido en el Programa de comisiones (tabla de
 * Admin → Comisiones y switch «Elegible» de cada formulario). Devuelve:
 *  estado: 'gratis' | 'excluido' | 'vigente' | 'programada' | 'vencida' | 'general' | 'sin_comision'
 *  pct: % que paga AHORA (null = no paga) — mismo resultado que comisiones_porcentaje()
 *  pct_futuro: % de una específica programada (para mostrar «10% → 15%»)
 *  regla: fila de comision_reglas o null; elegible: bool (no excluido)
 */
function comisiones_estado_item(mysqli $conn, string $tipo, int $itemId, ?array $cfg = null): array
{
    $cfg = $cfg ?? comisiones_config($conn);
    $r = comisiones_regla($conn, $tipo, $itemId);
    $est = comisiones_regla_estado($r);
    $general = (int) ($cfg['general_activa'] ?? 1) ? (float) $cfg['porcentaje_default'] : null;
    $out = ['regla' => $r, 'elegible' => $est !== 'excluido', 'pct' => null, 'pct_futuro' => null];
    if (comisiones_item_gratuito($conn, $tipo, $itemId)) return $out + ['estado' => 'gratis'];
    if ($est === 'excluido') return $out + ['estado' => 'excluido'];
    if ((int) ($cfg['motor_planes'] ?? 0)) {
        // Motor v1.1: lo que paga sale del plan resuelto (producto → específica → categoría → general).
        $res = planes_resolver($conn, $tipo, $itemId, $cfg);
        $out['pct'] = $res ? $res['n1'] : null;
        $out['plan'] = $res;
        if (!$res) return $out + ['estado' => 'sin_comision'];
        return $out + ['estado' => $res['fuente'] === 'especifica' ? 'vigente' : ($res['fuente'] === 'general' ? 'general' : 'plan')];
    }
    $especifica = $r && $r['porcentaje'] !== null ? (float) $r['porcentaje'] : (float) $cfg['porcentaje_default'];
    if ($est === 'vigente') { $out['pct'] = $especifica; return $out + ['estado' => 'vigente']; }
    $out['pct'] = $general;
    if ($est === 'programada') { $out['pct_futuro'] = $especifica; return $out + ['estado' => 'programada']; }
    if ($est === 'vencida') return $out + ['estado' => $general === null ? 'sin_comision' : 'vencida'];
    return $out + ['estado' => $general === null ? 'sin_comision' : 'general'];
}

/**
 * «Quitar» una regla específica: borra % y vigencia, pero NO cambia la
 * elegibilidad (si el contenido estaba excluido, sigue excluido). Si el
 * contenido ya no existe o no queda nada guardado, borra la fila.
 */
function comisiones_regla_quitar(mysqli $conn, int $reglaId): void
{
    $s = $conn->prepare('SELECT * FROM comision_reglas WHERE id=?'); $s->bind_param('i', $reglaId); $s->execute(); $r = $s->get_result()->fetch_assoc(); $s->close();
    if (!$r) return;
    if ((int) $r['excluir'] && comisiones_item_existe($conn, $r['tipo'], (int) $r['item_id'])) {
        $s = $conn->prepare('UPDATE comision_reglas SET activo=0, porcentaje=NULL, vigencia_desde=NULL, vigencia_hasta=NULL WHERE id=?');
    } else {
        $s = $conn->prepare('DELETE FROM comision_reglas WHERE id=?');
    }
    $s->bind_param('i', $reglaId); $s->execute(); $s->close();
}

function comisiones_item_existe(mysqli $conn, string $tipo, int $itemId): bool
{
    $tabla = ['curso' => 'cursos', 'evento' => 'eventos', 'producto' => 'productos', 'membresia' => 'membresias'][$tipo] ?? null;
    if (!$tabla) return false;
    $s = $conn->prepare("SELECT 1 FROM {$tabla} WHERE id=?"); $s->bind_param('i', $itemId); $s->execute(); $ok = (bool) $s->get_result()->fetch_row(); $s->close();
    return $ok;
}

/** Valida los campos com_* (bloque de comisión específica); '' si todo bien. */
function comisiones_regla_validar_post(array $post): string
{
    if(!isset($post['com_especifica']))return '';
    $pct=trim((string)($post['com_pct']??''));
    if($pct===''||!is_numeric($pct)||(float)$pct<0||(float)$pct>100)return 'La comisión específica necesita un porcentaje entre 0 y 100.';
    $d=trim((string)($post['com_desde']??''));$h=trim((string)($post['com_hasta']??''));
    if($d!==''&&$h!==''&&$h<=$d)return 'La vigencia de la comisión específica debe terminar después de empezar.';
    return '';
}

/** Guarda los campos com_* para un contenido (no crea fila si no hay nada que guardar). */
function comisiones_regla_guardar_post(mysqli $conn, string $tipo, int $itemId, array $post): void
{
    if(!in_array($tipo,['curso','evento','producto','membresia'],true)||$itemId<=0||!array_key_exists('com_presente',$post))return;
    // La elegibilidad (excluir) solo cambia si el formulario la trae explícitamente;
    // el panel «Editar regla» ya no la incluye y no debe re-incluir ni excluir nada.
    $previa=comisiones_regla($conn,$tipo,$itemId);
    $activo=isset($post['com_especifica'])?1:0;$excluir=array_key_exists('com_excluir',$post)?1:(int)($previa['excluir']??0);
    $pct=trim((string)($post['com_pct']??''));$pct=$pct===''?null:min(100,max(0,(float)$pct));
    $d=str_replace('T',' ',trim((string)($post['com_desde']??'')))?:null;$h=str_replace('T',' ',trim((string)($post['com_hasta']??'')))?:null;
    if(!$activo&&!$excluir&&!$previa)return;
    $s=$conn->prepare('INSERT INTO comision_reglas(tipo,item_id,activo,excluir,porcentaje,vigencia_desde,vigencia_hasta) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE activo=VALUES(activo),excluir=VALUES(excluir),porcentaje=VALUES(porcentaje),vigencia_desde=VALUES(vigencia_desde),vigencia_hasta=VALUES(vigencia_hasta)');
    $s->bind_param('siiidss',$tipo,$itemId,$activo,$excluir,$pct,$d,$h);$s->execute();$s->close();
}

/** $promotorForzado: al recalcular una compra editada por el admin (no hay cookie de enlace). */
function comisiones_vincular_pago(mysqli $conn, int $pagoId, ?array $promotorForzado = null, string $escenarioForzado = 'edicion_admin'): void
{
    comisiones_asegurar_esquema($conn);
    $s=$conn->prepare("SELECT usuario_id,monto,modo,cupon_id,CASE WHEN curso_id IS NOT NULL THEN 'curso' WHEN evento_id IS NOT NULL THEN 'evento' ELSE 'producto' END tipo,COALESCE(curso_id,evento_id,producto_id) item_id FROM pagos WHERE id=?");$s->bind_param('i',$pagoId);$s->execute();$pago=$s->get_result()->fetch_assoc();$s->close();
    // Becas (monto 0) y pagos de prueba no generan comisión ni volumen.
    if(!$pago||$pago['modo']!=='live'||(float)$pago['monto']<=0)return;
    $cuponId=$pago['cupon_id']!==null?(int)$pago['cupon_id']:null;
    $at=$promotorForzado?['promotor'=>$promotorForzado,'reparto'=>null,'detalle'=>['escenario'=>$escenarioForzado,'vendedor_usuario_id'=>(int)$promotorForzado['usuario_id']]]:comisiones_atribucion($conn,(int)$pago['usuario_id'],$pago['tipo'],(int)$pago['item_id'],$cuponId);
    $promotor=$at['promotor'];if(!$promotor&&!$at['reparto'])return;
    if(comisiones_motor_activo($conn)){comisiones_venta_registrar_v11($conn,'pago_id',$pagoId,(int)$pago['usuario_id'],$pago['tipo'],(int)$pago['item_id'],(float)$pago['monto'],$promotor,$at,'',$cuponId);return;}
    if(!$promotor)return;
    $pct=comisiones_porcentaje($conn,$pago['tipo'],(int)$pago['item_id']);if($pct===null||$pct<=0)return;$comision=round((float)$pago['monto']*$pct/100,2);
    $s=$conn->prepare("INSERT IGNORE INTO comisiones(promotor_id,comprador_id,pago_id,tipo,item_id,monto_base,porcentaje,monto_comision) VALUES(?,?,?,?,?,?,?,?)");$s->bind_param('iiisiddd',$promotor['id'],$pago['usuario_id'],$pagoId,$pago['tipo'],$pago['item_id'],$pago['monto'],$pct,$comision);$s->execute();$s->close();
    red_generar_niveles($conn,'pago_id',$pagoId);
    comisiones_venta_registrar_legado($conn,'pago_id',$pagoId);
}

function comisiones_confirmar_pago(mysqli $conn, int $pagoId): void
{
    comisiones_asegurar_esquema($conn);
    $venta=comisiones_venta_por($conn,'pago_id',$pagoId);if($venta&&$venta['motor']==='v11'){comisiones_venta_confirmar($conn,$venta);return;}
    $cfg=comisiones_config($conn);$dias=max(0,(int)$cfg['dias_retencion']);
    $s=$conn->prepare("UPDATE comisiones SET estado='pendiente',disponible_at=DATE_ADD(NOW(),INTERVAL ? DAY) WHERE pago_id=? AND estado='esperando_pago'");$s->bind_param('ii',$dias,$pagoId);$s->execute();$s->close();
}

function comisiones_confirmar_transaccion(mysqli $conn, string $transaccionId): void
{
    $s=$conn->prepare('SELECT id FROM pagos WHERE transaccion_id=? LIMIT 1');$s->bind_param('s',$transaccionId);$s->execute();$id=(int)($s->get_result()->fetch_assoc()['id']??0);$s->close();if($id)comisiones_confirmar_pago($conn,$id);
}

function comisiones_vincular_membresia(mysqli $conn, int $suscripcionId, float $monto): void
{
    if($monto<=0)return;comisiones_asegurar_esquema($conn);$s=$conn->prepare('SELECT usuario_id,membresia_id,modo,cupon_id FROM membresia_suscripciones WHERE id=?');$s->bind_param('i',$suscripcionId);$s->execute();$sus=$s->get_result()->fetch_assoc();$s->close();if(!$sus||$sus['modo']!=='live')return;
    $cuponId=$sus['cupon_id']!==null?(int)$sus['cupon_id']:null;$at=comisiones_atribucion($conn,(int)$sus['usuario_id'],'membresia',(int)$sus['membresia_id'],$cuponId);$promotor=$at['promotor'];if(!$promotor&&!$at['reparto'])return;
    if(comisiones_motor_activo($conn)){comisiones_venta_registrar_v11($conn,'membresia_suscripcion_id',$suscripcionId,(int)$sus['usuario_id'],'membresia',(int)$sus['membresia_id'],$monto,$promotor,$at,'',$cuponId);return;}
    if(!$promotor)return;
    $pct=comisiones_porcentaje($conn,'membresia',(int)$sus['membresia_id']);if($pct===null||$pct<=0)return;$comision=round($monto*$pct/100,2);$tipo='membresia';$s=$conn->prepare("INSERT IGNORE INTO comisiones(promotor_id,comprador_id,membresia_suscripcion_id,tipo,item_id,monto_base,porcentaje,monto_comision) VALUES(?,?,?,?,?,?,?,?)");$s->bind_param('iiisiddd',$promotor['id'],$sus['usuario_id'],$suscripcionId,$tipo,$sus['membresia_id'],$monto,$pct,$comision);$s->execute();$s->close();
    red_generar_niveles($conn,'membresia_suscripcion_id',$suscripcionId);
    comisiones_venta_registrar_legado($conn,'membresia_suscripcion_id',$suscripcionId);
}

function comisiones_confirmar_membresia(mysqli $conn, int $suscripcionId): void
{
    comisiones_asegurar_esquema($conn);
    $venta=comisiones_venta_por($conn,'membresia_suscripcion_id',$suscripcionId);if($venta&&$venta['motor']==='v11'){comisiones_venta_confirmar($conn,$venta);return;}
    $cfg=comisiones_config($conn);$dias=max(0,(int)$cfg['dias_retencion']);$s=$conn->prepare("UPDATE comisiones SET estado='pendiente',disponible_at=DATE_ADD(NOW(),INTERVAL ? DAY) WHERE membresia_suscripcion_id=? AND estado='esperando_pago'");$s->bind_param('ii',$dias,$suscripcionId);$s->execute();$s->close();
}

function comisiones_cancelar_pago(mysqli $conn, int $pagoId): void
{
    comisiones_asegurar_esquema($conn);
    // Motor v1.1 (o venta registrada con él): reversión total con ajustes, sin perder lo ya pagado.
    $venta=comisiones_venta_por($conn,'pago_id',$pagoId);
    if(($venta&&$venta['motor']==='v11')||comisiones_motor_activo($conn)){comisiones_venta_reversion($conn,'pago_id',$pagoId,1.0,null,'cancelacion:pago:'.$pagoId,'Pago rechazado o acceso revocado',isset($_SESSION['usuario_perfil_id'])?(int)$_SESSION['usuario_perfil_id']:null);return;}
    $s=$conn->prepare("UPDATE comisiones SET estado='cancelada' WHERE pago_id=? AND estado<>'pagada'");$s->bind_param('i',$pagoId);$s->execute();$s->close();
}

function comisiones_cancelar_transaccion(mysqli $conn, string $transaccionId): void
{
    $s=$conn->prepare('SELECT id FROM pagos WHERE transaccion_id=? LIMIT 1');$s->bind_param('s',$transaccionId);$s->execute();$id=(int)($s->get_result()->fetch_assoc()['id']??0);$s->close();if($id)comisiones_cancelar_pago($conn,$id);
}

function comisiones_liberar_vencidas(mysqli $conn, ?int $promotorId=null): void
{
    comisiones_asegurar_esquema($conn);if(function_exists('red3_aplicar_reserva'))red3_aplicar_reserva($conn,$promotorId);if($promotorId){$s=$conn->prepare("UPDATE comisiones SET estado='disponible' WHERE promotor_id=? AND estado='pendiente' AND disponible_at<=NOW()");$s->bind_param('i',$promotorId);$s->execute();$s->close();}else{$conn->query("UPDATE comisiones SET estado='disponible' WHERE estado='pendiente' AND disponible_at<=NOW()");}
}

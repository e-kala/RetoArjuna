<?php
require_once __DIR__ . '/ofertas.php';
require_once __DIR__ . '/hora_local.php';

function landing_item(mysqli $conn, string $tipo, int $id, ?array $usuario): ?array
{
    $cfg = match ($tipo) {
        'curso' => ['tabla'=>'cursos','nombre'=>'titulo','imagen'=>'imagen_portada','fecha'=>null],
        'evento' => ['tabla'=>'eventos','nombre'=>'titulo','imagen'=>'imagen_portada','fecha'=>'fecha_inicio'],
        'producto' => ['tabla'=>'productos','nombre'=>'nombre','imagen'=>'imagen','fecha'=>null],
        default => null,
    };
    if (!$cfg) return null;
    $stmt=$conn->prepare("SELECT * FROM {$cfg['tabla']} WHERE id=? LIMIT 1"); $stmt->bind_param('i',$id); $stmt->execute();
    $item=$stmt->get_result()->fetch_assoc(); $stmt->close(); if(!$item)return null;
    $item['_nombre']=$item[$cfg['nombre']]; $item['_imagen']=$item[$cfg['imagen']]??''; $item['_tipo']=$tipo;
    $item['solo_miembros']=$tipo==='evento'?(int)($item['solo_miembros']??0):0;
    $item['incluido_membresia']=$tipo==='producto'?0:(int)($item['incluido_membresia']??0);
    $item['descuento_miembro_pct']=$tipo==='producto'?null:($item['descuento_miembro_pct']??null);
    $item['gratuito']=$tipo==='producto'?((float)$item['precio']<=0):(int)($item['gratuito']??0);
    $item['ya_tiene_acceso']=false;
    if($usuario){
        $uid=(int)$usuario['id'];
        if($tipo==='curso'){$s=$conn->prepare("SELECT 1 FROM curso_inscripciones WHERE usuario_id=? AND curso_id=? LIMIT 1");$s->bind_param('ii',$uid,$id);}
        elseif($tipo==='evento'){$s=$conn->prepare("SELECT 1 FROM evento_inscripciones WHERE usuario_id=? AND evento_id=? AND estado<>'cancelado' LIMIT 1");$s->bind_param('ii',$uid,$id);}
        else{$s=$conn->prepare("SELECT 1 FROM pagos WHERE usuario_id=? AND producto_id=? AND estado='confirmado' LIMIT 1");$s->bind_param('ii',$uid,$id);}
        $s->execute();$item['ya_tiene_acceso']=(bool)$s->get_result()->fetch_assoc();$s->close();
    }
    if($tipo==='evento' && !empty($item['cupo_maximo'])){
        $s=$conn->prepare("SELECT COUNT(*) n FROM evento_inscripciones WHERE evento_id=? AND estado<>'cancelado'");$s->bind_param('i',$id);$s->execute();$item['_inscritos']=(int)$s->get_result()->fetch_assoc()['n'];$s->close();
    }
    return $item;
}

function landing_bloque_visible(array $b, array $item, array $oferta, ?array $usuario): bool
{
    $ahora=time();
    if(!empty($b['desde']) && ($t=strtotime($b['desde'])) && $ahora<$t)return false;
    if(!empty($b['hasta']) && ($t=strtotime($b['hasta'])) && $ahora>$t)return false;
    $cond=$b['condicion']??'siempre'; $esMiembro=$usuario?usuario_tiene_membresia_activa((int)$usuario['id']):false;
    $inicio=!empty($item['fecha_inicio'])?strtotime($item['fecha_inicio']):null; $fin=!empty($item['fecha_fin'])?strtotime($item['fecha_fin']):$inicio;
    $hayCupo=empty($item['cupo_maximo'])||(($item['_inscritos']??0)<(int)$item['cupo_maximo']);
    return match($cond){
        'promocion'=>$oferta['oferta_modalidad']==='promocion', 'preventa'=>$oferta['oferta_modalidad']==='preventa',
        'antes_evento'=>$inicio&&$ahora<$inicio, 'durante_evento'=>$inicio&&$ahora>=$inicio&&$ahora<=($fin?:$inicio),
        'despues_evento'=>$fin&&$ahora>$fin, 'con_cupo'=>$hayCupo, 'sin_cupo'=>!$hayCupo,
        'miembros'=>$esMiembro, 'sin_compra'=>empty($item['ya_tiene_acceso']), default=>true,
    };
}

function landing_html_avanzado(string $html): string
{
    $html=preg_replace('~<script\b[^>]*>.*?</script\s*>~is','',$html);
    $html=preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i','',$html);
    $html=preg_replace('/\s(?:href|src)\s*=\s*(["\'])\s*(?:javascript|file):.*?\1/i','',$html);
    return (string)$html;
}

function landing_contenido_rico(string $contenido): string
{
    if (!preg_match('/<\w+\b/', $contenido)) return nl2br(htmlspecialchars($contenido));
    return landing_html_avanzado($contenido);
}

function landing_items_rico(string $contenido): array
{
    if (!preg_match('/<\w+\b/', $contenido)) {
        return array_map('htmlspecialchars', array_filter(array_map('trim', preg_split('/\R/u', $contenido))));
    }
    $limpio=landing_html_avanzado($contenido); $dom=new DOMDocument(); libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?><div id="pf-items">'.$limpio.'</div>',LIBXML_HTML_NOIMPLIED|LIBXML_HTML_NODEFDTD);libxml_clear_errors();
    $raiz=$dom->getElementById('pf-items'); $items=[];
    if($raiz)foreach($raiz->childNodes as $nodo){$html=trim((string)$dom->saveHTML($nodo));if(trim(strip_tags($html))!=='')$items[]=$html;}
    return $items ?: [$limpio];
}

function landing_cta(array $item, array $oferta): array
{
    $tipo=$item['_tipo']; $id=(int)$item['id']; $slug=urlencode((string)$item['slug']);
    if($oferta['estado']==='acceso')return ['Acceder al contenido',"?action={$tipo}&slug={$slug}&ver=1"];
    if($oferta['estado']==='exclusivo_bloqueado')return ['Conocer la membresía','?action=membresia'];
    $param=$tipo.'_id'; $url="backend/pagos/checkout.php?{$param}={$id}";
    $texto=match($oferta['cta']){'inscribir_gratis'=>'Inscribirme gratis','accesar_membresia'=>'Acceder con mi membresía',default=>($tipo==='evento'?'Apartar lugar':'Comprar ahora')};
    return [$texto,$url];
}

function landing_secundaria_activa(mysqli $conn,array $landing,array $item,array $oferta): bool
{
    if(trim((string)($landing['contenido_secundario']??''))==='')return false;
    $cond=$landing['secundario_condicion']??'ninguna';$ahora=time();
    if($cond==='fecha')return !empty($landing['secundario_fecha'])&&$ahora>=strtotime($landing['secundario_fecha']);
    if($cond==='inicio_evento')return !empty($item['fecha_inicio'])&&$ahora>=strtotime($item['fecha_inicio']);
    if($cond==='fin_evento')return !empty($item['fecha_fin'])&&$ahora>=strtotime($item['fecha_fin']);
    if(in_array($cond,['inicio_promocion','fin_promocion'],true)){
        $col=oferta_columna_tipo((string)$landing['item_tipo']);$id=(int)$landing['item_id'];
        $s=$conn->prepare("SELECT fecha_inicio,fecha_fin FROM promociones WHERE {$col}=? ORDER BY created_at DESC LIMIT 1");$s->bind_param('i',$id);$s->execute();$p=$s->get_result()->fetch_assoc();$s->close();
        if(!$p)return false;return $ahora>=strtotime($p[$cond==='inicio_promocion'?'fecha_inicio':'fecha_fin']);
    }
    return false;
}

function landing_render_modulos_gratuitos(mysqli $conn,array $item): string
{
    $tipo=(string)($item['_tipo']??'');
    if(!in_array($tipo,['curso','evento'],true)||empty($item['id']))return '';
    $columna=$tipo==='curso'?'curso_id':'evento_id';$id=(int)$item['id'];
    $s=$conn->prepare("SELECT id,titulo FROM lecciones WHERE {$columna}=? AND vista_previa=1 AND estado_publicacion='publicado' ORDER BY orden,id");
    $s->bind_param('i',$id);$s->execute();$resultado=$s->get_result();$modulos=[];
    while($fila=$resultado->fetch_assoc())$modulos[]=$fila;
    $s->close();
    if(!$modulos){
        $usuario=current_user();
        return $usuario&&($usuario['rol']??'')==='admin'?'<div class="landing-modulos-gratuitos-vacio"><strong>Vista para administración:</strong> este contenido todavía no tiene módulos gratuitos publicados. Marca una lección como “Vista previa gratuita (demo)” para mostrarla aquí.</div>':'';
    }
    $html='<section class="landing-modulos-gratuitos"><div class="landing-modulos-gratuitos-encabezado"><span class="landing-modulos-gratuitos-etiqueta">Acceso gratuito</span><h2>Prueba este contenido gratis</h2><p>Puedes comenzar ahora, incluso sin iniciar sesión.</p></div><div class="landing-modulos-gratuitos-grid">';
    foreach($modulos as $indice=>$modulo){
        $url=BASE_URL.'/index.php?action=leccion&id='.(int)$modulo['id'];
        $html.='<article class="landing-modulo-gratuito"><span class="landing-modulo-gratuito-numero">Módulo '.($indice+1).'</span><h3>'.htmlspecialchars((string)$modulo['titulo'],ENT_QUOTES,'UTF-8').'</h3><a class="landing-modulo-gratuito-enlace" href="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'">Abrir módulo gratuito →</a></article>';
    }
    return $html.'</div></section>';
}

function landing_variable_hora(array $item,string $campo,?string $campoFin=null): string
{
    if(empty($item[$campo]))return '';
    $fin=$campoFin&&!empty($item[$campoFin])?(string)$item[$campoFin]:null;
    if(($item['tipo']??'')==='presencial'){
        $texto=date('H:i',strtotime((string)$item[$campo]));
        if($fin&&date('Y-m-d',strtotime($fin))===date('Y-m-d',strtotime((string)$item[$campo])))$texto.=' – '.date('H:i',strtotime($fin));
        return htmlspecialchars($texto,ENT_QUOTES,'UTF-8');
    }
    return pf_hora_local((string)$item[$campo],'hora',$fin);
}

function landing_reemplazar_variables(mysqli $conn,string $html,array $item,array $oferta,string $ctaTexto,string $ctaUrl): string
{
    $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
    $precioRegular='$'.number_format((float)$oferta['precio_regular'],2).' MXN';
    $precioActual=$oferta['precio_final']>0?'$'.number_format((float)$oferta['precio_final'],2).' MXN':'Gratis';
    $precio=$oferta['precio_final']<$oferta['precio_regular']?'<del>'.$precioRegular.'</del> <strong>'.$precioActual.'</strong>':'<strong>'.$precioActual.'</strong>';
    $cupos='Sin límite';if(!empty($item['cupo_maximo']))$cupos=(string)max(0,(int)$item['cupo_maximo']-(int)($item['_inscritos']??0));
    $map=[
        '[titulo]'=>$e($item['_nombre']??''),'[descripcion]'=>landing_contenido_rico((string)($item['descripcion']??'')),
        '[imagen_portada]'=>$e($item['_imagen']??''),'[precio]'=>$precio,'[precio_regular]'=>$precioRegular,'[precio_actual]'=>$precioActual,
        '[oferta]'=>$e($oferta['oferta_nombre']??''),'[badge_oferta]'=>$e($oferta['badge']??''),
        // Eventos en línea: en la hora local de quien visita (backend/hora_local.php).
        '[fecha_inicio]'=>!empty($item['fecha_inicio'])?(($item['tipo']??'')==='presencial'?$e(date('d/m/Y H:i',strtotime($item['fecha_inicio']))):pf_hora_local((string)$item['fecha_inicio'])):'',
        '[fecha_fin]'=>!empty($item['fecha_fin'])?(($item['tipo']??'')==='presencial'?$e(date('d/m/Y H:i',strtotime($item['fecha_fin']))):pf_hora_local((string)$item['fecha_fin'])):'',
        // Solo la hora (también convertida a la zona de quien visita); [horario] = inicio – fin si es el mismo día.
        '[hora_inicio]'=>landing_variable_hora($item,'fecha_inicio'),'[hora_fin]'=>landing_variable_hora($item,'fecha_fin'),'[horario]'=>landing_variable_hora($item,'fecha_inicio','fecha_fin'),
        '[cupos]'=>$e($cupos),'[cta_url]'=>$e($ctaUrl),'[boton_compra]'=>'<a class="landing-cta" href="'.$e($ctaUrl).'">'.$e($ctaTexto).' →</a>',
        '[modulos_gratuitos]'=>landing_render_modulos_gratuitos($conn,$item),
    ];
    return strtr($html,$map);
}

function landing_render_dinamica(mysqli $conn, array $landing): string
{
    $usuario=current_user(); $item=landing_item($conn,(string)$landing['item_tipo'],(int)$landing['item_id'],$usuario);
    if(!$item)return '<div class="container py-5"><div class="alert alert-warning">El contenido asociado ya no está disponible.</div></div>';
    $oferta=resolver_oferta($conn,(string)$landing['item_tipo'],$item,$usuario,null);
    $bloques=json_decode((string)$landing['contenido_json'],true)?:[]; [$ctaTexto,$ctaUrl]=landing_cta($item,$oferta);
    $esLienzo=(int)($landing['editor_version']??1)>=2&&trim((string)($landing['contenido_html']??''))!=='';
    ob_start(); ?>
    <style>
    .pf-landing-dinamica{--landing-bg:#fffaf0;--landing-text:#171717;--landing-accent:#d59b22;width:100%;max-width:100%;min-width:0;background:var(--landing-bg);color:var(--landing-text)}.pf-landing-dinamica .landing-seccion,.pf-landing-dinamica .landing-editor-seccion{max-width:100%;padding:clamp(3rem,7vw,6rem) max(1rem,calc((100vw - 1180px)/2));}.pf-landing-dinamica .landing-ancho-limitado>*{max-width:1100px;margin-left:auto;margin-right:auto}.pf-landing-dinamica .landing-ancho-completo>*{max-width:1100px;margin-left:auto;margin-right:auto}.pf-landing-dinamica .landing-sobre-imagen{display:grid;margin:1.5rem auto}.pf-landing-dinamica .landing-sobre-imagen>img{grid-area:1/1;align-self:stretch;width:100%;min-height:100%;object-fit:cover;filter:brightness(calc(1 - var(--velo,.35)))}.pf-landing-dinamica .landing-sobre-imagen>.landing-sobre-imagen-texto{grid-area:1/1;z-index:1;margin:clamp(.25rem,2vw,1.25rem);align-self:center;justify-self:center;text-align:center;max-width:min(1100px,100%);padding:clamp(1rem,4vw,3rem);color:inherit}.pf-landing-dinamica .landing-sobre-imagen[data-pos^="top"]>.landing-sobre-imagen-texto{align-self:start}.pf-landing-dinamica .landing-sobre-imagen[data-pos^="bottom"]>.landing-sobre-imagen-texto{align-self:end}.pf-landing-dinamica .landing-sobre-imagen[data-pos$="start"]>.landing-sobre-imagen-texto{justify-self:start;text-align:left}.pf-landing-dinamica .landing-sobre-imagen[data-pos$="end"]>.landing-sobre-imagen-texto{justify-self:end;text-align:right}.pf-landing-dinamica .landing-sobre-imagen-texto :is(h1,h2,h3,h4,h5,h6,p,li){color:inherit;text-shadow:0 2px 12px rgba(0,0,0,.45)}.pf-landing-dinamica .landing-sobre-imagen-texto.con-caja{background:rgba(0,0,0,.5);border-radius:14px;margin:clamp(.5rem,3vw,2rem)}.pf-landing-dinamica .landing-sobre-imagen-texto :is(h1,h2,h3,h4,p){margin:.2em 0}.pf-landing-dinamica .landing-seccion:nth-child(even){background:rgba(0,0,0,.035)}.pf-landing-dinamica .landing-contenedor{width:min(1100px,100%);max-width:100%;margin:auto}.pf-landing-dinamica h1{font-size:clamp(2.2rem,7vw,5rem);line-height:1.02}.pf-landing-dinamica h2{font-size:clamp(1.7rem,4vw,3rem)}.pf-landing-dinamica h1,.pf-landing-dinamica h2,.pf-landing-dinamica h3,.pf-landing-dinamica h4,.pf-landing-dinamica h5,.pf-landing-dinamica h6,.pf-landing-dinamica p{max-width:100%;overflow-wrap:anywhere}.pf-landing-dinamica p,.pf-landing-dinamica .landing-texto{font-size:1.08rem;line-height:1.75}.pf-landing-dinamica .landing-kicker,.pf-landing-dinamica .landing-badge{display:inline-flex;padding:.45rem .8rem;border-radius:99px;background:var(--landing-accent);color:#111;font-weight:700}.pf-landing-dinamica .landing-hero-imagen,.pf-landing-dinamica .landing-imagen{display:block;width:100%;max-height:620px;object-fit:cover;border-radius:1.25rem;margin-top:2rem}.pf-landing-lienzo .landing-imagen{width:auto}.pf-landing-dinamica .landing-lista,.pf-landing-dinamica .landing-grid-tarjetas{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:1rem}.pf-landing-dinamica .landing-tarjeta{padding:1.25rem;border:1px solid rgba(0,0,0,.12);border-radius:1rem;background:rgba(255,255,255,.7)}.pf-landing-dinamica .landing-precio{display:flex;align-items:center;gap:1rem;flex-wrap:wrap}.pf-landing-dinamica .landing-precio strong{font-size:clamp(2rem,5vw,3.5rem)}.pf-landing-dinamica .landing-cta{display:inline-flex;margin-top:1rem;padding:1rem 1.4rem;border-radius:.75rem;background:var(--landing-accent);color:#111;text-decoration:none;font-weight:800}.pf-landing-dinamica .landing-contador{font-size:clamp(1.5rem,4vw,2.5rem);font-weight:800;font-variant-numeric:tabular-nums}.pf-landing-dinamica details{padding:1rem;border:1px solid rgba(0,0,0,.15);border-radius:.75rem}.pf-landing-dinamica details summary{cursor:pointer;font-weight:700}.pf-landing-dinamica{container-type:inline-size}.pf-landing-dinamica img.landing-img-borde{display:block;width:100cqw!important;max-width:none!important;height:auto;margin-left:calc(50% - 50cqw)!important;margin-right:calc(50% - 50cqw)!important;border-radius:0!important}.pf-landing-dinamica img{max-width:100%}.pf-landing-dinamica [class*="grid"],.pf-landing-dinamica .landing-columnas{min-width:0;max-width:100%}.pf-landing-dinamica [class*="grid"]>*,.pf-landing-dinamica .landing-columnas>*{min-width:0;max-width:100%}.pf-landing-dinamica .landing-columnas{display:grid}.pf-landing-dinamica .landing-columna{min-width:0}.pf-landing-dinamica .landing-tabla-wrap{max-width:100%;overflow-x:auto}.pf-landing-dinamica .landing-tabla{width:100%;border-collapse:collapse;background:#fff;color:#171717}.pf-landing-dinamica .landing-tabla th,.pf-landing-dinamica .landing-tabla td{padding:.75rem;border:1px solid rgba(0,0,0,.25);text-align:left}.pf-landing-dinamica .landing-temporizador-flotante{position:fixed;left:50%;bottom:18px;z-index:1040;width:min(720px,calc(100% - 24px));max-width:calc(100vw - 36px);transform:translateX(-50%);padding:.9rem 1.2rem;border-radius:.8rem;box-shadow:0 8px 30px rgba(0,0,0,.25);text-align:center}.pf-landing-dinamica .landing-temporizador-flotante[data-posicion="top"]{top:90px;bottom:auto}.pf-landing-dinamica .landing-temporizador-cuenta{margin-left:.7rem;font-weight:800;font-variant-numeric:tabular-nums}@media(max-width:700px){.pf-landing-dinamica .landing-columnas{grid-template-columns:1fr!important}.pf-landing-dinamica .landing-temporizador-texto,.pf-landing-dinamica .landing-temporizador-cuenta{display:block;margin:0}}@media(max-width:700px){.pf-landing-dinamica .landing-temporizador-flotante[data-expandir="1"]:hover,.pf-landing-dinamica .landing-temporizador-flotante[data-expandir="1"]:focus-within{width:56px!important;height:56px!important;min-height:0!important;padding:8px!important}.pf-landing-dinamica .landing-temporizador-flotante[data-expandir="1"] .landing-temporizador-texto,.pf-landing-dinamica .landing-temporizador-flotante[data-expandir="1"] .landing-temporizador-cuenta{max-width:0!important;margin:0!important;opacity:0!important}}
    .pf-landing-dinamica .landing-temporizador-flotante[data-posicion="bottom-right"]{left:auto;right:18px;transform:none;width:min(380px,calc(100% - 36px))}.pf-landing-dinamica .landing-temporizador-flotante[data-posicion="bottom-left"]{left:18px;right:auto;transform:none;width:min(380px,calc(100% - 36px))}.pf-landing-dinamica .landing-temporizador-flotante[data-forma="pill"]{border-radius:999px}.pf-landing-dinamica .landing-temporizador-flotante[data-forma="square"]{border-radius:0}.pf-landing-dinamica .landing-temporizador-flotante[data-forma="circle"]{width:240px;height:240px;border-radius:50%;display:flex;flex-direction:column;align-items:center;justify-content:center}.pf-landing-dinamica .landing-temporizador-imagen{display:inline-block;width:56px;height:56px;margin-right:.7rem;object-fit:cover;border-radius:.6rem;vertical-align:middle}.pf-landing-dinamica .landing-temporizador-icono{margin-right:.5rem}.pf-landing-dinamica .landing-temporizador-flotante[data-expandir="1"]{display:flex;align-items:center;justify-content:center;width:76px;height:76px;padding:8px;overflow:hidden;cursor:pointer;transition:width .25s ease,height .25s ease,border-radius .25s ease}.pf-landing-dinamica .landing-temporizador-flotante[data-expandir="1"] .landing-temporizador-texto,.pf-landing-dinamica .landing-temporizador-flotante[data-expandir="1"] .landing-temporizador-cuenta{max-width:0;margin:0;opacity:0;overflow:hidden;white-space:nowrap;transition:max-width .25s ease,opacity .2s ease,margin .25s ease}.pf-landing-dinamica .landing-temporizador-flotante[data-expandir="1"] .landing-temporizador-imagen{width:56px;height:56px;margin:0;flex:0 0 auto}.pf-landing-dinamica .landing-temporizador-flotante[data-expandir="1"] .landing-temporizador-icono{margin:0;font-size:1.7rem}.pf-landing-dinamica .landing-temporizador-flotante[data-expandir="1"]:hover,.pf-landing-dinamica .landing-temporizador-flotante[data-expandir="1"]:focus-within{width:min(520px,calc(100% - 36px));height:auto;min-height:76px;padding:.9rem 1.2rem}.pf-landing-dinamica .landing-temporizador-flotante[data-expandir="1"]:hover .landing-temporizador-texto,.pf-landing-dinamica .landing-temporizador-flotante[data-expandir="1"]:hover .landing-temporizador-cuenta,.pf-landing-dinamica .landing-temporizador-flotante[data-expandir="1"]:focus-within .landing-temporizador-texto,.pf-landing-dinamica .landing-temporizador-flotante[data-expandir="1"]:focus-within .landing-temporizador-cuenta{max-width:320px;opacity:1;margin-left:.7rem}.pf-landing-dinamica .landing-temporizador-flotante[data-expandir="1"]:hover .landing-temporizador-imagen,.pf-landing-dinamica .landing-temporizador-flotante[data-expandir="1"]:focus-within .landing-temporizador-imagen{margin-right:.4rem}.pf-landing-dinamica .landing-temporizador-flotante[data-expandir="1"][data-forma="circle"]:hover,.pf-landing-dinamica .landing-temporizador-flotante[data-expandir="1"][data-forma="circle"]:focus-within{width:280px;height:280px;flex-direction:column}.pf-landing-dinamica .landing-temporizador-flotante[data-expandir="1"][data-forma="circle"]:hover .landing-temporizador-texto,.pf-landing-dinamica .landing-temporizador-flotante[data-expandir="1"][data-forma="circle"]:hover .landing-temporizador-cuenta{margin:.35rem 0 0;white-space:normal}
    .pf-landing-dinamica .landing-temporizador-enlace{color:inherit;text-decoration:none;display:contents}.pf-landing-dinamica .landing-temporizador-flotante{--tz-acento:currentColor}.pf-landing-dinamica .landing-temporizador-flotante:not([data-forma="circle"]) .landing-temporizador-texto{display:inline-block}@media(min-width:701px){.pf-landing-dinamica .landing-temporizador-flotante:not([data-estilo="barra"]):not([data-forma="circle"]):not([data-expandir="1"]){width:max-content;max-width:min(720px,calc(100vw - 36px))}}.pf-landing-dinamica .landing-temporizador-flotante[data-tamano="chico"]{font-size:.85rem}.pf-landing-dinamica .landing-temporizador-flotante[data-tamano="grande"]{font-size:1.15rem}.pf-landing-dinamica .landing-temporizador-flotante .landing-temporizador-cuenta{display:flex;flex-wrap:wrap;justify-content:center;align-items:baseline;gap:.15rem .6rem;margin:.35rem 0 0}.pf-landing-dinamica .landing-temporizador-flotante .landing-temporizador-cuenta:empty{display:none}.pf-landing-dinamica .landing-temporizador-flotante .tz-u{display:inline-flex;align-items:baseline;gap:.2rem;white-space:nowrap}.pf-landing-dinamica .landing-temporizador-flotante .tz-u b{font-weight:800;font-size:1.25em;font-variant-numeric:tabular-nums;color:var(--tz-acento)}.pf-landing-dinamica .landing-temporizador-flotante .tz-u i{font-style:normal;font-size:.75em;opacity:.8}.pf-landing-dinamica .landing-temporizador-flotante .tz-sep{display:none}.pf-landing-dinamica .landing-temporizador-flotante .landing-cta{display:inline-block;margin:.45rem .3rem;padding:.5rem 1.1rem;font-size:.95em}.pf-landing-dinamica .landing-temporizador-flotante>p{margin:0}.pf-landing-dinamica .landing-temporizador-flotante>.landing-cta{display:table;margin:.45rem auto}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="bloques"] .landing-temporizador-cuenta{gap:.45rem;align-items:stretch;margin-top:.6rem}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="bloques"] .tz-u{flex-direction:column;align-items:center;justify-content:center;min-width:3.3em;padding:.45em .5em;border-radius:.6em;background:color-mix(in srgb,currentColor 14%,transparent);gap:.15em}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="bloques"] .tz-u b{font-size:1.6em;line-height:1}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="bloques"] .tz-u i{font-size:.62em;text-transform:uppercase;letter-spacing:.07em}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="reloj"] .landing-temporizador-cuenta{gap:.35rem;align-items:flex-start;margin-top:.5rem}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="reloj"] .tz-u{flex-direction:column;align-items:center;gap:.25em;min-width:2.4em}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="reloj"] .tz-u b{font-size:2em;line-height:1}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="reloj"] .tz-u i{font-size:.6em;text-transform:uppercase;letter-spacing:.1em}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="reloj"] .tz-sep{display:inline;font-size:1.7em;line-height:1;font-weight:700;opacity:.45}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="minimal"]{box-shadow:0 4px 18px rgba(0,0,0,.12);border:1px solid color-mix(in srgb,currentColor 18%,transparent)}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="minimal"] .landing-temporizador-texto{font-weight:600;font-size:.88em;opacity:.85}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="minimal"] .landing-temporizador-icono{display:none}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="minimal"] .tz-u b{font-size:1.1em}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="barra"]{display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:.35rem 1.1rem;padding:.6rem 1rem}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="barra"] .landing-temporizador-texto{display:inline}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="barra"] .landing-temporizador-icono{margin:0}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="barra"] .landing-temporizador-cuenta{margin:0}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="barra"] .landing-cta{margin:0}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="barra"] .landing-temporizador-enlace{display:contents}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="barra"]{left:0!important;right:0!important;bottom:0!important;width:auto!important;max-width:none;transform:none!important;border-radius:0!important}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="barra"][data-posicion="top"]{bottom:auto!important}@media(max-width:700px){.pf-landing-dinamica .landing-temporizador-flotante{font-size:.8rem;padding:.55rem .8rem!important;box-shadow:0 4px 16px rgba(0,0,0,.22)}.pf-landing-dinamica .landing-temporizador-flotante[data-tamano="grande"]{font-size:.92rem}.pf-landing-dinamica .landing-temporizador-flotante[data-tamano="chico"]{font-size:.72rem}.pf-landing-dinamica .landing-temporizador-flotante .landing-temporizador-imagen{width:36px;height:36px;margin-right:.45rem}.pf-landing-dinamica .landing-temporizador-flotante .landing-cta{padding:.35rem .8rem;margin-top:.4rem}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="bloques"] .tz-u{min-width:2.9em;padding:.35em .4em}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="reloj"] .tz-u b{font-size:1.6em}.pf-landing-dinamica .landing-temporizador-flotante[data-estilo="barra"]{gap:.25rem .7rem;padding:.45rem .7rem!important}}
    .pf-landing-dinamica .landing-tarjeta-sombra{border-color:transparent;box-shadow:0 8px 24px rgba(0,0,0,.14)}.pf-landing-dinamica .landing-tarjeta-plana{border-color:transparent}
    .pf-landing-dinamica .landing-modulos-gratuitos{width:min(1100px,100%);max-width:100%;margin:2rem auto;padding:clamp(1.25rem,4vw,2.25rem);border:1px solid color-mix(in srgb,currentColor 18%,transparent);border-radius:1.25rem;background:color-mix(in srgb,var(--landing-bg) 82%,transparent);color:inherit}.pf-landing-dinamica .landing-modulos-gratuitos-encabezado h2{margin:.65rem 0 .35rem;font-size:clamp(1.65rem,4vw,2.65rem)}.pf-landing-dinamica .landing-modulos-gratuitos-encabezado p{margin:0 0 1.25rem}.pf-landing-dinamica .landing-modulos-gratuitos-etiqueta{display:inline-flex;padding:.35rem .7rem;border-radius:999px;background:var(--landing-accent);color:#111;font-weight:800;font-size:.82rem}.pf-landing-dinamica .landing-modulos-gratuitos-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(240px,100%),1fr));gap:1rem}.pf-landing-dinamica .landing-modulo-gratuito{min-width:0;padding:1.15rem;border:1px solid color-mix(in srgb,currentColor 16%,transparent);border-radius:1rem;background:color-mix(in srgb,var(--landing-bg) 92%,currentColor 8%);color:inherit}.pf-landing-dinamica .landing-modulo-gratuito-numero{display:block;margin-bottom:.45rem;font-size:.78rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase;opacity:.72}.pf-landing-dinamica .landing-modulo-gratuito h3{margin:0 0 1rem;font-size:1.12rem}.pf-landing-dinamica .landing-modulo-gratuito-enlace{display:inline-flex;color:inherit;font-weight:800;text-decoration:underline;text-underline-offset:.2em}.pf-landing-dinamica .landing-modulos-gratuitos-vacio{width:min(1100px,100%);margin:1rem auto;padding:1rem;border:1px dashed currentColor;border-radius:.75rem;opacity:.8}
    .pf-landing-lienzo .landing-editor-seccion{border:0!important}.pf-landing-lienzo .landing-ancho-limitado :is(.landing-grid-tarjetas,.landing-columnas,.landing-tabla-wrap),.pf-landing-lienzo .landing-editor-seccion>:is(.landing-grid-tarjetas,.landing-columnas,.landing-tabla-wrap){width:min(1100px,100%);max-width:100%;margin-left:auto;margin-right:auto}.pf-landing-dinamica .landing-ancho-completo>:is(figure,p,h1,h2,h3):has(>img){max-width:none}.pf-landing-lienzo .landing-ancho-completo>img,.pf-landing-lienzo .landing-ancho-completo>:is(figure,h1,h2,h3,p)>img{display:block;width:100cqw!important;max-width:none!important;height:auto;margin-left:calc(50% - 50cqw)!important;margin-right:calc(50% - 50cqw)!important;border-radius:0}
    /* Una sección puede ocupar todo el viewport sin que sus composiciones internas
       pierdan el eje. Los pares imagen + texto se tratan como una sola pieza de
       diseño centrada; solo una imagen directa de la sección conserva el sangrado
       completo elegido en el editor. */
    .pf-landing-lienzo .landing-editor-seccion .landing-grid-tarjetas[data-columnas="2"]:has(>.landing-tarjeta img){width:min(1100px,100%);max-width:100%;margin-left:auto;margin-right:auto;grid-template-columns:minmax(0,.92fr) minmax(0,1.08fr)!important;align-items:center;gap:clamp(1.5rem,4vw,3.5rem)!important}.pf-landing-lienzo .landing-grid-tarjetas[data-columnas="2"]:has(>.landing-tarjeta img)>.landing-tarjeta{min-width:0;align-self:center}.pf-landing-lienzo .landing-grid-tarjetas[data-columnas="2"]:has(>.landing-tarjeta img)>.landing-tarjeta:has(img){display:grid;place-items:center}.pf-landing-lienzo .landing-grid-tarjetas[data-columnas="2"]:has(>.landing-tarjeta img)>.landing-tarjeta img{display:block;max-width:100%;height:auto!important;margin-left:auto!important;margin-right:auto!important}
    @media(max-width:700px){.pf-landing-dinamica .landing-grid-tarjetas{grid-template-columns:1fr!important}.pf-landing-lienzo .landing-editor-seccion .landing-grid-tarjetas[data-columnas="2"]:has(>.landing-tarjeta img){grid-template-columns:1fr!important;gap:1.25rem!important}.pf-landing-lienzo .landing-grid-tarjetas[data-columnas="2"]:has(>.landing-tarjeta img)>.landing-tarjeta{width:100%}}
    </style>
    <?php if(trim((string)$landing['css_personalizado'])!==''):?><style><?=str_replace('</style','<\/style',(string)$landing['css_personalizado'])?></style><?php endif;?>
    <main class="pf-landing-dinamica pf-landing-<?= (int)$landing['id'] ?><?=$esLienzo?' pf-landing-lienzo':''?>" data-item-tipo="<?=htmlspecialchars($item['_tipo'])?>">
    <?php if($esLienzo): $lienzo=landing_secundaria_activa($conn,$landing,$item,$oferta)?(string)$landing['contenido_secundario']:(string)$landing['contenido_html']; echo landing_reemplazar_variables($conn,landing_html_avanzado($lienzo),$item,$oferta,$ctaTexto,$ctaUrl); else: foreach($bloques as $i=>$b): if(!landing_bloque_visible($b,$item,$oferta,$usuario))continue; $tipo=$b['tipo']; $titulo=trim((string)($b['titulo']??'')); $contenido=(string)($b['contenido']??''); $imagen=trim((string)($b['imagen']??'')); ?>
      <section class="landing-seccion landing-<?=$tipo?>" data-seccion="<?=$i?>"><div class="landing-contenedor">
      <?php if($tipo==='hero'):?>
        <div class="landing-hero-copy"><?php if(!empty($b['etiqueta'])):?><span class="landing-kicker"><?=htmlspecialchars($b['etiqueta'])?></span><?php endif;?><?php if($titulo):?><h1><?=htmlspecialchars($titulo)?></h1><?php endif;?><?php if($contenido!==''):?><div class="landing-contenido"><?=landing_contenido_rico($contenido)?></div><?php endif;?><?php if($imagen):?><img class="landing-hero-imagen" src="<?=htmlspecialchars($imagen)?>" alt=""><?php endif;?></div>
      <?php elseif($tipo==='imagen'):?><?php if($titulo):?><h2><?=htmlspecialchars($titulo)?></h2><?php endif;?><?php if($imagen):?><img class="landing-imagen" src="<?=htmlspecialchars($imagen)?>" alt="<?=htmlspecialchars($titulo)?>"><?php endif;?><?php if($contenido):?><div class="landing-contenido"><?=landing_contenido_rico($contenido)?></div><?php endif;?>
      <?php elseif(in_array($tipo,['beneficios','faq'],true)):?><?php if($titulo):?><h2><?=htmlspecialchars($titulo)?></h2><?php endif;?><div class="landing-lista"><?php foreach(landing_items_rico($contenido) as $linea):?><article class="landing-tarjeta"><?=$linea?></article><?php endforeach;?></div>
      <?php elseif($tipo==='oferta'):?><?php if($titulo):?><h2><?=htmlspecialchars($titulo)?></h2><?php endif;?><div class="landing-precio"><?php if($oferta['precio_final']<$oferta['precio_regular']):?><del>$<?=number_format((float)$oferta['precio_regular'],2)?> MXN</del><?php endif;?><strong><?=$oferta['precio_final']>0?'$'.number_format((float)$oferta['precio_final'],2).' MXN':'Gratis'?></strong><?php if(!empty($oferta['badge'])):?><span class="landing-badge"><?=htmlspecialchars($oferta['badge'])?></span><?php endif;?></div><?php if($contenido):?><div class="landing-contenido"><?=landing_contenido_rico($contenido)?></div><?php endif;?>
      <?php elseif($tipo==='cta'):?><?php if($titulo):?><h2><?=htmlspecialchars($titulo)?></h2><?php endif;?><?php if($contenido):?><div class="landing-contenido"><?=landing_contenido_rico($contenido)?></div><?php endif;?><a class="landing-cta" href="<?=htmlspecialchars($ctaUrl)?>"><?=htmlspecialchars(trim((string)($b['etiqueta']??''))?:$ctaTexto)?> →</a>
      <?php elseif($tipo==='contador'): $hasta=trim((string)($b['hasta']??''));?><?php if($titulo):?><h2><?=htmlspecialchars($titulo)?></h2><?php endif;?><?php if($hasta):?><div class="landing-contador" data-hasta="<?=htmlspecialchars(date(DATE_ATOM,strtotime($hasta)))?>">Calculando tiempo restante…</div><?php endif;?>
      <?php elseif($tipo==='html'):?><?php if($titulo):?><h2><?=htmlspecialchars($titulo)?></h2><?php endif;?><?=landing_html_avanzado($contenido)?>
      <?php else:?><?php if($titulo):?><h2><?=htmlspecialchars($titulo)?></h2><?php endif;?><div class="landing-texto"><?=landing_contenido_rico($contenido)?></div>
      <?php endif;?></div></section>
    <?php endforeach; endif;?></main>
    <script>(function(){document.querySelectorAll('.landing-contador[data-hasta]').forEach(function(el){var fin=new Date(el.dataset.hasta).getTime();function tick(){var d=fin-Date.now();if(d<=0){el.textContent='La oferta ha terminado';return}var dias=Math.floor(d/86400000),h=Math.floor(d/3600000)%24,m=Math.floor(d/60000)%60,s=Math.floor(d/1000)%60;el.textContent=dias+' días · '+h+' h · '+m+' min · '+s+' s'}tick();setInterval(tick,1000)});function pfTzDisenar(el){var est=el.dataset.estilo||'clasico',movil=window.matchMedia&&window.matchMedia('(max-width:700px)').matches;function css(n,o){if(!n)return;for(var k in o)n.style.setProperty(k,o[k])}function limpiar(n,props){if(!n)return;props.forEach(function(p){n.style.removeProperty(p)})}
var acento=el.style.getPropertyValue('--tz-acento')||'currentColor',texto=el.querySelector('.landing-temporizador-texto'),icono=el.querySelector('.landing-temporizador-icono'),cuenta=el.querySelector('.landing-temporizador-cuenta');
limpiar(el,['display','flex-wrap','align-items','justify-content','gap','box-shadow','border','font-size']);limpiar(texto,['display','font-weight','font-size','opacity']);limpiar(icono,['display','margin']);
var tam={chico:.85,grande:1.15}[el.dataset.tamano]||1;if(movil)tam*=.8;if(tam!==1)el.style.fontSize=tam+'rem';
if(texto&&el.dataset.forma!=='circle')texto.style.display='inline-block';
if(cuenta){cuenta.removeAttribute('style');css(cuenta,{display:cuenta.innerHTML?'flex':'none','flex-wrap':'wrap','justify-content':'center','align-items':'baseline',gap:'.15rem .6rem',margin:'.35rem 0 0'})}
var u=el.querySelectorAll('.tz-u'),b=el.querySelectorAll('.tz-u b'),i=el.querySelectorAll('.tz-u i'),s=el.querySelectorAll('.tz-sep'),cada=function(l,o){[].forEach.call(l,function(n){css(n,o)})};
cada(u,{display:'inline-flex','align-items':'baseline',gap:'.2rem','white-space':'nowrap'});cada(b,{'font-weight':'800','font-size':'1.25em','font-variant-numeric':'tabular-nums',color:acento,'line-height':'1.2'});cada(i,{'font-style':'normal','font-size':'.75em',opacity:'.8'});cada(s,{display:'none'});
if(est==='bloques'){css(cuenta,{gap:'.45rem','align-items':'stretch','margin-top':'.6rem'});cada(u,{'flex-direction':'column','align-items':'center','justify-content':'center','min-width':'3.3em',padding:'.45em .5em','border-radius':'.6em',background:'color-mix(in srgb,currentColor 14%,transparent)',gap:'.15em'});cada(b,{'font-size':'1.6em','line-height':'1'});cada(i,{'font-size':'.62em','text-transform':'uppercase','letter-spacing':'.07em'})}
if(est==='reloj'){css(cuenta,{gap:'.35rem','align-items':'flex-start','margin-top':'.5rem'});cada(u,{'flex-direction':'column','align-items':'center',gap:'.25em','min-width':'2.4em'});cada(b,{'font-size':movil?'1.6em':'2em','line-height':'1'});cada(i,{'font-size':'.6em','text-transform':'uppercase','letter-spacing':'.1em'});cada(s,{display:'inline','font-size':'1.7em','line-height':'1','font-weight':'700',opacity:'.45'})}
if(est==='minimal'){css(el,{'box-shadow':'0 4px 18px rgba(0,0,0,.12)',border:'1px solid color-mix(in srgb,currentColor 18%,transparent)'});css(texto,{'font-weight':'600','font-size':'.88em',opacity:'.85'});css(icono,{display:'none'});cada(b,{'font-size':'1.1em'})}
if(est==='barra'){css(el,{display:'flex','flex-wrap':'wrap','align-items':'center','justify-content':'center',gap:'.35rem 1.1rem'});css(texto,{display:'inline'});css(icono,{margin:'0'});css(cuenta,{margin:'0'})}}function pfTzBarra(el){if((el.dataset.estilo||'')!=='barra')return;var s=el.style;s.left='0';s.right='0';s.width='auto';s.maxWidth='none';s.transform='none';s.borderRadius='0';if(el.dataset.posicion!=='top')s.bottom='0'}document.querySelectorAll('.landing-sobre-imagen').forEach(function(o){[].forEach.call(o.querySelectorAll(':scope>.landing-sobre-imagen-texto'),function(c){var pos=(c.dataset.pos||o.dataset.pos||'center-center').split('-'),v=pos[0],h=pos[1];c.style.alignSelf=v==='top'?'start':(v==='bottom'?'end':'center');c.style.justifySelf=h==='start'?'start':(h==='end'?'end':'center');if(!c.style.textAlign)c.style.textAlign=h==='start'?'left':(h==='end'?'right':'center');if(h!=='center'&&!c.style.maxWidth)c.style.maxWidth='min(60%,560px)'})});function pfTzUnidades(d,conSeg){var u=[[Math.floor(d/86400000),'días'],[Math.floor(d/3600000)%24,'horas'],[Math.floor(d/60000)%60,'min']];if(conSeg)u.push([Math.floor(d/1000)%60,'seg']);if(u[0][0]===0)u.shift();return u.map(function(x,i){return (i?'<span class="tz-sep">:</span>':'')+'<span class="tz-u"><b>'+(i?String(x[0]).padStart(2,'0'):x[0])+'</b><i>'+x[1]+'</i></span>'}).join('')}document.querySelectorAll('.landing-temporizador-flotante').forEach(function(el){if(el.dataset.expandir==='1')el.tabIndex=0;var radio={pill:'999px',square:'0px',circle:'50%'}[el.dataset.forma];if(radio)el.style.borderRadius=radio;var cuenta=el.querySelector('.landing-temporizador-cuenta');if(!cuenta){cuenta=document.createElement('span');cuenta.className='landing-temporizador-cuenta';el.appendChild(cuenta)}el.style.removeProperty('margin-left');el.style.removeProperty('margin-right');if(el.dataset.activo!=='1'||!el.dataset.fecha){cuenta.textContent='';pfTzDisenar(el);pfTzBarra(el);return}var fin=new Date(el.dataset.fecha).getTime();function tick(){var d=fin-Date.now();if(!Number.isFinite(fin)||d<=0){cuenta.textContent='Finalizado';pfTzDisenar(el);return}cuenta.innerHTML=pfTzUnidades(d,el.dataset.segundos!=='0');pfTzDisenar(el)}tick();setInterval(tick,1000)})})();(function(){function apilar(){var movil=window.matchMedia('(max-width:700px)').matches;document.querySelectorAll('.pf-landing-dinamica').forEach(function(raiz){var flotantes=[].slice.call(raiz.querySelectorAll('.landing-temporizador-flotante'));if(!flotantes.length)return;if(!movil){raiz.style.paddingBottom='';flotantes.forEach(function(el){['left','right','bottom','width','height','transform'].forEach(function(p){el.style[p]=''});pfTzBarra(el);pfTzDisenar(el)});return}var y=12;flotantes.forEach(function(el){el.style.left=el.dataset.forma==='circle'?'auto':'12px';el.style.right='12px';el.style.transform='none';el.style.width=el.dataset.forma==='circle'?'56px':'auto';el.style.height=el.dataset.forma==='circle'?'56px':'';el.style.bottom='calc('+y+'px + env(safe-area-inset-bottom,0px))';y+=el.offsetHeight+10});flotantes.forEach(function(el){pfTzBarra(el);pfTzDisenar(el)});raiz.style.paddingBottom=(y+12)+'px'})}apilar();window.addEventListener('resize',apilar);})();</script>
    <?php return (string)ob_get_clean();
}

<?php
require_once __DIR__.'/../../backend/auth.php';
require_once __DIR__.'/../../backend/biblioteca_imagenes.php';
require_role('admin');
header('Content-Type: application/json');
requerir_csrf_json();
biblioteca_imagenes_asegurar_esquema($conn);

try {
    $accion = $_POST['accion'] ?? '';
    if ($accion === 'listar') {
        // Para «Elegir imagen ya subida» del editor (assets/pf_editor.js).
        // url = BASE_URL/ruta, el mismo formato que deja una subida nueva
        // (backend/quill_imagen_subir.php); el correo la completa con el
        // dominio al enviar (email_urls_absolutas en mailer.php).
        $imagenes = array_map(static fn (array $im): array => [
            'url' => BASE_URL . '/' . ltrim($im['ruta'], '/'),
            'titulo' => $im['titulo'] !== '' ? $im['titulo'] : $im['nombre'],
            'alt' => $im['alt_text'],
            'carpeta_id' => $im['carpeta_id'],
            'grupo' => $im['grupo_nombre'],
            'buscar' => mb_strtolower(implode(' ', [$im['nombre'], $im['titulo'], $im['etiquetas'], $im['carpeta_nombre'], $im['grupo_nombre']])),
        ], biblioteca_imagenes_listar($conn));
        echo json_encode(['success' => true, 'imagenes' => $imagenes, 'carpetas' => biblioteca_carpetas_listar($conn)]);
        exit;
    }
    if ($accion === 'crear_carpeta') {
        $nombre = mb_substr(trim($_POST['nombre'] ?? ''), 0, 100);
        if ($nombre === '') throw new RuntimeException('Escribe un nombre para la carpeta.');
        $creador = (int)($_SESSION['usuario_perfil_id'] ?? 0);
        $s=$conn->prepare('INSERT INTO biblioteca_imagen_carpetas(nombre,creado_por) VALUES(?,?) ON DUPLICATE KEY UPDATE nombre=VALUES(nombre)');
        $s->bind_param('si',$nombre,$creador);$s->execute();
        echo json_encode(['success'=>true,'id'=>(int)($s->insert_id ?: $conn->query("SELECT id FROM biblioteca_imagen_carpetas WHERE nombre='".$conn->real_escape_string($nombre)."'")->fetch_row()[0]),'nombre'=>$nombre]);exit;
    }
    if ($accion === 'guardar_imagen') {
        $ruta = trim($_POST['ruta'] ?? '');
        if (!preg_match('~^uploads/(contenido|cursos|eventos|productos|noticias)/([^/]+)$~u', $ruta, $partes)) throw new RuntimeException('La imagen indicada no es válida.');
        $archivoReal=realpath(__DIR__.'/../../'.$ruta);$carpetaReal=realpath(__DIR__.'/../../uploads/'.$partes[1]);
        if (!$archivoReal || !$carpetaReal || !str_starts_with($archivoReal,$carpetaReal.DIRECTORY_SEPARATOR) || !is_file($archivoReal)) throw new RuntimeException('La imagen indicada no es válida.');
        $carpeta=(int)($_POST['carpeta_id']??0);$carpeta=$carpeta>0?$carpeta:null;
        $titulo=mb_substr(trim($_POST['titulo']??''),0,180);$alt=mb_substr(trim($_POST['alt_text']??''),0,255);
        $tags=array_values(array_unique(array_filter(array_map('trim',explode(',',mb_substr($_POST['etiquetas']??'',0,500))))));$etiquetas=implode(', ',array_slice($tags,0,20));
        $s=$conn->prepare('INSERT INTO biblioteca_imagenes(ruta,carpeta_id,titulo,alt_text,etiquetas) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE carpeta_id=VALUES(carpeta_id),titulo=VALUES(titulo),alt_text=VALUES(alt_text),etiquetas=VALUES(etiquetas)');
        $s->bind_param('sisss',$ruta,$carpeta,$titulo,$alt,$etiquetas);$s->execute();
        echo json_encode(['success'=>true]);exit;
    }
    if ($accion === 'eliminar_imagen') {
        $ruta=trim($_POST['ruta']??'');
        if (!preg_match('~^uploads/(contenido|cursos|eventos|productos|noticias)/([^/]+)$~u',$ruta,$partes)) throw new RuntimeException('La imagen indicada no es válida.');
        $archivoReal=realpath(__DIR__.'/../../'.$ruta);$carpetaReal=realpath(__DIR__.'/../../uploads/'.$partes[1]);
        if (!$archivoReal||!$carpetaReal||!str_starts_with($archivoReal,$carpetaReal.DIRECTORY_SEPARATOR)||!is_file($archivoReal)) throw new RuntimeException('La imagen ya no existe o su ruta no es válida.');
        $papelera=__DIR__.'/../../uploads/papelera_imagenes';if(!is_dir($papelera)&&!mkdir($papelera,0755,true))throw new RuntimeException('No se pudo preparar la papelera de imágenes.');
        $proteccion=$papelera.'/.htaccess';if(!is_file($proteccion))@file_put_contents($proteccion,"Require all denied\nDeny from all\n");
        $destino=$papelera.'/'.date('Ymd-His').'-'.bin2hex(random_bytes(4)).'-'.basename($archivoReal);
        if(!rename($archivoReal,$destino))throw new RuntimeException('No se pudo mover la imagen a la papelera.');
        $s=$conn->prepare('DELETE FROM biblioteca_imagenes WHERE ruta=?');$s->bind_param('s',$ruta);$s->execute();$s->close();
        echo json_encode(['success'=>true,'message'=>'Imagen enviada a la papelera.']);exit;
    }
    throw new RuntimeException('Acción no válida.');
} catch (Throwable $e) { http_response_code(422); echo json_encode(['success'=>false,'message'=>$e->getMessage()]); }

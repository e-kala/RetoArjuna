<?php
// Sube la imagen de fondo de una página del instrumento interactivo (solo admin).
// Reutiliza la validación real de imágenes (MIME por finfo, máximo 5 MB) y
// guarda en uploads/leccion_instrumento/ con nombre aleatorio.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/uploads.php';
require_role('admin');
header('Content-Type: application/json');
requerir_csrf_json();

try {
    $ruta = procesar_subida_imagen('imagen', 'leccion_instrumento');
} catch (RuntimeException $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
}
if ($ruta === null) {
    echo json_encode(['success' => false, 'message' => 'No se subió ninguna imagen.']);
    exit;
}
echo json_encode(['success' => true, 'ruta' => $ruta]);

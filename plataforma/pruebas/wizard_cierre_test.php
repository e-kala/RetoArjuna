<?php
require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/backend/quiz_dinamico.php';
require_once dirname(__DIR__) . '/backend/wizard_ia.php';

$fallos = 0;
$fallos += prueba('«paso» solo se reconoce como omisión', wizard_respuesta_es_paso(' Paso. '));
$fallos += prueba('una frase con la palabra no se omite', !wizard_respuesta_es_paso('quiero dar el paso'));
$fallos += prueba('el cierre puede pedir resumen sin preguntas', str_contains(wizard_cierre_pedido(true, false), 'lista vacía') && str_contains(wizard_cierre_pedido(true, false), 'resumen personal'));
$fallos += prueba('el cierre puede apagar el resumen', str_contains(wizard_cierre_pedido(false, false), 'resumen_ejercicio vacío') && !str_contains(wizard_cierre_pedido(false, false), 'Genera de 2 a 4'));

return $fallos;

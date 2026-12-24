<?php
// Corre las pruebas de plataforma/pruebas. Sale con código 1 si alguna falla.
$fallos = 0;
foreach (glob(dirname(__DIR__) . '/plataforma/pruebas/*_test.php') ?: [] as $archivo) {
    echo '— ' . basename($archivo) . "\n";
    $resultado = require $archivo;
    if (!is_int($resultado)) {
        echo "FALLO  $archivo no devolvió un conteo de fallos.\n";
        $fallos++;
    } else {
        $fallos += $resultado;
    }
}
echo $fallos === 0 ? "Todo pasó.\n" : "Fallos: $fallos\n";
exit($fallos === 0 ? 0 : 1);

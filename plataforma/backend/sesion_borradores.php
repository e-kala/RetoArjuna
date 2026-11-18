<?php
// Atributos para <script src=".../session_watch.js">: el id del usuario y una
// huella de la sesión actual (hash, nunca el id de sesión real). Con ellos el
// script guarda lo que el usuario escribe por usuario y, si al volver la
// sesión es otra (se cerró en medio), restaura lo que no se alcanzó a guardar.
// Requiere que auth.php ya esté cargado (current_user()).

if (!function_exists('pf_session_watch_atributos')) {
    function pf_session_watch_atributos(): string
    {
        $usuario = function_exists('current_user') ? current_user() : null;
        if (!$usuario || session_status() !== PHP_SESSION_ACTIVE && session_id() === '') return '';
        $huella = substr(hash('sha256', session_id() . '|pf-borradores'), 0, 16);
        return ' data-usuario="' . (int) $usuario['id'] . '" data-sesion="' . $huella . '"';
    }
}

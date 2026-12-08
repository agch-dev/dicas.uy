<?php

// Un servidor de la API del Takeout para ApiHttpTest (con `php -S`): responde lo que dice el archivo de guion,
// una respuesta por pedido, y anota cada pedido. El guion es JSON: una lista de [estado, cuerpo].
$guion = getenv('GUION');
$respuestas = json_decode((string) file_get_contents($guion), true);
[$estado, $cuerpo] = array_shift($respuestas) ?? [500, ['error' => 'Sin respuestas en el guion.']];
file_put_contents($guion, json_encode($respuestas));
file_put_contents("{$guion}.pedidos", "{$_SERVER['REQUEST_METHOD']} {$_SERVER['REQUEST_URI']}\n", FILE_APPEND);

http_response_code($estado);
header('Content-Type: application/json');
echo json_encode($cuerpo);

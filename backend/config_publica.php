<?php
// Datos NO secretos que necesita el navegador para armar el pago.
require 'config.php';
echo json_encode([
    'pagos_modo'     => pagos_modo(),                          // simulado | culqi
    'culqi_public'   => pagos_modo() === 'culqi' ? env('CULQI_PUBLIC_KEY', '') : '',
    'plin_numero'    => env('PLIN_NUMERO', '927919921'),
    'plin_titular'   => env('PLIN_TITULAR', 'MegaPizza'),
]);

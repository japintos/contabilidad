<?php
/**
 * =========================================================
 * reset.php
 * Endpoint que borra todos los registros de movimiento
 * (ventas, diario, mayor, balance) dejando solo las cabeceras.
 *
 * IMPORTANTE:
 *   - No toca el plan de cuentas (plan_cuentas.csv) ni el glosario.
 *   - Requiere POST + campo 'confirmar' con valor 'SI' como mínimo
 *     guardarraíl ante llamados accidentales.
 *
 * Respuesta:
 *   { "ok": true,  "reiniciados": ["ventas.csv", "diario.csv", ...] }
 *   { "ok": false, "error": "mensaje" }
 * =========================================================
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/funciones.php';

function responder($ok, $extra = []) {
    echo json_encode(array_merge(['ok' => $ok], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        responder(false, ['error' => 'Método no permitido. Use POST.']);
    }

    $confirmar = isset($_POST['confirmar']) ? trim((string)$_POST['confirmar']) : '';
    if (strtoupper($confirmar) !== 'SI') {
        http_response_code(400);
        responder(false, ['error' => 'Confirmación requerida. Debe enviar el campo confirmar=SI.']);
    }

    inicializarArchivos();
    $reiniciados = reiniciarDatos();

    responder(true, ['reiniciados' => $reiniciados]);

} catch (Throwable $e) {
    http_response_code(500);
    responder(false, ['error' => $e->getMessage()]);
}

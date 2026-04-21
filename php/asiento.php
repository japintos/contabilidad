<?php
/**
 * =========================================================
 * asiento.php
 * Endpoint que recibe un asiento libre (POST) con cualquier
 * par de cuentas del Plan de Cuentas y lo registra en el Diario,
 * reprocesando Mayor y Balance.
 *
 * Campos esperados (POST):
 *   - fecha          (YYYY-MM-DD)
 *   - cuenta_debe    (nombre exacto de cuenta del plan)
 *   - cuenta_haber   (nombre exacto de cuenta del plan)
 *   - importe        (numérico > 0)
 *   - concepto       (opcional, descripción)
 *
 * Devuelve JSON:
 *   { "ok": true, "asiento": {...con datos del plan...} }
 *   { "ok": false, "error": "mensaje" }
 * =========================================================
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/funciones.php';

function responder($ok, $extra = []) {
    echo json_encode(array_merge(['ok' => $ok], $extra));
    exit;
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        responder(false, ['error' => 'Método no permitido. Use POST.']);
    }

    $asiento = [
        'fecha'        => $_POST['fecha']        ?? '',
        'cuenta_debe'  => $_POST['cuenta_debe']  ?? '',
        'cuenta_haber' => $_POST['cuenta_haber'] ?? '',
        'importe'      => $_POST['importe']      ?? '',
        'concepto'     => $_POST['concepto']     ?? '',
    ];

    if (!is_numeric($asiento['importe'])) {
        responder(false, ['error' => 'Importe inválido.']);
    }

    $resultado = registrarAsiento($asiento);

    responder(true, ['asiento' => $resultado]);

} catch (InvalidArgumentException $e) {
    http_response_code(400);
    responder(false, ['error' => $e->getMessage()]);
} catch (Throwable $e) {
    http_response_code(500);
    responder(false, ['error' => $e->getMessage()]);
}

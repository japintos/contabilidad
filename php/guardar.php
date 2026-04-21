<?php
/**
 * =========================================================
 * guardar.php
 * Endpoint que recibe el formulario de ventas (POST) y llama
 * al flujo completo: guardarVenta -> generarDiario ->
 * actualizarMayor -> actualizarBalance.
 *
 * Devuelve JSON:
 *   { "ok": true }                         en éxito
 *   { "ok": false, "error": "mensaje" }    en error
 * =========================================================
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/funciones.php';

/**
 * Envía una respuesta JSON y termina la ejecución.
 */
function responder($ok, $extra = []) {
    echo json_encode(array_merge(['ok' => $ok], $extra));
    exit;
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        responder(false, ['error' => 'Método no permitido. Use POST.']);
    }

    // Recogemos y saneamos los campos recibidos
    $fecha      = isset($_POST['fecha'])      ? trim($_POST['fecha'])      : '';
    $cliente    = isset($_POST['cliente'])    ? trim($_POST['cliente'])    : '';
    $producto   = isset($_POST['producto'])   ? trim($_POST['producto'])   : '';
    $importe    = isset($_POST['importe'])    ? trim($_POST['importe'])    : '';
    $formaPago  = isset($_POST['forma_pago']) ? trim($_POST['forma_pago']) : '';

    // Validación en servidor (redundante con la del cliente pero necesaria)
    if ($fecha === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
        responder(false, ['error' => 'Fecha inválida.']);
    }
    if ($cliente === '' || mb_strlen($cliente) < 2) {
        responder(false, ['error' => 'Cliente inválido.']);
    }
    if ($producto === '' || mb_strlen($producto) < 2) {
        responder(false, ['error' => 'Producto/servicio inválido.']);
    }
    if (!is_numeric($importe) || (float)$importe <= 0) {
        responder(false, ['error' => 'Importe inválido.']);
    }
    if (!in_array($formaPago, ['Efectivo', 'Banco', 'Credito'], true)) {
        responder(false, ['error' => 'Forma de pago inválida.']);
    }

    // Evitamos comas o comillas que puedan romper los CSV
    $sanitizar = function ($v) {
        return str_replace(["\r", "\n"], ' ', $v);
    };

    $venta = [
        'fecha'      => $fecha,
        'cliente'    => $sanitizar($cliente),
        'producto'   => $sanitizar($producto),
        'importe'    => (float)$importe,
        'forma_pago' => $formaPago,
    ];

    procesarVenta($venta);

    responder(true);

} catch (Throwable $e) {
    http_response_code(500);
    responder(false, ['error' => $e->getMessage()]);
}

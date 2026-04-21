<?php
/**
 * =========================================================
 * leer.php
 * Devuelve en formato JSON el contenido de los CSV del sistema
 * contable para ser consumido por ver.html / visor.js.
 *
 * Respuesta:
 *   {
 *     "ok": true,
 *     "ventas":  [...],
 *     "diario":  [...],
 *     "mayor":   [...],
 *     "balance": [...],
 *     "plan":    [...]
 *   }
 * =========================================================
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/funciones.php';

try {
    inicializarArchivos();

    echo json_encode([
        'ok'      => true,
        'ventas'  => leerCSV(ARCH_VENTAS),
        'diario'  => leerCSV(ARCH_DIARIO),
        'mayor'   => leerCSV(ARCH_MAYOR),
        'balance' => leerCSV(ARCH_BALANCE),
        'plan'    => leerCSV(ARCH_PLAN),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}

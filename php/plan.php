<?php
/**
 * =========================================================
 * plan.php
 * Devuelve en formato JSON el plan de cuentas completo,
 * extraído del glosario y materializado en plan_cuentas.csv.
 *
 * Respuesta:
 *   {
 *     "ok": true,
 *     "cuentas": [
 *       { "codigo": "1.1.1.1", "cuenta": "Caja", "grupo": "ACTIVO",
 *         "rubro": "Disponibilidades", "naturaleza": "deudora" },
 *       ...
 *     ]
 *   }
 * =========================================================
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/funciones.php';

try {
    inicializarArchivos();

    $plan = leerCSV(ARCH_PLAN);

    echo json_encode([
        'ok'      => true,
        'cuentas' => $plan,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}

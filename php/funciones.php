<?php
/**
 * =========================================================
 * funciones.php
 * Módulo central del backend. Contiene todas las funciones
 * que leen y escriben los archivos CSV del sistema contable.
 *
 * Archivos gestionados (dentro de /data):
 *   - ventas.csv        : registro bruto de ventas.
 *   - diario.csv        : asientos contables (Fecha, Debe, Haber, Concepto).
 *   - mayor.csv         : movimientos por cuenta con saldo.
 *   - balance.csv       : totales y saldo por cuenta.
 *   - plan_cuentas.csv  : plan de cuentas extraído del glosario.
 *
 * Todos los CSV usan separador ',' y comillas dobles para
 * valores con espacios. La primera fila es siempre la cabecera.
 * =========================================================
 */

/* ---------------------------------------------------------
   Configuración de rutas y cabeceras
   --------------------------------------------------------- */

define('DATA_DIR', __DIR__ . '/../data');

define('ARCH_VENTAS',  DATA_DIR . '/ventas.csv');
define('ARCH_DIARIO',  DATA_DIR . '/diario.csv');
define('ARCH_MAYOR',   DATA_DIR . '/mayor.csv');
define('ARCH_BALANCE', DATA_DIR . '/balance.csv');
define('ARCH_PLAN',    DATA_DIR . '/plan_cuentas.csv');

$CABECERAS = [
    ARCH_VENTAS  => ['fecha', 'cliente', 'producto', 'importe', 'forma_pago'],
    ARCH_DIARIO  => ['fecha', 'cuenta_debe', 'importe_debe', 'cuenta_haber', 'importe_haber', 'concepto'],
    ARCH_MAYOR   => ['cuenta', 'fecha', 'debe', 'haber', 'saldo'],
    ARCH_BALANCE => ['cuenta', 'total_debe', 'total_haber', 'saldo'],
];

/* ---------------------------------------------------------
   Utilidades genéricas de CSV
   --------------------------------------------------------- */

/**
 * Asegura que la carpeta /data exista y que cada CSV tenga su cabecera.
 * También migra diario.csv al nuevo esquema si todavía no tiene la
 * columna 'concepto' (versión anterior a la funcionalidad de asiento libre).
 * Debe invocarse al inicio de cualquier operación.
 */
function inicializarArchivos() {
    global $CABECERAS;

    if (!is_dir(DATA_DIR)) {
        mkdir(DATA_DIR, 0777, true);
    }

    foreach ($CABECERAS as $ruta => $cabecera) {
        if (!file_exists($ruta)) {
            $fp = fopen($ruta, 'w');
            if ($fp === false) {
                throw new RuntimeException("No se pudo crear el archivo: $ruta");
            }
            fputcsv($fp, $cabecera);
            fclose($fp);
        }
    }

    migrarDiarioSiCorresponde();
}

/**
 * Migración transparente: si diario.csv fue creado con el esquema viejo
 * (sin columna 'concepto'), se reescribe agregando la columna vacía.
 */
function migrarDiarioSiCorresponde() {
    if (!file_exists(ARCH_DIARIO)) return;

    $fp = fopen(ARCH_DIARIO, 'r');
    if ($fp === false) return;
    $cabeceraActual = fgetcsv($fp);
    if ($cabeceraActual === false) { fclose($fp); return; }

    if (in_array('concepto', $cabeceraActual, true)) {
        fclose($fp);
        return;
    }

    // Releemos todas las filas sobre el esquema antiguo y les agregamos concepto vacío
    $filas = [];
    while (($linea = fgetcsv($fp)) !== false) {
        if (count($linea) === 1 && $linea[0] === null) continue;
        $asoc = @array_combine($cabeceraActual, $linea);
        if ($asoc === false) continue;
        $asoc['concepto'] = '';
        $filas[] = $asoc;
    }
    fclose($fp);

    escribirCSV(ARCH_DIARIO,
        ['fecha', 'cuenta_debe', 'importe_debe', 'cuenta_haber', 'importe_haber', 'concepto'],
        $filas
    );
}

/**
 * Lee un archivo CSV y devuelve un array de arrays asociativos
 * usando la primera línea como nombres de columna.
 */
function leerCSV($ruta) {
    $resultado = [];
    if (!file_exists($ruta)) {
        return $resultado;
    }
    $fp = fopen($ruta, 'r');
    if ($fp === false) {
        return $resultado;
    }
    $cabecera = fgetcsv($fp);
    if ($cabecera === false) {
        fclose($fp);
        return $resultado;
    }
    while (($fila = fgetcsv($fp)) !== false) {
        if (count($fila) === 1 && $fila[0] === null) continue; // línea vacía
        // Tolerante a rows con menos columnas que la cabecera (se rellena con '')
        if (count($fila) < count($cabecera)) {
            $fila = array_pad($fila, count($cabecera), '');
        } elseif (count($fila) > count($cabecera)) {
            $fila = array_slice($fila, 0, count($cabecera));
        }
        $resultado[] = array_combine($cabecera, $fila);
    }
    fclose($fp);
    return $resultado;
}

/**
 * Sobrescribe un archivo CSV a partir de:
 *   - $cabecera: array con los nombres de columna.
 *   - $filas:    array de arrays asociativos (en el orden de la cabecera).
 * Usa bloqueo exclusivo para evitar condiciones de carrera.
 */
function escribirCSV($ruta, array $cabecera, array $filas) {
    $fp = fopen($ruta, 'w');
    if ($fp === false) {
        throw new RuntimeException("No se pudo abrir en escritura: $ruta");
    }
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        throw new RuntimeException("No se pudo bloquear para escritura: $ruta");
    }
    fputcsv($fp, $cabecera);
    foreach ($filas as $fila) {
        $linea = [];
        foreach ($cabecera as $col) {
            $linea[] = isset($fila[$col]) ? $fila[$col] : '';
        }
        fputcsv($fp, $linea);
    }
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
}

/**
 * Añade una línea al final de un CSV (append) con bloqueo exclusivo.
 */
function agregarLineaCSV($ruta, array $fila) {
    $fp = fopen($ruta, 'a');
    if ($fp === false) {
        throw new RuntimeException("No se pudo abrir en modo append: $ruta");
    }
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        throw new RuntimeException("No se pudo bloquear: $ruta");
    }
    fputcsv($fp, $fila);
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
}

/* ---------------------------------------------------------
   Plan de cuentas (extraído del glosario.pdf)
   --------------------------------------------------------- */

/**
 * Carga el plan de cuentas desde plan_cuentas.csv.
 * Devuelve un array indexado por nombre normalizado con las
 * columnas codigo, cuenta, grupo, rubro, naturaleza.
 */
function cargarPlanCuentas() {
    static $cache = null;
    if ($cache !== null) return $cache;

    $filas = leerCSV(ARCH_PLAN);
    $indice = [];
    foreach ($filas as $f) {
        $nombre = isset($f['cuenta']) ? $f['cuenta'] : '';
        if ($nombre === '') continue;
        $clave = normalizarNombre($nombre);
        $indice[$clave] = [
            'codigo'     => $f['codigo']     ?? '',
            'cuenta'     => $nombre,
            'grupo'      => $f['grupo']      ?? '',
            'rubro'      => $f['rubro']      ?? '',
            'naturaleza' => $f['naturaleza'] ?? 'deudora',
        ];
    }
    $cache = $indice;
    return $cache;
}

/**
 * Normaliza un nombre de cuenta para lookup tolerante a mayúsculas,
 * tildes y espacios accidentales.
 */
function normalizarNombre($s) {
    $s = trim((string)$s);
    $s = mb_strtolower($s, 'UTF-8');
    $reemplazos = [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
        'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u',
        'ñ' => 'n', 'Ñ' => 'n',
    ];
    $s = strtr($s, $reemplazos);
    $s = preg_replace('/\s+/u', ' ', $s);
    return $s;
}

/**
 * Busca una cuenta por nombre en el plan. Devuelve el registro
 * (con codigo, grupo, rubro, naturaleza) o null si no existe.
 */
function buscarCuenta($nombre) {
    $plan = cargarPlanCuentas();
    $clave = normalizarNombre($nombre);
    return $plan[$clave] ?? null;
}

/**
 * Determina la naturaleza (deudora / acreedora) de una cuenta
 * consultando el plan de cuentas. Si la cuenta no está en el plan,
 * se asume deudora por defecto (comportamiento conservador).
 */
function naturalezaDeCuenta($nombre) {
    $cuenta = buscarCuenta($nombre);
    if ($cuenta === null) return 'deudora';
    return $cuenta['naturaleza'];
}

/* ---------------------------------------------------------
   Reglas contables (ventas automatizadas)
   --------------------------------------------------------- */

/**
 * Traduce la forma de pago a la cuenta del Debe que corresponde.
 * En este sistema el Haber es siempre "Ventas".
 *
 *   Efectivo -> Caja
 *   Banco    -> Banco
 *   Credito  -> Clientes
 */
function cuentaDesdeFormaPago($formaPago) {
    switch ($formaPago) {
        case 'Efectivo': return 'Caja';
        case 'Banco':    return 'Banco';
        case 'Credito':  return 'Clientes';
        default:
            throw new InvalidArgumentException("Forma de pago no válida: $formaPago");
    }
}

/* ---------------------------------------------------------
   Funciones principales del flujo contable
   --------------------------------------------------------- */

/**
 * Guarda la venta en ventas.csv.
 * $venta = [fecha, cliente, producto, importe, forma_pago]
 */
function guardarVenta(array $venta) {
    agregarLineaCSV(ARCH_VENTAS, [
        $venta['fecha'],
        $venta['cliente'],
        $venta['producto'],
        number_format((float)$venta['importe'], 2, '.', ''),
        $venta['forma_pago'],
    ]);
}

/**
 * Genera el asiento en diario.csv a partir de una venta.
 * Reglas:
 *   - Debe:  cuenta según forma de pago (Caja / Banco / Clientes)
 *   - Haber: Ventas
 */
function generarDiario(array $venta) {
    $cuentaDebe = cuentaDesdeFormaPago($venta['forma_pago']);
    $importe    = number_format((float)$venta['importe'], 2, '.', '');
    $concepto   = 'Venta a ' . $venta['cliente'] . ' - ' . $venta['producto'];

    agregarLineaCSV(ARCH_DIARIO, [
        $venta['fecha'],
        $cuentaDebe,
        $importe,
        'Ventas',
        $importe,
        $concepto,
    ]);
}

/**
 * Registra un asiento contable libre (cualquier par de cuentas del plan)
 * y reprocesa mayor y balance.
 *
 * $asiento = [
 *   'fecha' => 'YYYY-MM-DD',
 *   'cuenta_debe' => 'Nombre cuenta',
 *   'cuenta_haber' => 'Nombre cuenta',
 *   'importe' => float,
 *   'concepto' => 'texto opcional',
 * ]
 *
 * Valida que ambas cuentas existan en el plan y que las cuentas sean distintas.
 * Devuelve un array con los datos efectivamente registrados.
 */
function registrarAsiento(array $asiento) {
    inicializarArchivos();

    $fecha        = trim((string)($asiento['fecha'] ?? ''));
    $cuentaDebe   = trim((string)($asiento['cuenta_debe'] ?? ''));
    $cuentaHaber  = trim((string)($asiento['cuenta_haber'] ?? ''));
    $importe      = (float)($asiento['importe'] ?? 0);
    $concepto     = trim((string)($asiento['concepto'] ?? ''));

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
        throw new InvalidArgumentException('Fecha inválida.');
    }
    if ($importe <= 0) {
        throw new InvalidArgumentException('El importe debe ser mayor a cero.');
    }

    $cDebe  = buscarCuenta($cuentaDebe);
    $cHaber = buscarCuenta($cuentaHaber);
    if ($cDebe === null) {
        throw new InvalidArgumentException("Cuenta del Debe no encontrada en el plan: $cuentaDebe");
    }
    if ($cHaber === null) {
        throw new InvalidArgumentException("Cuenta del Haber no encontrada en el plan: $cuentaHaber");
    }
    if (normalizarNombre($cuentaDebe) === normalizarNombre($cuentaHaber)) {
        throw new InvalidArgumentException('La cuenta del Debe y del Haber no pueden ser la misma.');
    }

    $importeFmt = number_format($importe, 2, '.', '');
    $sanitizar = function ($v) { return str_replace(["\r", "\n"], ' ', $v); };

    agregarLineaCSV(ARCH_DIARIO, [
        $fecha,
        $cDebe['cuenta'],
        $importeFmt,
        $cHaber['cuenta'],
        $importeFmt,
        $sanitizar($concepto),
    ]);

    actualizarMayor();
    actualizarBalance();

    return [
        'fecha'        => $fecha,
        'cuenta_debe'  => $cDebe['cuenta'],
        'cuenta_haber' => $cHaber['cuenta'],
        'importe'      => $importeFmt,
        'concepto'     => $concepto,
        'info_debe'    => $cDebe,
        'info_haber'   => $cHaber,
    ];
}

/**
 * Reconstruye mayor.csv a partir del diario completo.
 *
 * Para cada cuenta:
 *   - Recorre los asientos en orden cronológico (y de aparición).
 *   - Aplica el saldo acumulado según la naturaleza de la cuenta,
 *     consultada dinámicamente en el plan de cuentas:
 *       * Cuenta deudora  (Activo/Gasto):   Saldo = Saldo + Debe - Haber
 *       * Cuenta acreedora (Pasivo/PN/Ingr): Saldo = Saldo + Haber - Debe
 *
 * Se reconstruye completo cada vez para mantener consistencia.
 */
function actualizarMayor() {
    $diario = leerCSV(ARCH_DIARIO);

    // Agrupamos movimientos por cuenta respetando el orden del diario
    $movPorCuenta = [];

    foreach ($diario as $asiento) {
        $fecha         = $asiento['fecha'];
        $cuentaDebe    = $asiento['cuenta_debe'];
        $importeDebe   = (float)$asiento['importe_debe'];
        $cuentaHaber   = $asiento['cuenta_haber'];
        $importeHaber  = (float)$asiento['importe_haber'];

        if (!isset($movPorCuenta[$cuentaDebe]))  $movPorCuenta[$cuentaDebe]  = [];
        if (!isset($movPorCuenta[$cuentaHaber])) $movPorCuenta[$cuentaHaber] = [];

        $movPorCuenta[$cuentaDebe][] = [
            'fecha' => $fecha,
            'debe'  => $importeDebe,
            'haber' => 0.0,
        ];
        $movPorCuenta[$cuentaHaber][] = [
            'fecha' => $fecha,
            'debe'  => 0.0,
            'haber' => $importeHaber,
        ];
    }

    $filas = [];
    ksort($movPorCuenta);

    foreach ($movPorCuenta as $cuenta => $movimientos) {
        usort($movimientos, function ($a, $b) {
            return strcmp($a['fecha'], $b['fecha']);
        });

        $esDeudora = naturalezaDeCuenta($cuenta) === 'deudora';
        $saldo = 0.0;

        foreach ($movimientos as $m) {
            if ($esDeudora) {
                $saldo += $m['debe'] - $m['haber'];
            } else {
                $saldo += $m['haber'] - $m['debe'];
            }

            $filas[] = [
                'cuenta' => $cuenta,
                'fecha'  => $m['fecha'],
                'debe'   => number_format($m['debe'],  2, '.', ''),
                'haber'  => number_format($m['haber'], 2, '.', ''),
                'saldo'  => number_format($saldo,      2, '.', ''),
            ];
        }
    }

    escribirCSV(ARCH_MAYOR,
        ['cuenta', 'fecha', 'debe', 'haber', 'saldo'],
        $filas
    );
}

/**
 * Reconstruye balance.csv a partir del mayor.
 *
 * Por cada cuenta suma sus debes y haberes y calcula el saldo
 * como la diferencia Debe - Haber cuando es deudora, o Haber - Debe
 * cuando es acreedora, para que el saldo siempre se muestre positivo
 * en su naturaleza habitual (y negativo si se invirtió).
 */
function actualizarBalance() {
    $mayor = leerCSV(ARCH_MAYOR);
    $resumen = [];

    foreach ($mayor as $m) {
        $cuenta = $m['cuenta'];
        if (!isset($resumen[$cuenta])) {
            $resumen[$cuenta] = ['debe' => 0.0, 'haber' => 0.0];
        }
        $resumen[$cuenta]['debe']  += (float)$m['debe'];
        $resumen[$cuenta]['haber'] += (float)$m['haber'];
    }

    ksort($resumen);

    $filas = [];
    foreach ($resumen as $cuenta => $tot) {
        $esDeudora = naturalezaDeCuenta($cuenta) === 'deudora';
        $saldo = $esDeudora ? ($tot['debe'] - $tot['haber'])
                            : ($tot['haber'] - $tot['debe']);
        $filas[] = [
            'cuenta'      => $cuenta,
            'total_debe'  => number_format($tot['debe'],  2, '.', ''),
            'total_haber' => number_format($tot['haber'], 2, '.', ''),
            'saldo'       => number_format($saldo,        2, '.', ''),
        ];
    }

    escribirCSV(ARCH_BALANCE,
        ['cuenta', 'total_debe', 'total_haber', 'saldo'],
        $filas
    );
}

/**
 * Borra todos los registros de movimiento (ventas, diario, mayor, balance)
 * dejando solo las cabeceras. NO toca el plan de cuentas ni el glosario.
 * Útil para reiniciar el sistema desde cero.
 *
 * Devuelve el listado de archivos reiniciados.
 */
function reiniciarDatos() {
    global $CABECERAS;

    $archivosMovimiento = [ARCH_VENTAS, ARCH_DIARIO, ARCH_MAYOR, ARCH_BALANCE];
    $reiniciados = [];

    foreach ($archivosMovimiento as $ruta) {
        if (!isset($CABECERAS[$ruta])) continue;
        escribirCSV($ruta, $CABECERAS[$ruta], []);
        $reiniciados[] = basename($ruta);
    }

    return $reiniciados;
}

/**
 * Flujo completo a ejecutar cuando entra una venta:
 *   1. Guarda la venta cruda.
 *   2. Genera el asiento en el diario.
 *   3. Reconstruye el mayor.
 *   4. Reconstruye el balance.
 */
function procesarVenta(array $venta) {
    inicializarArchivos();
    guardarVenta($venta);
    generarDiario($venta);
    actualizarMayor();
    actualizarBalance();
}

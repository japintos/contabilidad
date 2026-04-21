# Contabilidad automatizada (HTML + CSS + JS + PHP)

Aplicación web que automatiza la contabilidad utilizando archivos CSV
como almacenamiento. Ofrece dos flujos complementarios:

1. **Ventas** (flujo simplificado): a partir de un formulario de ventas,
   genera automáticamente el asiento según la forma de pago.
2. **Asiento libre** (flujo general): permite registrar cualquier asiento
   eligiendo cuenta Debe y cuenta Haber desde un **Plan de Cuentas**
   extraído del `glosario.pdf`. El sistema identifica la cuenta,
   determina su naturaleza (deudora / acreedora) y la registra
   correctamente en Diario, Mayor y Balance.

## Estructura del proyecto

```
contabilidad/
├── index.html           Formulario de ingreso de ventas
├── asiento.html         Formulario de asiento libre (cualquier cuenta)
├── ver.html             Visualización de Diario, Mayor, Balance y Plan
├── css/
│   └── estilos.css      Estilos minimalistas
├── js/
│   ├── validacion.js    Validación del formulario de ventas + fetch()
│   ├── asiento.js       Autocompletado del plan + envío del asiento libre
│   └── visor.js         Lectura y renderizado de las tablas
├── php/
│   ├── funciones.php    guardarVenta(), generarDiario(),
│   │                    registrarAsiento(), actualizarMayor(),
│   │                    actualizarBalance(), cargarPlanCuentas(),
│   │                    naturalezaDeCuenta()
│   ├── guardar.php      Endpoint POST que procesa una nueva venta
│   ├── asiento.php      Endpoint POST que registra un asiento libre
│   ├── plan.php         Endpoint GET que devuelve el plan de cuentas
│   └── leer.php         Endpoint GET que devuelve todos los CSV en JSON
├── data/
│   ├── plan_cuentas.csv Plan de Cuentas extraído del glosario
│   ├── glosario.pdf     Glosario original de cuentas
│   ├── ventas.csv       (se genera automáticamente)
│   ├── diario.csv       (se genera automáticamente)
│   ├── mayor.csv        (se genera automáticamente)
│   └── balance.csv      (se genera automáticamente)
└── README.md
```

## Requisitos

- PHP **7.4** o superior (funciona también con PHP 8.x).
- Un navegador moderno.

No requiere base de datos ni dependencias externas.

## Cómo ejecutarlo

### Opción rápida: servidor embebido de PHP

Desde la raíz del proyecto (`contabilidad/`):

```bash
php -S localhost:8000
```

Luego abrir en el navegador:

- Formulario: [http://localhost:8000/index.html](http://localhost:8000/index.html)
- Visualización: [http://localhost:8000/ver.html](http://localhost:8000/ver.html)

### Opción con XAMPP / WAMP / Laragon

Copiar la carpeta `contabilidad/` dentro de `htdocs/` (XAMPP) o su equivalente
y acceder a `http://localhost/contabilidad/index.html`.

> La carpeta `data/` debe tener permisos de escritura para PHP.
> En Windows con XAMPP suele funcionar sin configurar nada.

## Reglas contables aplicadas

### Flujo de Ventas (automatizado)

Cada venta genera un asiento con el Haber fijo en la cuenta **Ventas**
y el Debe según la forma de pago:

| Forma de pago | Cuenta Debe | Cuenta Haber |
|---------------|-------------|--------------|
| Efectivo      | Caja        | Ventas       |
| Banco         | Banco       | Ventas       |
| Crédito       | Clientes    | Ventas       |

### Flujo de Asiento Libre

El formulario `asiento.html` permite elegir **cualquier** cuenta del
Plan de Cuentas (archivo `data/plan_cuentas.csv`, generado a partir del
`glosario.pdf`). Al seleccionar una cuenta, el sistema muestra en vivo
su código, grupo y naturaleza. Al registrar, se valida que ambas cuentas
existan en el plan, que sean distintas y que el importe sea positivo.

### Naturaleza de las cuentas

La naturaleza (deudora / acreedora) **ya no está hardcodeada**: se
obtiene del Plan de Cuentas mediante `naturalezaDeCuenta($nombre)`.

| Grupo       | Código   | Naturaleza |
|-------------|----------|------------|
| ACTIVO      | `1.x.x.x`| deudora    |
| PASIVO      | `2.x.x.x`| acreedora  |
| PATRIMONIO  | `3.x.x.x`| acreedora  |
| RECURSOS    | `5.x.x.x`| acreedora  |
| GASTOS      | `6.x.x.x`| deudora    |
| CIERRE      | `7.x`    | según cuenta |

El **Libro Mayor** se reconstruye completo desde el Diario, agrupando por
cuenta y aplicando la naturaleza correcta para calcular el saldo acumulado.

El **Balance de Sumas y Saldos** se reconstruye desde el Mayor,
consolidando totales de Debe y Haber y el saldo en su naturaleza habitual.

## Flujo interno (resumen)

### Venta

1. El usuario envía el formulario (`index.html`).
2. `js/validacion.js` valida y envía por `fetch()` a `php/guardar.php`.
3. `php/guardar.php` valida y llama a `procesarVenta()`:
   - `guardarVenta()`       → append a `data/ventas.csv`
   - `generarDiario()`      → append a `data/diario.csv`
   - `actualizarMayor()`    → reescribe `data/mayor.csv`
   - `actualizarBalance()`  → reescribe `data/balance.csv`

### Asiento libre

1. El usuario abre `asiento.html`.
2. `js/asiento.js` pide el plan a `php/plan.php` y lo carga en un
   `<datalist>` para autocompletar cuenta Debe y cuenta Haber.
3. Al tipear, se muestran código, grupo y naturaleza identificados.
4. Al enviar, `js/asiento.js` POSTea a `php/asiento.php`, que llama a
   `registrarAsiento()` en `funciones.php`:
   - Valida que ambas cuentas existan en el plan.
   - Agrega la línea al `data/diario.csv`.
   - Reprocesa Mayor y Balance aplicando la naturaleza correcta de
     cada cuenta consultada en el plan.

### Visualización

`ver.html` consulta `php/leer.php`, que devuelve los CSV convertidos a
JSON (Diario, Mayor, Balance, Ventas y Plan de Cuentas), y `js/visor.js`
los muestra en pestañas, incluyendo una pestaña con buscador del plan.

## Notas

- Los archivos CSV se crean automáticamente la primera vez con sus
  cabeceras. `plan_cuentas.csv` viene pre-poblado con las cuentas
  extraídas del glosario.
- `inicializarArchivos()` incluye una migración transparente del
  `diario.csv` para agregar la columna `concepto` si el archivo proviene
  de versiones previas.
- Todas las operaciones de escritura usan `flock()` con bloqueo exclusivo
  para evitar corrupción ante escrituras concurrentes.
- Para reiniciar el sistema basta con borrar los archivos de
  movimiento dentro de `data/` (ventas/diario/mayor/balance); se
  regenerarán vacíos. **No borrar `plan_cuentas.csv`** salvo para
  regenerar el plan.

/* =========================================================
   visor.js
   - Carga los archivos CSV a través de php/leer.php (JSON).
   - Renderiza las tablas de Diario, Mayor, Balance y Ventas.
   - Gestiona el cambio de pestañas.
   ========================================================= */

(function () {
    "use strict";

    /* ---------- Gestión de pestañas ---------- */
    const tabs = document.querySelectorAll(".tab");
    const paneles = document.querySelectorAll(".panel");
    const infoPestaña = document.getElementById("infoPestaña");

    function etiquetaDePestaña(tabEl) {
        return tabEl ? tabEl.textContent.trim() : "";
    }

    function activarPestaña(tabEl) {
        tabs.forEach(function (x) { x.classList.remove("activo"); });
        paneles.forEach(function (p) { p.classList.remove("activo"); });
        tabEl.classList.add("activo");
        document.getElementById(tabEl.dataset.tab).classList.add("activo");
        if (infoPestaña) infoPestaña.textContent = etiquetaDePestaña(tabEl);
    }

    tabs.forEach(function (t) {
        t.addEventListener("click", function () { activarPestaña(t); });
    });

    /* ---------- Toolbar: imprimir y borrar ---------- */

    const btnImprimir     = document.getElementById("btnImprimir");
    const btnImprimirTodo = document.getElementById("btnImprimirTodo");
    const btnBorrar       = document.getElementById("btnBorrar");
    const encabezadoImpr  = document.getElementById("encabezadoImprimir");

    function fechaActual() {
        const d = new Date();
        return d.toLocaleDateString("es-AR") + " " + d.toLocaleTimeString("es-AR");
    }

    function setEncabezado(titulo) {
        if (!encabezadoImpr) return;
        encabezadoImpr.innerHTML =
            '<h1>Contabilidad Automatizada</h1>' +
            '<h2>' + titulo + '</h2>' +
            '<p class="fecha">Emitido: ' + fechaActual() + '</p>';
    }

    function imprimirActual() {
        const tabActivo = document.querySelector(".tab.activo");
        setEncabezado("Reporte: " + etiquetaDePestaña(tabActivo));
        document.body.classList.add("modo-imprimir");
        window.print();
        // Limpieza: el timeout asegura que Chrome ya haya terminado con la preview.
        setTimeout(function () {
            document.body.classList.remove("modo-imprimir");
        }, 250);
    }

    function imprimirTodo() {
        setEncabezado("Reporte completo de libros contables");
        document.body.classList.add("modo-imprimir", "modo-imprimir-todo");
        window.print();
        setTimeout(function () {
            document.body.classList.remove("modo-imprimir", "modo-imprimir-todo");
        }, 250);
    }

    function borrarRegistros() {
        const paso1 = confirm(
            "¿Seguro que querés borrar TODOS los registros?\n\n" +
            "Se eliminarán: ventas, diario, mayor y balance.\n" +
            "NO se borra el plan de cuentas ni el glosario.\n\n" +
            "Esta acción no se puede deshacer."
        );
        if (!paso1) return;

        const paso2 = prompt('Para confirmar, escribí exactamente: BORRAR');
        if ((paso2 || "").trim().toUpperCase() !== "BORRAR") {
            alert("Cancelado. No se borró nada.");
            return;
        }

        const fd = new FormData();
        fd.append("confirmar", "SI");

        fetch("php/reset.php", { method: "POST", body: fd })
            .then(function (r) { return r.json().then(function (b) { return { ok: r.ok, body: b }; }); })
            .then(function (res) {
                if (res.ok && res.body.ok) {
                    alert("Se reiniciaron: " + (res.body.reiniciados || []).join(", ") + ".");
                    location.reload();
                } else {
                    alert("Error: " + (res.body.error || "no se pudo reiniciar."));
                }
            })
            .catch(function (err) {
                alert("Error de conexión: " + err.message);
            });
    }

    if (btnImprimir)     btnImprimir    .addEventListener("click", imprimirActual);
    if (btnImprimirTodo) btnImprimirTodo.addEventListener("click", imprimirTodo);
    if (btnBorrar)       btnBorrar      .addEventListener("click", borrarRegistros);

    /* ---------- Utilidades ---------- */

    /**
     * Formatea un número con 2 decimales y separador de miles.
     * Devuelve cadena vacía si el valor no es numérico o es 0 (salvo que se fuerce).
     */
    function fmt(n, mostrarCero) {
        const v = parseFloat(n);
        if (isNaN(v)) return "";
        if (v === 0 && !mostrarCero) return "";
        return v.toLocaleString("es-AR", {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    /**
     * Construye una tabla HTML genérica a partir de:
     *   - headers: array de { clave, etiqueta, tipo? }  (tipo "num" -> alinea derecha)
     *   - filas: array de objetos
     * destinoId: id del <table>
     */
    function renderTabla(destinoId, headers, filas) {
        const tabla = document.getElementById(destinoId);
        if (!tabla) return;

        let html = "<thead><tr>";
        headers.forEach(function (h) {
            html += '<th class="' + (h.tipo || "") + '">' + h.etiqueta + "</th>";
        });
        html += "</tr></thead><tbody>";

        if (!filas || filas.length === 0) {
            html += '<tr><td colspan="' + headers.length +
                    '" style="text-align:center;color:#6b7280;padding:1rem">Sin datos.</td></tr>';
        } else {
            filas.forEach(function (fila) {
                // Permitimos insertar filas separadoras (por ejemplo, cabecera de cuenta)
                if (fila.__sub) {
                    html += '<tr class="subcuenta"><td colspan="' + headers.length + '">' +
                            fila.__sub + "</td></tr>";
                    return;
                }
                html += "<tr>";
                headers.forEach(function (h) {
                    let v = fila[h.clave];
                    if (h.tipo === "num") {
                        v = fmt(v, h.mostrarCero);
                    } else if (v === undefined || v === null) {
                        v = "";
                    }
                    html += '<td class="' + (h.tipo || "") + '">' + v + "</td>";
                });
                html += "</tr>";
            });
        }
        html += "</tbody>";
        tabla.innerHTML = html;
    }

    /* ---------- Carga de datos ---------- */

    fetch("php/leer.php")
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (!data.ok) {
                console.error("Error al leer datos:", data.error);
                return;
            }

            // Diario
            renderTabla("tablaDiario", [
                { clave: "fecha",         etiqueta: "Fecha" },
                { clave: "cuenta_debe",   etiqueta: "Cuenta Debe" },
                { clave: "importe_debe",  etiqueta: "Importe Debe",  tipo: "num" },
                { clave: "cuenta_haber",  etiqueta: "Cuenta Haber" },
                { clave: "importe_haber", etiqueta: "Importe Haber", tipo: "num" },
                { clave: "concepto",      etiqueta: "Concepto" }
            ], data.diario);

            // Mayor: lo agrupamos visualmente por cuenta
            const filasMayor = [];
            const porCuenta = {};
            (data.mayor || []).forEach(function (m) {
                if (!porCuenta[m.cuenta]) porCuenta[m.cuenta] = [];
                porCuenta[m.cuenta].push(m);
            });
            Object.keys(porCuenta).sort().forEach(function (c) {
                filasMayor.push({ __sub: "Cuenta: " + c });
                porCuenta[c].forEach(function (m) { filasMayor.push(m); });
            });

            renderTabla("tablaMayor", [
                { clave: "fecha", etiqueta: "Fecha" },
                { clave: "debe",  etiqueta: "Debe",  tipo: "num" },
                { clave: "haber", etiqueta: "Haber", tipo: "num" },
                { clave: "saldo", etiqueta: "Saldo", tipo: "num", mostrarCero: true }
            ], filasMayor);

            // Balance
            renderTabla("tablaBalance", [
                { clave: "cuenta",      etiqueta: "Cuenta" },
                { clave: "total_debe",  etiqueta: "Total Debe",  tipo: "num" },
                { clave: "total_haber", etiqueta: "Total Haber", tipo: "num" },
                { clave: "saldo",       etiqueta: "Saldo",       tipo: "num", mostrarCero: true }
            ], data.balance);

            // Ventas
            renderTabla("tablaVentas", [
                { clave: "fecha",      etiqueta: "Fecha" },
                { clave: "cliente",    etiqueta: "Cliente" },
                { clave: "producto",   etiqueta: "Producto / Servicio" },
                { clave: "importe",    etiqueta: "Importe", tipo: "num" },
                { clave: "forma_pago", etiqueta: "Forma de pago" }
            ], data.ventas);

            // Plan de cuentas (con filtro en vivo)
            const plan = data.plan || [];
            const cabecerasPlan = [
                { clave: "codigo",     etiqueta: "Código" },
                { clave: "cuenta",     etiqueta: "Cuenta" },
                { clave: "grupo",      etiqueta: "Grupo" },
                { clave: "rubro",      etiqueta: "Rubro" },
                { clave: "naturaleza", etiqueta: "Naturaleza" }
            ];
            renderTabla("tablaPlan", cabecerasPlan, plan);

            const filtro = document.getElementById("filtroPlan");
            if (filtro) {
                filtro.addEventListener("input", function () {
                    const q = filtro.value.trim().toLowerCase();
                    if (!q) {
                        renderTabla("tablaPlan", cabecerasPlan, plan);
                        return;
                    }
                    const filtradas = plan.filter(function (p) {
                        return Object.values(p).some(function (v) {
                            return (v || "").toString().toLowerCase().indexOf(q) !== -1;
                        });
                    });
                    renderTabla("tablaPlan", cabecerasPlan, filtradas);
                });
            }
        })
        .catch(function (err) {
            console.error("No se pudo conectar con el backend:", err);
        });
})();

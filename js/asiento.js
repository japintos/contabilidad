/* =========================================================
   asiento.js
   - Carga el Plan de Cuentas desde php/plan.php.
   - Alimenta dos <datalist> independientes (Debe y Haber) para
     autocompletar, filtrando por naturaleza opuesta (partida doble
     clásica): si el Debe es deudora, el Haber muestra solo acreedoras
     y viceversa.
   - El filtro se puede desactivar con el checkbox "sinFiltro" para
     los casos deudora-deudora o acreedora-acreedora (ej: compra de
     un bien pagando por banco).
   - Muestra el código, grupo y naturaleza detectados al seleccionar.
   - Valida y envía el asiento a php/asiento.php.
   ========================================================= */

(function () {
    "use strict";

    const form         = document.getElementById("formAsiento");
    const mensaje      = document.getElementById("mensaje");
    const listaDebe    = document.getElementById("listaDebe");
    const listaHaber   = document.getElementById("listaHaber");
    const inputDebe    = document.getElementById("cuenta_debe");
    const inputHaber   = document.getElementById("cuenta_haber");
    const infoDebe     = document.getElementById("infoDebe");
    const infoHaber    = document.getElementById("infoHaber");
    const hintDebe     = document.getElementById("hintDebe");
    const hintHaber    = document.getElementById("hintHaber");
    const sinFiltroCh  = document.getElementById("sinFiltro");
    const resumenPlan  = document.getElementById("resumenPlan");

    document.getElementById("fecha").value = new Date().toISOString().split("T")[0];

    let todasLasCuentas = [];
    let indicePlan = {};

    function normalizar(s) {
        return (s || "").toString().trim().toLowerCase()
            .normalize("NFD").replace(/[\u0300-\u036f]/g, "")
            .replace(/\s+/g, " ");
    }

    function buscarCuenta(nombre) {
        return indicePlan[normalizar(nombre)] || null;
    }

    function naturalezaOpuesta(nat) {
        return nat === "deudora" ? "acreedora" : "deudora";
    }

    /**
     * Rellena un <datalist> con las cuentas dadas.
     */
    function llenarDatalist(datalistEl, cuentas) {
        datalistEl.innerHTML = "";
        cuentas.forEach(function (c) {
            if (!c.cuenta) return;
            const opt = document.createElement("option");
            opt.value = c.cuenta;
            opt.label = (c.codigo ? c.codigo + " — " : "") + (c.grupo || "");
            datalistEl.appendChild(opt);
        });
    }

    /**
     * Aplica el filtrado bidireccional según el estado actual:
     *   - Si hay cuenta válida en Debe y el filtro está activo,
     *     el datalist de Haber muestra solo cuentas de naturaleza opuesta.
     *   - Mismo criterio en sentido inverso.
     *   - Si el filtro está desactivado, ambos datalists muestran todo.
     */
    function aplicarFiltros() {
        const sinFiltro = sinFiltroCh.checked;
        const cDebe  = buscarCuenta(inputDebe.value);
        const cHaber = buscarCuenta(inputHaber.value);

        // Datalist Haber depende de la cuenta elegida en Debe
        if (!sinFiltro && cDebe) {
            const natH = naturalezaOpuesta(cDebe.naturaleza);
            const filtradas = todasLasCuentas.filter(function (c) {
                return c.naturaleza === natH && normalizar(c.cuenta) !== normalizar(cDebe.cuenta);
            });
            llenarDatalist(listaHaber, filtradas);
            hintHaber.textContent =
                "Mostrando solo cuentas " + natH + " (" + filtradas.length +
                ") como contrapartida de una cuenta " + cDebe.naturaleza + ".";
        } else {
            llenarDatalist(listaHaber, todasLasCuentas);
            hintHaber.textContent = sinFiltro
                ? "Filtro desactivado: se muestran todas las cuentas."
                : "";
        }

        // Datalist Debe depende de la cuenta elegida en Haber
        if (!sinFiltro && cHaber) {
            const natD = naturalezaOpuesta(cHaber.naturaleza);
            const filtradas = todasLasCuentas.filter(function (c) {
                return c.naturaleza === natD && normalizar(c.cuenta) !== normalizar(cHaber.cuenta);
            });
            llenarDatalist(listaDebe, filtradas);
            hintDebe.textContent =
                "Mostrando solo cuentas " + natD + " (" + filtradas.length +
                ") como contrapartida de una cuenta " + cHaber.naturaleza + ".";
        } else {
            llenarDatalist(listaDebe, todasLasCuentas);
            hintDebe.textContent = sinFiltro
                ? "Filtro desactivado: se muestran todas las cuentas."
                : "";
        }
    }

    function mostrarInfoCuenta(input, target) {
        const cuenta = buscarCuenta(input.value);
        if (cuenta) {
            const clase = cuenta.naturaleza === "deudora" ? "pill pill-deudora" : "pill pill-acreedora";
            target.innerHTML =
                '<span class="' + clase + '">' + cuenta.naturaleza + '</span> ' +
                '<span class="codigo">' + cuenta.codigo + '</span> · ' +
                '<em>' + cuenta.grupo + '</em>' +
                (cuenta.rubro ? ' / ' + cuenta.rubro : '');
            input.classList.remove("invalido");
        } else if (input.value.trim() === "") {
            target.innerHTML = "";
            input.classList.remove("invalido");
        } else {
            target.innerHTML = '<span class="pill pill-error">No identificada en el glosario</span>';
            input.classList.add("invalido");
        }
    }

    function mostrarMensaje(texto, tipo) {
        mensaje.textContent = texto;
        mensaje.className = "mensaje " + (tipo || "");
    }

    function poblarPlan(cuentas) {
        todasLasCuentas = cuentas.filter(function (c) { return !!c.cuenta; });
        indicePlan = {};
        todasLasCuentas.forEach(function (c) {
            indicePlan[normalizar(c.cuenta)] = c;
        });

        aplicarFiltros();

        // Resumen por grupo (panel informativo)
        const grupos = {};
        todasLasCuentas.forEach(function (c) {
            const g = c.grupo || "SIN GRUPO";
            grupos[g] = (grupos[g] || 0) + 1;
        });
        const partes = Object.keys(grupos).sort().map(function (g) {
            return '<span class="chip"><strong>' + g + '</strong> · ' + grupos[g] + ' cuentas</span>';
        });
        resumenPlan.innerHTML = partes.join(" ") +
            '<p class="subtexto" style="margin-top:.6rem">' +
            'Total: <strong>' + todasLasCuentas.length + '</strong> cuentas cargadas desde <code>data/plan_cuentas.csv</code>.</p>';
    }

    /* ---------- Eventos ---------- */

    function onCambioCuenta(input, info) {
        return function () {
            mostrarInfoCuenta(input, info);
            aplicarFiltros();
        };
    }

    inputDebe .addEventListener("input",  onCambioCuenta(inputDebe,  infoDebe));
    inputDebe .addEventListener("change", onCambioCuenta(inputDebe,  infoDebe));
    inputHaber.addEventListener("input",  onCambioCuenta(inputHaber, infoHaber));
    inputHaber.addEventListener("change", onCambioCuenta(inputHaber, infoHaber));

    sinFiltroCh.addEventListener("change", aplicarFiltros);

    /* ---------- Carga inicial ---------- */

    fetch("php/plan.php")
        .then(function (r) { return r.json(); })
        .then(function (body) {
            if (body.ok) {
                poblarPlan(body.cuentas || []);
                mostrarMensaje("Plan de cuentas cargado (" + (body.cuentas || []).length + " cuentas).", "exito");
                setTimeout(function () { mostrarMensaje("", ""); }, 2500);
            } else {
                mostrarMensaje("No se pudo cargar el plan de cuentas: " + (body.error || ""), "error");
            }
        })
        .catch(function (err) {
            mostrarMensaje("Error al cargar plan: " + err.message, "error");
        });

    /* ---------- Validación y envío ---------- */

    function validar(d) {
        const errores = [];
        if (!d.fecha) errores.push("La fecha es obligatoria.");

        const cD = buscarCuenta(d.cuenta_debe);
        const cH = buscarCuenta(d.cuenta_haber);
        if (!cD) errores.push("Cuenta Debe no identificada en el glosario.");
        if (!cH) errores.push("Cuenta Haber no identificada en el glosario.");
        if (cD && cH && normalizar(d.cuenta_debe) === normalizar(d.cuenta_haber)) {
            errores.push("La cuenta Debe y Haber no pueden ser la misma.");
        }
        if (!sinFiltroCh.checked && cD && cH && cD.naturaleza === cH.naturaleza) {
            errores.push("Debe y Haber son ambas " + cD.naturaleza +
                         ". Si estás seguro, activá la opción 'Permitir contrapartida de igual naturaleza'.");
        }

        const importe = parseFloat(d.importe);
        if (isNaN(importe) || importe <= 0) {
            errores.push("El importe debe ser un número mayor a cero.");
        }
        return errores;
    }

    form.addEventListener("submit", function (e) {
        e.preventDefault();

        const datos = {
            fecha:        document.getElementById("fecha").value,
            cuenta_debe:  inputDebe.value.trim(),
            cuenta_haber: inputHaber.value.trim(),
            importe:      document.getElementById("importe").value,
            concepto:     document.getElementById("concepto").value.trim(),
        };

        const errores = validar(datos);
        if (errores.length > 0) {
            mostrarMensaje(errores.join(" "), "error");
            return;
        }

        datos.cuenta_debe  = buscarCuenta(datos.cuenta_debe ).cuenta;
        datos.cuenta_haber = buscarCuenta(datos.cuenta_haber).cuenta;

        const fd = new FormData();
        Object.keys(datos).forEach(function (k) { fd.append(k, datos[k]); });

        mostrarMensaje("Registrando asiento...", "");

        fetch("php/asiento.php", { method: "POST", body: fd })
            .then(function (r) { return r.json().then(function (b) { return { ok: r.ok, body: b }; }); })
            .then(function (res) {
                if (res.ok && res.body.ok) {
                    const a = res.body.asiento || {};
                    mostrarMensaje(
                        "Asiento registrado: " +
                        (a.info_debe  ? a.info_debe.codigo  + " " : "") + a.cuenta_debe  + " (Debe $" + a.importe + ") · " +
                        (a.info_haber ? a.info_haber.codigo + " " : "") + a.cuenta_haber + " (Haber $" + a.importe + ").",
                        "exito"
                    );
                    form.reset();
                    document.getElementById("fecha").value = new Date().toISOString().split("T")[0];
                    infoDebe.innerHTML = "";
                    infoHaber.innerHTML = "";
                    hintDebe.textContent = "";
                    hintHaber.textContent = "";
                    aplicarFiltros();
                } else {
                    mostrarMensaje("Error: " + (res.body.error || "no se pudo registrar."), "error");
                }
            })
            .catch(function (err) {
                mostrarMensaje("Error de conexión: " + err.message, "error");
            });
    });
})();

/* =========================================================
   validacion.js
   - Valida los datos del formulario de ventas en el navegador.
   - Si pasa la validación, envía los datos al backend PHP
     (php/guardar.php) mediante fetch() con FormData.
   - Muestra mensajes de éxito o error en la zona #mensaje.
   ========================================================= */

(function () {
    "use strict";

    const form = document.getElementById("formVenta");
    const mensaje = document.getElementById("mensaje");

    // Pone por defecto la fecha de hoy en el input date
    const hoy = new Date().toISOString().split("T")[0];
    document.getElementById("fecha").value = hoy;

    /**
     * Valida cada campo del formulario.
     * Devuelve un array de errores (vacío si todo está OK).
     */
    function validar(datos) {
        const errores = [];

        if (!datos.fecha) {
            errores.push("La fecha es obligatoria.");
        }

        if (!datos.cliente || datos.cliente.trim().length < 2) {
            errores.push("El nombre del cliente debe tener al menos 2 caracteres.");
        }

        if (!datos.producto || datos.producto.trim().length < 2) {
            errores.push("El producto o servicio es obligatorio.");
        }

        const importe = parseFloat(datos.importe);
        if (isNaN(importe) || importe <= 0) {
            errores.push("El importe debe ser un número mayor a cero.");
        }

        const formasValidas = ["Efectivo", "Banco", "Credito"];
        if (!formasValidas.includes(datos.forma_pago)) {
            errores.push("Seleccione una forma de pago válida.");
        }

        return errores;
    }

    /**
     * Muestra un mensaje de éxito o de error en la interfaz.
     */
    function mostrarMensaje(texto, tipo) {
        mensaje.textContent = texto;
        mensaje.className = "mensaje " + tipo;
    }

    /**
     * Marca visualmente los campos con error (solo efecto visual).
     */
    function marcarErrores(form) {
        form.querySelectorAll(".campo").forEach(function (c) {
            c.classList.remove("error");
        });
        form.querySelectorAll("input, select").forEach(function (el) {
            if (el.required && !el.value) {
                el.closest(".campo").classList.add("error");
            }
        });
    }

    // Envío del formulario
    form.addEventListener("submit", function (e) {
        e.preventDefault();

        const datos = {
            fecha:      document.getElementById("fecha").value,
            cliente:    document.getElementById("cliente").value.trim(),
            producto:   document.getElementById("producto").value.trim(),
            importe:    document.getElementById("importe").value,
            forma_pago: document.getElementById("forma_pago").value
        };

        const errores = validar(datos);
        if (errores.length > 0) {
            marcarErrores(form);
            mostrarMensaje(errores.join(" "), "error");
            return;
        }

        // Enviamos al backend usando FormData
        const fd = new FormData();
        Object.keys(datos).forEach(function (k) {
            fd.append(k, datos[k]);
        });

        mostrarMensaje("Guardando...", "");

        fetch("php/guardar.php", {
            method: "POST",
            body: fd
        })
        .then(function (resp) {
            // Intentamos parsear JSON incluso si el status no es 2xx
            return resp.json().then(function (body) {
                return { ok: resp.ok, body: body };
            });
        })
        .then(function (res) {
            if (res.ok && res.body.ok) {
                mostrarMensaje(
                    "Venta registrada. Se generó el asiento, se actualizó el Mayor y el Balance.",
                    "exito"
                );
                form.reset();
                document.getElementById("fecha").value = hoy;
            } else {
                mostrarMensaje(
                    "Error: " + (res.body.error || "No se pudo guardar la venta."),
                    "error"
                );
            }
        })
        .catch(function (err) {
            mostrarMensaje("Error de conexión: " + err.message, "error");
        });
    });
})();

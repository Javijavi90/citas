/**
 * AlertifyJS: idioma español + fallback nativo si el script no cargó (404, CSP, etc.).
 * Cargar después de alertify.min.js (CDN o local).
 */
(function () {
    function installShim() {
        if (typeof window.alertify !== 'undefined') {
            return;
        }
        window.alertify = {
            alert: function (a, b, c) {
                var title = 'AgendlyApp';
                var message = '';
                var onok = null;
                if (arguments.length === 1) {
                    message = String(a);
                } else if (arguments.length === 2) {
                    if (typeof b === 'function') {
                        message = String(a);
                        onok = b;
                    } else {
                        title = String(a);
                        message = String(b);
                    }
                } else {
                    title = String(a);
                    message = String(b);
                    onok = c;
                }
                window.alert(title && message ? title + '\n\n' + message : (message || title));
                if (typeof onok === 'function') {
                    onok();
                }
            },
            confirm: function (message, onok, oncancel) {
                if (window.confirm(String(message))) {
                    if (typeof onok === 'function') {
                        onok();
                    }
                } else {
                    if (typeof oncancel === 'function') {
                        oncancel();
                    }
                }
            },
            success: function (msg) {
                window.alert(String(msg));
            },
            error: function (msg) {
                window.alert(String(msg));
            },
            warning: function (msg) {
                window.alert(String(msg));
            }
        };
    }

    installShim();

    if (!window.alertify.defaults) {
        return;
    }

    window.alertify.defaults.glossary.title = 'AgendlyApp';
    window.alertify.defaults.glossary.ok = 'Aceptar';
    window.alertify.defaults.glossary.cancel = 'Cancelar';
    window.alertify.defaults.notifier.delay = 6;
    window.alertify.defaults.notifier.position = 'top-right';
})();

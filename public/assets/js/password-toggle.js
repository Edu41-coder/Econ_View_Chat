// Botón para ver u ocultar la contraseña escrita. Sin JavaScript, el botón sigue oculto y el campo funciona igual.
(function () {
    'use strict';

    document.querySelectorAll('[data-password-toggle]').forEach(function (button) {
        const input = document.getElementById(button.getAttribute('aria-controls'));
        if (!input) return;

        function show(visible) {
            input.type = visible ? 'text' : 'password';
            button.setAttribute('aria-pressed', visible ? 'true' : 'false');
            button.textContent = visible ? button.dataset.hide : button.dataset.show;
        }

        button.hidden = false;
        button.addEventListener('click', function () {
            show(input.type === 'password');
            input.focus();
        });
        // Al enviar, vuelve a ocultarse para que el navegador no la trate como texto normal.
        if (input.form) {
            input.form.addEventListener('submit', function () {
                show(false);
            });
        }
    });
})();

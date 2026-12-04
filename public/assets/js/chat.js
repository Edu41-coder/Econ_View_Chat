// Chat: copia los ejemplos, envía con Ctrl+Intro y avisa mientras Claude busca.
(function () {
    'use strict';

    const form = document.querySelector('[data-chat-form]');
    if (!form) return;
    const question = form.querySelector('textarea');
    const button = form.querySelector('button[type="submit"]');
    const waiting = form.querySelector('[data-chat-waiting]');

    document.querySelectorAll('[data-chat-example]').forEach(function (example) {
        example.addEventListener('click', function () {
            question.value = example.textContent.trim();
            question.focus();
        });
    });

    question.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
            event.preventDefault();
            form.requestSubmit();
        }
    });

    form.addEventListener('submit', function (event) {
        if (form.dataset.sent) {
            event.preventDefault(); // evita enviar la misma pregunta dos veces
            return;
        }
        if (question.value.trim() === '') return;
        form.dataset.sent = '1';
        button.disabled = true;
        question.readOnly = true;
        waiting.hidden = false;
    });
})();

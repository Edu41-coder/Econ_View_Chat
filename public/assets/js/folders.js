// «Mis datos»: marcar elementos para descargarlos en ZIP. Las casillas pertenecen al formulario del ZIP (atributo
// form) y se envían aunque su fila esté en otra página de la tabla, porque la paginación solo las oculta.
(function () {
    'use strict';

    const form = document.getElementById('zipForm');
    if (!form) return;
    const button = form.querySelector('button[type="submit"]');
    const all = document.querySelector('[data-zip-all]');
    const items = Array.from(document.querySelectorAll('[data-zip-item]'));

    function update() {
        const count = items.filter(function (item) { return item.checked; }).length;
        button.textContent = count === 0 ? button.dataset.zipLabel : button.dataset.zipSelected.replace('{count}', count);
        button.title = count === 0 ? button.dataset.zipHelp : button.dataset.zipSelectedHelp;
        if (all) {
            all.checked = count > 0 && count === items.length;
            all.indeterminate = count > 0 && count < items.length;
        }
    }

    items.forEach(function (item) { item.addEventListener('change', update); });
    if (all) {
        all.addEventListener('change', function () {
            items.forEach(function (item) { item.checked = all.checked; });
            update();
        });
    }
    // Al volver con el botón «atrás», el navegador puede restaurar casillas marcadas.
    window.addEventListener('pageshow', update);
    update();
})();
// «Mis datos»: arrastrar archivos del ordenador para subirlos y elementos para moverlos.
(function () {
    'use strict';

    const explorer = document.getElementById('explorer');
    if (!explorer) return;
    const uploadForm = document.getElementById('uploadForm');
    if (!uploadForm) return;
    const moveForm = document.getElementById('moveForm');
    const input = uploadForm.elements.namedItem('files[]');
    const warning = document.getElementById('uploadWarning');
    let dragged = null;

    function problem() {
        const files = Array.from(input.files);
        const total = files.reduce(function (sum, file) { return sum + file.size; }, 0);
        const tooBig = files.some(function (file) { return file.size > Number(uploadForm.dataset.maxFile); });
        return files.length > Number(uploadForm.dataset.maxCount) || tooBig || total > Number(uploadForm.dataset.maxTotal);
    }
    uploadForm.addEventListener('submit', function (event) {
        warning.hidden = !problem();
        if (!warning.hidden) event.preventDefault();
    });

    function hasFiles(event) { return Array.from(event.dataTransfer.types).includes('Files'); }
    function folderUnder(event) {
        const node = event.target.nodeType === Node.ELEMENT_NODE ? event.target : event.target.parentElement;
        const element = node ? node.closest('[data-drop]') : null;
        return element && element !== dragged ? element : null;
    }
    function mark(element) {
        document.querySelectorAll('.drop-over').forEach(function (item) { item.classList.remove('drop-over'); });
        if (element) element.classList.add('drop-over');
    }

    explorer.addEventListener('dragstart', function (event) {
        dragged = event.target.closest('[data-move]');
        if (dragged) event.dataTransfer.setData('text/plain', '');
    });
    document.addEventListener('dragend', function () { dragged = null; mark(null); });
    document.addEventListener('dragover', function (event) {
        if (!dragged && !hasFiles(event)) return;
        const folder = folderUnder(event);
        mark(folder);
        if (folder || !dragged) event.preventDefault();
    });
    document.addEventListener('drop', function (event) {
        if (!dragged && !hasFiles(event)) return;
        event.preventDefault();
        const folder = folderUnder(event);
        mark(null);
        if (dragged) {
            if (!folder) return;
            moveForm.action = dragged.dataset.move;
            moveForm.elements.target.value = folder.dataset.drop;
            moveForm.submit();
            return;
        }
        input.files = event.dataTransfer.files;
        if (folder) uploadForm.elements.folder.value = folder.dataset.drop;
        uploadForm.requestSubmit();
    });
})();

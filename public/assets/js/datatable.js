// Tablas con orden por columnas y paginación, sin librerías externas.
//
// Se activa en <table data-table> con <thead>. Las filas se mueven, no se copian: los formularios, las
// confirmaciones y el arrastrar y soltar de las carpetas siguen funcionando.
//   <th data-sort="false">          columna que no se ordena (por ejemplo, acciones)
//   <td data-sort-value="…">        valor para ordenar si el texto visible no sirve
//   <tr data-sort-group="0">        las filas de un grupo menor van siempre antes (carpetas antes que archivos)
//   <th data-sort="group">          columna que ordena por ese grupo (el tipo: carpeta o conjunto)
//   <table data-page-size="25">     filas por página (10 por defecto)
// Los textos vienen del servidor en <script type="application/json" id="tableTexts">.
(function () {
    'use strict';

    const SIZES = [10, 25, 50, 100];
    const source = document.getElementById('tableTexts');
    const texts = source ? JSON.parse(source.textContent) : {};
    const text = function (key, values) {
        let value = texts[key] || key;
        Object.keys(values || {}).forEach(function (name) {
            value = value.replace('{' + name + '}', values[name]);
        });
        return value;
    };
    const collator = new Intl.Collator('es', { numeric: true, sensitivity: 'base' });
    const DATE = /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/;
    const NUMBER = /^[-−]?[\d.]*\d(,\d+)?(\s*(KB|MB|%))?$/i;

    // Fecha dd/mm/aaaa o número con formato español: se ordenan por su valor; el resto, como texto.
    function sortKey(cell) {
        const raw = (cell.dataset.sortValue !== undefined ? cell.dataset.sortValue : cell.textContent).trim();
        const date = raw.match(DATE);
        if (date) {
            return { number: Date.UTC(+date[3], +date[2] - 1, +date[1]) };
        }
        if (NUMBER.test(raw)) {
            const number = parseFloat(raw.replace(/\s*(KB|MB|%)$/i, '').replace(/\./g, '').replace(',', '.').replace('−', '-'));
            if (!isNaN(number)) {
                return { number: number };
            }
        }
        return { text: raw };
    }

    function compare(a, b) {
        if (a.number !== undefined && b.number !== undefined) {
            return a.number - b.number;
        }
        if (a.number !== undefined) return -1;
        if (b.number !== undefined) return 1;
        if (a.text === '' || b.text === '') return a.text === '' ? (b.text === '' ? 0 : 1) : -1;
        return collator.compare(a.text, b.text);
    }

    function setup(table) {
        const head = table.tHead;
        const body = table.tBodies[0];
        if (!head || !body || table.dataset.ready === 'true') return;
        table.dataset.ready = 'true';

        const rows = Array.from(body.rows).map(function (row, index) {
            return { row: row, index: index, group: Number(row.dataset.sortGroup || 0) };
        });
        let order = rows.slice();
        let sorted = null;
        let size = Number(table.dataset.pageSize) || SIZES[0];
        let page = 1;

        const controls = document.createElement('div');
        controls.className = 'table-controls';
        const wrap = table.closest('.table-wrap') || table;
        wrap.after(controls);

        Array.from(head.rows[head.rows.length - 1].cells).forEach(function (cell, column) {
            if (cell.dataset.sort === 'false' || cell.textContent.trim() === '') return;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'table-sort';
            while (cell.firstChild) button.appendChild(cell.firstChild);
            const arrow = document.createElement('span');
            arrow.className = 'table-sort-arrow';
            arrow.setAttribute('aria-hidden', 'true');
            button.appendChild(arrow);
            cell.appendChild(button);
            cell.setAttribute('aria-sort', 'none');
            button.addEventListener('click', function () {
                const ascending = !(sorted && sorted.column === column && sorted.ascending);
                sorted = { column: column, ascending: ascending, cell: cell };
                sortBy(column, ascending, cell.dataset.sort === 'group');
                head.querySelectorAll('th[aria-sort]').forEach(function (other) {
                    other.setAttribute('aria-sort', other === cell ? (ascending ? 'ascending' : 'descending') : 'none');
                });
                page = 1;
                render();
            });
        });

        function sortBy(column, ascending, byGroup) {
            const keys = new Map(rows.map(function (item) {
                const cell = item.row.cells[column];
                return [item, cell ? sortKey(cell) : { text: '' }];
            }));
            order = rows.slice().sort(function (a, b) {
                if (a.group !== b.group) return byGroup && !ascending ? b.group - a.group : a.group - b.group;
                if (byGroup) return a.index - b.index;
                const result = compare(keys.get(a), keys.get(b)) || a.index - b.index;
                return ascending ? result : -result;
            });
        }

        function render() {
            const pages = Math.max(1, Math.ceil(order.length / size));
            page = Math.min(page, pages);
            const first = (page - 1) * size;
            order.forEach(function (item, position) {
                body.appendChild(item.row);
                item.row.hidden = position < first || position >= first + size;
            });
            renderControls(pages, first);
        }

        function renderControls(pages, first) {
            controls.replaceChildren();
            if (rows.length <= SIZES[0]) {
                controls.hidden = true;
                return;
            }
            controls.hidden = false;

            const sizeLabel = document.createElement('label');
            sizeLabel.className = 'table-size';
            const select = document.createElement('select');
            select.className = 'form-select form-select-sm';
            SIZES.forEach(function (value) {
                const option = new Option(String(value), String(value), false, value === size);
                select.add(option);
            });
            select.addEventListener('change', function () {
                size = Number(select.value);
                page = 1;
                render();
                select.focus();
            });
            sizeLabel.append(text('show'), select, text('rows'));

            const status = document.createElement('p');
            status.className = 'table-status';
            status.setAttribute('aria-live', 'polite');
            status.textContent = text('range', {
                from: first + 1,
                to: Math.min(first + size, order.length),
                total: order.length,
            });

            const nav = document.createElement('nav');
            nav.className = 'table-pages';
            nav.setAttribute('aria-label', text('pages'));
            nav.append(pageButton('‹', page - 1, text('previous'), page === 1));
            pageNumbers(pages).forEach(function (number) {
                if (number === null) {
                    const gap = document.createElement('span');
                    gap.className = 'table-gap';
                    gap.textContent = '…';
                    nav.append(gap);
                } else {
                    nav.append(pageButton(String(number), number, text('page', { page: number }), false, number === page));
                }
            });
            nav.append(pageButton('›', page + 1, text('next'), page === pages));

            controls.append(sizeLabel, status, nav);
        }

        function pageButton(label, target, name, disabled, current) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'table-page';
            button.textContent = label;
            button.setAttribute('aria-label', name);
            button.disabled = disabled;
            if (current) button.setAttribute('aria-current', 'page');
            button.addEventListener('click', function () {
                page = target;
                render();
                const again = controls.querySelector('.table-page[aria-current="page"]');
                if (again) again.focus();
                wrap.scrollIntoView({ block: 'nearest' });
            });
            return button;
        }

        // Primera, última y las vecinas de la actual; el resto se resume con «…».
        function pageNumbers(pages) {
            const wanted = new Set([1, pages, page - 1, page, page + 1]);
            const list = [];
            let previous = 0;
            for (let number = 1; number <= pages; number++) {
                if (!wanted.has(number)) continue;
                if (number - previous > 1) list.push(null);
                list.push(number);
                previous = number;
            }
            return list;
        }

        render();
    }

    document.querySelectorAll('table[data-table]').forEach(setup);
})();

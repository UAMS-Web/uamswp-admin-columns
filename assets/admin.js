(() => {
    'use strict';

    const rows = document.querySelector('[data-uams-column-rows]');
    const template = document.querySelector('#uams-columns-new-row');

    if (rows && template) {
        let index = rows.children.length;

        document.querySelector('[data-uams-add]').addEventListener('click', () => {
            const row = template.content.firstElementChild.cloneNode(true);
            row.querySelectorAll('[name]').forEach((input) => {
                input.name = input.name.replace('__index__', String(index));
            });
            index += 1;
            rows.append(row);
            row.querySelector('select').focus();
        });

        rows.addEventListener('click', (event) => {
            const button = event.target.closest('button');
            if (!button) {
                return;
            }

            const row = button.closest('[data-uams-row]');
            const previous = row.previousElementSibling;
            const next = row.nextElementSibling;
            if (button.matches('[data-uams-remove]')) {
                row.remove();
                const focusRow = next || previous;
                (focusRow?.querySelector('[data-uams-remove]') || document.querySelector('[data-uams-add]')).focus();
                return;
            }

            if (button.dataset.uamsMove === 'up' && previous) {
                previous.before(row);
            } else if (button.dataset.uamsMove === 'down' && next) {
                next.after(row);
            }
            button.focus();
        });

        document.querySelector('[data-uams-delete]')?.addEventListener('click', (event) => {
            if (!window.confirm(event.currentTarget.dataset.confirm)) {
                event.preventDefault();
            }
        });
    }

    const tools = document.querySelector('#uams-columns-tools[data-view]:not([data-view=""])');
    const table = document.querySelector('.wp-list-table');
    if (!tools || !table) {
        return;
    }

    const output = tools.querySelector('output');
    const dialog = tools.querySelector('dialog');
    const editorForm = dialog.querySelector('form');
    let opener;

    if (tools.dataset.scroll === '1') {
        const wrapper = document.createElement('div');
        wrapper.className = 'uams-columns-scroll';
        table.before(wrapper);
        wrapper.append(table);
    }

    const viewInput = (name, value) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        return input;
    };

    // Some list filters submit to a URL without the currently selected view.
    const listForm = table.closest('form');
    if (listForm && !listForm.querySelector('[name="uams_columns_view"]')) {
        listForm.append(viewInput('uams_columns_view', tools.dataset.view));
        const query = new URLSearchParams(window.location.search);
        ['uams_columns_filter', 'uams_columns_value'].forEach((key) => {
            if (query.has(key)) {
                listForm.append(viewInput(key, query.get(key)));
            }
        });
    }

    const ids = () => Array.from(table.querySelectorAll('tbody th.check-column input[type="checkbox"]:checked'))
        .map((input) => input.value).filter((value) => /^[0-9]+$/.test(value));

    const call = async (selected, column, bulk, phase, value = '') => {
        const request = new URLSearchParams({
            action: tools.dataset.action,
            nonce: tools.dataset.nonce,
            screen: tools.dataset.screen,
            view: tools.dataset.view,
            revision: tools.dataset.revision,
            column,
            ids: selected.join(','),
            bulk: bulk ? '1' : '0',
            phase,
            value,
        });
        const response = await fetch(tools.dataset.ajax, { method: 'POST', body: request, credentials: 'same-origin' });
        const result = await response.json();
        if (!result.success) {
            throw new Error(result.data?.message || output.dataset.error);
        }
        return result.data;
    };

    const openEditor = async (selected, column, bulk, button) => {
        output.textContent = '';
        if (selected.length === 0) {
            output.textContent = output.dataset.empty;
            return;
        }

        button.disabled = true;
        try {
            const { editor, label } = await call(selected, column, bulk, 'load');
            const choices = Object.entries(editor.choices);
            const input = document.createElement(choices.length ? 'select' : (editor.type === 'textarea' ? 'textarea' : 'input'));
            const inputLabel = document.createElement('label');
            inputLabel.textContent = label;
            inputLabel.htmlFor = 'uams-columns-value';
            input.id = inputLabel.htmlFor;

            if (choices.length) {
                if (bulk || !choices.some(([value]) => value === editor.value)) {
                    input.append(new Option('', '', true, true));
                }
                choices.forEach(([value, text]) => input.append(new Option(text, value)));
                input.required = true;
            } else if (input instanceof HTMLInputElement) {
                input.type = ['number', 'range'].includes(editor.type) ? 'number' : (['url', 'email'].includes(editor.type) ? editor.type : 'text');
                if (input.type === 'number') {
                    input.step = 'any';
                }
            }
            input.value = editor.value;

            const status = document.createElement('p');
            status.setAttribute('role', 'status');
            const save = document.createElement('button');
            save.type = 'submit';
            save.className = 'button button-primary';
            save.textContent = output.dataset.save;
            const cancel = document.createElement('button');
            cancel.type = 'button';
            cancel.className = 'button';
            cancel.textContent = output.dataset.cancel;
            cancel.addEventListener('click', () => dialog.close());
            editorForm.replaceChildren(inputLabel, input, status, save, cancel);
            editorForm.onsubmit = async (event) => {
                event.preventDefault();
                save.disabled = true;
                cancel.disabled = true;
                try {
                    const result = await call(selected, column, bulk, 'save', input.value);
                    if (result.saved.length === result.total) {
                        window.location.reload();
                        return;
                    }

                    const failed = result.failed.length ? ' (' + result.failed.join(', ') + ')' : '';
                    status.textContent = result.message + failed;
                    if (result.saved.length > 0) {
                        dialog.addEventListener('close', () => window.location.reload(), { once: true });
                        return;
                    }
                    save.disabled = false;
                } catch (error) {
                    status.textContent = error.message;
                    save.disabled = false;
                } finally {
                    cancel.disabled = false;
                }
            };
            opener = button;
            dialog.showModal();
            input.focus();
        } catch (error) {
            output.textContent = error.message;
        } finally {
            button.disabled = false;
        }
    };

    dialog.addEventListener('close', () => opener?.focus());

    table.addEventListener('click', (event) => {
        const edit = event.target.closest('[data-uams-edit]');
        if (edit) {
            openEditor([edit.dataset.uamsEdit], edit.dataset.column, false, edit);
        }
    });

    tools.querySelector('[data-uams-bulk]')?.addEventListener('click', (event) => {
        openEditor(ids(), tools.querySelector('#uams-columns-bulk').value, true, event.currentTarget);
    });

    tools.querySelector('[data-uams-export]')?.addEventListener('submit', (event) => {
        output.textContent = '';
        const selected = ids();
        if (selected.length === 0) {
            event.preventDefault();
            output.textContent = output.dataset.empty;
            return;
        }
        event.currentTarget.elements.namedItem('ids').value = selected.join(',');
    });
})();

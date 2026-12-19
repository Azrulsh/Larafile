import $ from 'jquery';
import select2 from 'select2';
import DataTable from 'datatables.net-dt';
import 'datatables.net-select-dt';

select2(window, $);
$('select.select2').select2({ width: '100%' });

for (const table of document.querySelectorAll('table.datatable')) {
    const checkbox = table.querySelector('#select-all');
    const options = { order: [], autoWidth: false };
    if (checkbox) {
        options.select = { style: 'multi', selector: 'td:first-child', headerCheckbox: false };
        options.columnDefs = [{ targets: 0, orderable: false, render: DataTable.render.select() }];
    }
    const grid = new DataTable(table, options);
    if (checkbox) {
        enableSelection(grid, checkbox);
    }
}

function enableSelection(grid, checkbox) {
    checkbox.addEventListener('change', () => {
        if (checkbox.checked) grid.rows().select();
        else grid.rows().deselect();
    });

    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-xs btn-danger js-delete-selected';
    button.textContent = checkbox.dataset.deleteLabel;
    button.disabled = true;
    grid.table().container().after(button);

    let deleting = false;
    function syncSelection() {
        const count = grid.rows({ selected: true }).count();
        checkbox.checked = count === grid.rows().count();
        checkbox.indeterminate = count > 0 && !checkbox.checked;
        button.disabled = deleting || count === 0;
    }
    grid.on('select deselect', syncSelection);

    button.addEventListener('click', async () => {
        const ids = grid.rows({ selected: true }).nodes().toArray().map(row => row.dataset.entryId);
        if (!ids.length || !confirm(checkbox.dataset.confirm)) return;
        deleting = true;
        button.disabled = true;
        try {
            const response = await fetch(checkbox.dataset.deleteUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({ ids }),
            });
            if (!response.ok || response.redirected) throw new Error();
            location.reload();
        } catch {
            alert('Unable to delete the selected records. Refresh the page and try again.');
            deleting = false;
            syncSelection();
        }
    });
}

const toggle = document.querySelector('.sidebar-toggle');
if (toggle) {
    const sidebar = document.querySelector('#navigation');
    const content = document.querySelector('.workspace-body');
    const setOpen = open => {
        document.body.classList.toggle('sidebar-open', open);
        toggle.setAttribute('aria-expanded', open);
        content.inert = open;
        if (open) sidebar.querySelector('a').focus();
        else toggle.focus();
    };
    toggle.addEventListener('click', () => setOpen(true));
    document.querySelector('.scrim').addEventListener('click', () => setOpen(false));
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && content.inert) setOpen(false);
    });
    matchMedia('(max-width: 900px)').addEventListener('change', () => {
        if (content.inert) setOpen(false);
    });
}

for (const list of document.querySelectorAll('[role="tablist"]')) {
    const tabs = [...list.querySelectorAll('[role="tab"]')];
    const activate = active => {
        for (const tab of tabs) {
            const selected = active === tab;
            tab.parentElement.classList.toggle('active', selected);
            tab.setAttribute('aria-selected', selected);
            tab.tabIndex = selected ? 0 : -1;
            document.getElementById(tab.getAttribute('aria-controls')).classList.toggle('active', selected);
        }
    };
    activate(list.querySelector('.active [role="tab"]') || tabs[0]);
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', event => {
            event.preventDefault();
            activate(tab);
        });
        tab.addEventListener('keydown', event => {
            if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
            event.preventDefault();
            const step = event.key === 'ArrowLeft' ? -1 : 1;
            const next = tabs[(index + step + tabs.length) % tabs.length];
            activate(next);
            next.focus();
        });
    });
}

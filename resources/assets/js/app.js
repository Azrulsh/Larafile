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
const mobile = matchMedia('(max-width: 767px)');
toggle?.addEventListener('click', event => {
    event.preventDefault();
    document.body.classList.toggle(mobile.matches ? 'sidebar-open' : 'sidebar-collapse');
});
document.querySelector('.content-wrapper')?.addEventListener('click', () => {
    document.body.classList.remove('sidebar-open');
});

for (const link of document.querySelectorAll('.treeview > a')) {
    const item = link.parentElement;
    item.classList.toggle('active', !!item.querySelector('.active-sub'));
    link.setAttribute('aria-expanded', item.classList.contains('active'));
    link.addEventListener('click', event => {
        event.preventDefault();
        link.setAttribute('aria-expanded', item.classList.toggle('active'));
    });
}

for (const tab of document.querySelectorAll('[data-toggle="tab"]')) {
    tab.addEventListener('click', event => {
        event.preventDefault();
        for (const link of tab.closest('[role="tablist"]').querySelectorAll('[role="tab"]')) {
            link.parentElement.classList.toggle('active', link === tab);
            link.setAttribute('aria-selected', link === tab);
            document.getElementById(link.getAttribute('aria-controls')).classList.toggle('active', link === tab);
        }
    });
}

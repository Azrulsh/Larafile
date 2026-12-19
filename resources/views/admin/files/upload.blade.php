<script>
(() => {
    const input = document.querySelector('input.file-upload');
    const form = input.form;
    const list = form.querySelector('.files-list');
    const submit = form.querySelector('[type=submit]');
    const replaceId = @json($replaceId);
    const remaining = @json($remaining);
    const maxBatch = @json(\App\File::MAX_UPLOAD_BATCH);
    const status = document.createElement('p');
    status.setAttribute('role', 'status');
    list.before(status);

    function refresh() {
        submit.disabled = input.disabled || (!replaceId && !list.querySelector('input'));
    }
    refresh();
    input.addEventListener('change', async () => {
        const files = Array.from(input.files);
        input.value = '';
        if (!files.length) return;
        if (files.length > maxBatch) {
            status.textContent = 'Select up to ' + maxBatch + ' files at a time.';
            return;
        }
        if (remaining !== null && files.length + list.querySelectorAll('input').length > remaining) {
            status.textContent = 'Too many files. Available slots: ' + Math.max(0, remaining - list.querySelectorAll('input').length);
            return;
        }
        input.disabled = true;
        refresh();
        status.textContent = 'Uploading…';
        const body = new FormData();
        body.append('_token', form.elements._token.value);
        body.append('model_name', 'File');
        body.append('bucket', 'filename');
        body.append('file_key', 'filename');
        if (replaceId) body.append('replace_id', replaceId);
        files.forEach(file => body.append('filename[]', file));
        try {
            const response = await fetch(input.dataset.url, {
                method: 'POST', body, headers: {Accept: 'application/json'}
            });
            if (response.status === 429) {
                status.textContent = 'Too many uploads. Please wait a minute and try again.';
                return;
            }
            const result = await response.json();
            if (!response.ok) {
                status.textContent = result.errors ? Object.values(result.errors).flat().join(' ') : 'Upload failed.';
                return;
            }
            if (replaceId) list.replaceChildren();
            result.files.forEach(file => {
                const row = document.createElement('p');
                row.textContent = file.name + ' (' + file.size + ' bytes) ';
                const id = document.createElement('input');
                id.type = 'hidden';
                id.name = 'filename_id[]';
                id.value = file.id;
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'btn btn-xs btn-danger';
                remove.textContent = replaceId ? 'Cancel replacement' : 'Remove';
                remove.onclick = () => {
                    row.remove();
                    if (replaceId) status.textContent = 'Original file retained.';
                    refresh();
                };
                row.append(id, remove);
                list.append(row);
            });
            status.textContent = '';
        } catch {
            status.textContent = 'Upload failed. Please try again.';
        } finally {
            input.disabled = false;
            refresh();
        }
    });
    form.addEventListener('submit', event => {
        if (submit.disabled) event.preventDefault();
    });
})();
</script>

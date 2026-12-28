(function () {
    'use strict';
    var status = document.getElementById('gml-workflow-status');
    var i18n = gmlPageWorkflow.i18n;
    function task(id, state) { return i18n.task + ' #' + id + ': ' + (i18n.states[state] || state); }
    function show(message) { if (status) status.textContent = message; }
    async function send(data) {
        data.set('action', 'gml_page_workflow');
        data.set('nonce', gmlPageWorkflow.nonce);
        var response = await fetch(gmlPageWorkflow.url, {method:'POST', body:data, credentials:'same-origin'});
        var result = await response.json();
        if (!result.success) throw new Error(result.data.message || i18n.failed);
        return result.data;
    }
    function refresh(message) {
        var edits = Array.from(document.querySelectorAll('.gml-workflow-form textarea')).some(function (field) {
            return field.value !== field.defaultValue;
        });
        if (edits) return show(message + ' ' + i18n.draft);
        window.location.reload();
    }
    function propose(row, text) {
        var field = row.querySelector('textarea[name="translation"]');
        if (!field) return;
        var previous = row.querySelector('.gml-workflow-proposal');
        if (previous) previous.remove();
        var box = document.createElement('details');
        box.className = 'gml-workflow-proposal';
        box.open = true;
        var label = document.createElement('summary'); label.textContent = i18n.proposal;
        var pre = document.createElement('pre'); pre.textContent = text;
        pre.style.whiteSpace = 'pre-wrap'; pre.style.overflowWrap = 'anywhere';
        var button = document.createElement('button');
        button.type = 'button'; button.className = 'button gml-use-proposal'; button.textContent = i18n.apply;
        box.append(label, pre, button);
        field.after(box);
    }
    document.addEventListener('click', function (event) {
        var button = event.target.closest('.gml-use-proposal');
        if (!button) return;
        var field = button.form.querySelector('textarea[name="translation"]');
        var text = button.closest('details').querySelector('pre').textContent;
        if (field.value && !window.confirm(i18n.confirm)) return;
        field.value = text;
        field.focus();
    });
    async function poll(row, request, snapshot, count) {
        if (row.dataset.requestId !== request) return;
        var id = row.dataset.queueId;
        var data = new FormData(); data.set('operation','status');
        data.set('id',id); data.set('request_id',request); data.set('snapshot',snapshot);
        try {
            var job = await send(data);
            if (row.dataset.requestId !== request) return;
            if (Number(job.id) !== Number(id) || job.request_id !== request) return show(i18n.changed);
            show(task(id, job.state) + (job.error ? ' / ' + job.error : '') + (job.circuit ? ' / ' + i18n.provider : ''));
            if (job.state === 'candidate') {
                propose(row, job.candidate);
                show(task(id, job.state) + '. ' + i18n.candidate);
                return;
            }
            if (job.state === 'saved') return refresh(task(id, job.state));
            if (['failed','expired'].indexOf(job.state) >= 0) return;
            if (count >= 60) return show(task(id, job.state) + '. ' + i18n.waiting);
            setTimeout(function () { poll(row, request, snapshot, count + 1); }, 3000);
        } catch (error) { if (row.dataset.requestId === request) show(error.message); }
    }
    document.addEventListener('submit', async function (event) {
        var form = event.target;
        if (!form.classList.contains('gml-workflow-form')) return;
        event.preventDefault();
        var data = new FormData(form);
        var buttons = form.querySelectorAll('button');
        buttons.forEach(function (button) { button.disabled = true; });
        show(i18n.submitting);
        try {
            var result = await send(data);
            var row = form.closest('[data-queue-id]');
            if (row && (result.reload || data.get('operation') === 'ai')) {
                delete row.dataset.requestId;
                var proposal = row.querySelector('.gml-workflow-proposal');
                if (proposal) proposal.remove();
            }
            if (result.snapshot && row && data.get('operation') === 'save') {
                form.querySelector('textarea').defaultValue = data.get('translation');
                // Keep the original CAS token until a fresh server render.
            }
            show(result.message || task(result.id, result.state));
            if (result.inventory_snapshot && status) {
                var caption = document.createElement('p'); caption.textContent = i18n.snapshot;
                var snapshot = document.createElement('pre'); snapshot.className = 'gml-operation-snapshot';
                snapshot.textContent = JSON.stringify(result.inventory_snapshot, null, 2);
                status.append(caption, snapshot);
            }
            if (result.reload) return refresh(result.message || task(result.id, result.state));
            if (data.get('operation') === 'ai') {
                if (!row || !result.request_id || Number(result.id) !== Number(row.dataset.queueId)) return show(i18n.changed);
                row.dataset.requestId = result.request_id;
                poll(row, result.request_id, data.get('snapshot'), 0);
            }
        } catch (error) { show(error.message); }
        finally { buttons.forEach(function (button) { button.disabled = false; }); }
    });
}());

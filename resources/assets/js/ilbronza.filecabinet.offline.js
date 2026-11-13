const state = require('./filecabinet/offline/store.js');
const attachments = require('./filecabinet/offline/attachments.js');

async function startOfflineQuestionnaire() {
    'use strict';
    const native = require('./filecabinet/offline/presentation.js');
    const base = new URL('./', location.href);
    const params = new URLSearchParams(location.search);
    const cabinet = params.get('cabinet');
    const owner = params.get('owner');
    const $ = id => document.getElementById(id);
    const documentKey = owner + ':' + cabinet;
    let db, fileQueue, documentData, rows = new Map(), fileJobs = new Map(), activeUpload = null, syncing = false, refreshing = false, saving = 0;
    let storageFailed = false, authBlocked = false, timer;
    const unsaved = new Map();
    const unsavedFiles = new Map();
    const elements = new Map();
    const channel = 'BroadcastChannel' in window ? new BroadcastChannel('filecabinet-offline') : null;
    const el = (tag, text, className) => {
        const node = document.createElement(tag);
        if (text !== undefined) node.textContent = text;
        if (className) node.className = className;
        return node;
    };
    function notice(message) { $('notice').textContent = message || ''; $('notice').hidden = !message; }
    function storageError(error) {
        storageFailed = true;
        notice('Salvataggio locale non riuscito. Mantieni aperta la pagina ed esporta subito una copia. ' + error.message);
        updateStatus();
    }
    function updateStatus() {
        const dirty = [...rows.values()].filter(row => row.dirty || row.pending).length;
        const files = fileJobs.size + unsavedFiles.size;
        const problems = [...rows.values()].filter(row => row.problem).length + [...fileJobs.values()].filter(file => file.problem).length;
        $('status').textContent = storageFailed ? 'Attenzione: alcune risposte non sono salvate' : saving ? 'Salvataggio sul dispositivo…' :
            syncing ? 'Sincronizzazione in corso…' : dirty || files ? `Salvato sul dispositivo${dirty ? ` · ${dirty} risposte da sincronizzare` : ''}${files ? ` · ${files} allegati da caricare` : ''}` :
            documentData ? 'Tutte le risposte locali sono sincronizzate' : 'Nessun questionario scaricato';
        if (problems) $('status').textContent += ` · ${problems} da verificare`;
        $('sync').disabled = !documentData || syncing || refreshing || !!saving || storageFailed;
        $('refresh').disabled = !db || syncing || refreshing || !!saving || storageFailed;
        $('export').disabled = !documentData;
    }
    async function request(path, options = {}, timeoutMs = 20000) {
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), timeoutMs);
        try {
            const response = await fetch(new URL(path, base), {
                credentials: 'same-origin', cache: 'no-store', ...options,
                headers: { Accept: 'application/json', ...options.headers }, signal: controller.signal
            });
            if (response.redirected)
                throw Object.assign(new Error('Accedi dalla versione online, poi torna qui e premi Sincronizza ora.'), { status: 401 });
            if (!(response.headers.get('Content-Type') || '').includes('application/json'))
                throw Object.assign(new Error(response.ok ? 'Accedi dalla versione online, poi torna qui e premi Sincronizza ora.' : 'Risposta del server non disponibile.'), {
                    status: response.ok ? 401 : response.status
                });
            const body = await response.json();
            if (!response.ok) throw Object.assign(new Error(body.message || 'Richiesta non riuscita.'), { status: response.status, body });
            return body;
        } finally { clearTimeout(timeout); }
    }
    async function session() {
        const data = await request('api/session');
        if (data.owner !== owner)
            throw Object.assign(new Error('La sessione appartiene a un altro utente. Accedi con l’utente che ha scaricato questo questionario.'), { status: 403 });
        return data;
    }
    async function reloadRows() {
        rows = new Map((await db.rows(documentKey)).map(row => [row.field.id, row]));
        fileJobs = new Map((await fileQueue.all(documentKey)).map(file => [file.key, file]));
    }
    function showValue(value) { return value === null ? '(vuoto)' : typeof value === 'object' ? JSON.stringify(value) : String(value); }
    function setInputValue(entry, row) {
        const input = entry.input;
        if (!input) return;
        if (row.field.optionsByValue) {
            const parent = rows.get(row.field.dependsOn);
            const selected = String(parent?.value ?? '');
            const options = [...(row.field.optionsByValue[selected] || [])];
            if (selected === row.field.parentValue && row.value !== null && !options.some(option => option.value === String(row.value)))
                options.push({ value: String(row.value), label: String(row.value) + ' (valore precedente)' });
            input.replaceChildren();
            const blank = el('option', 'Seleziona…'); blank.value = ''; input.append(blank);
            for (const item of options) { const option = el('option', item.label); option.value = item.value; input.append(option); }
        }
        for (const control of entry.controls) {
            control.disabled = !row.field.editable || row.problem?.kind === 'removed';
            if (row.field.type === 'file') continue;
            if (control.type === 'radio') control.checked = booleanValue(control.value) === row.value;
            else if (control.type === 'checkbox') control.checked = Boolean(row.value);
            else if (control.multiple) {
                const values = (row.value || []).map(String);
                for (const option of control.options) option.selected = values.includes(option.value);
            } else control.value = row.value === null ? '' : String(row.value);
            if (control.tagName === 'SELECT') native.jquery(control).trigger('change.select2');
        }
    }
    function booleanValue(value) {
        return ['1', 'true'].includes(String(value)) ? true : ['0', 'false'].includes(String(value)) ? false : null;
    }
    function readInput(entry, field) {
        const input = entry.input;
        if (field.type === 'multipleSelect') return [...input.selectedOptions].map(option => option.value);
        if (field.type === 'boolean') {
            const control = entry.controls.find(item => item.checked) || input;
            return control.type === 'checkbox' ? control.checked : booleanValue(control.value);
        }
        return input.value === '' ? null : input.value;
    }
    function replaceFields(row) {
        const entries = elements.get(row.field.id) || [];
        elements.set(row.field.id, []);
        for (const entry of entries) bindField(row, native.replace(entry.container, row.field.html));
        native.widgets($('questionnaire'));
        updateRow(row, true);
    }
    function updateRow(row, updateInput = false) {
        rows.set(row.field.id, row);
        const entries = elements.get(row.field.id) || [];
        for (const entry of entries) {
            if (row.field.type === 'file') renderFiles(row);
            const pendingFiles = [...fileJobs.values(), ...unsavedFiles.values()].filter(file => file.rowId === row.field.id).length;
            entry.status.textContent = row.problem ? 'Da verificare' : pendingFiles ? `${pendingFiles} allegati da caricare` : row.dirty || row.pending ? 'Salvato sul dispositivo · da inviare' : row.field.reason || 'Sincronizzato';
            if (updateInput && !entry.controls.includes(document.activeElement)) setInputValue(entry, row);
            entry.problem.replaceChildren();
            entry.problem.hidden = !row.problem;
            if (row.problem) {
                entry.problem.append(el('div', row.problem.message));
                if (row.problem.field) {
                    entry.problem.append(el('pre', 'Risposta locale: ' + showValue(row.value)));
                    entry.problem.append(el('pre', 'Risposta sul server: ' + showValue(row.problem.field.value)));
                    for (const [label, keepLocal] of [['Usa risposta del server', false], ['Conserva la mia risposta', true]]) {
                        if (keepLocal && !row.problem.field.editable) continue;
                        const button = el('button', label); button.type = 'button';
                        button.onclick = async () => {
                            try {
                                const resolved = await db.mutate(row.key, current => state.resolve(current, keepLocal));
                                rows.set(resolved.field.id, resolved);
                                replaceFields(resolved);
                                channel?.postMessage(documentKey);
                                updateStatus();
                                scheduleSync();
                            } catch (error) { storageError(error); }
                        };
                        entry.problem.append(button);
                    }
                }
            }
        }
    }
    function downloadBlob(blob, name) {
        const url = URL.createObjectURL(blob);
        const link = el('a'); link.href = url; link.download = name; link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    }
    function renderFiles(row) {
        for (const { files: list } of elements.get(row.field.id) || []) {
        if (!list) continue;
        list.replaceChildren();
        for (const file of row.field.files || []) {
            const item = el('li');
            const link = el('a', file.name + ' · caricato');
            link.href = file.url; link.target = '_blank'; link.rel = 'noopener';
            item.append(link); list.append(item);
        }
        for (const job of [...fileJobs.values(), ...unsavedFiles.values()].filter(file => file.rowId === row.field.id)) {
            const item = el('li'); item.dataset.attachmentId = job.operation_id;
            const status = unsavedFiles.has(job.key) ? 'Non salvato: scarica subito una copia' : activeUpload === job.key ? 'Caricamento in corso…' :
                job.problem ? job.problem.message : job.attempted ? 'Salvato sul dispositivo · in attesa di conferma' : 'Salvato sul dispositivo · da caricare';
            item.append(el('p', `${job.name} (${Math.ceil(job.size / 1024)} KB) · ${status}`));
            const download = el('button', 'Scarica copia locale'); download.type = 'button';
            download.onclick = () => downloadBlob(job.blob, job.name); item.append(download);
            const remove = el('button', 'Rimuovi copia locale'); remove.type = 'button';
            remove.disabled = activeUpload === job.key || (job.attempted && !job.problem);
            remove.onclick = async () => {
                try {
                    if (unsavedFiles.has(job.key)) unsavedFiles.delete(job.key);
                    else await fileQueue.remove(job.key);
                    fileJobs.delete(job.key); renderFiles(row); updateStatus(); channel?.postMessage(documentKey);
                } catch (error) { storageError(error); }
            };
            item.append(remove);
            if (job.problem?.field?.uploadable) {
                const retry = el('button', 'Aggiorna campo e riprova'); retry.type = 'button';
                retry.onclick = async () => {
                    try {
                        await fileQueue.retry(job.key, job.problem.field, crypto.randomUUID());
                        const updated = await db.mutate(row.key, current => ({ ...current, field: job.problem.field }));
                        rows.set(updated.field.id, updated);
                        replaceFields(updated);
                        await reloadRows(); renderFiles(updated); updateStatus(); scheduleSync();
                    } catch (error) { storageError(error); }
                };
                item.append(retry);
            }
            list.append(item);
        }
        }
    }
    async function saveFiles(input, row) {
        const selected = [...input.files]; input.value = '';
        saving++; updateStatus();
        try {
            for (const file of selected) {
                let job;
                try {
                    job = await attachments.createJob(file, rows.get(row.field.id), documentKey, owner, crypto.randomUUID());
                    unsavedFiles.set(job.key, job); renderFiles(row);
                    await fileQueue.add(job);
                    unsavedFiles.delete(job.key); fileJobs.set(job.key, job);
                    renderFiles(row); channel?.postMessage(documentKey); scheduleSync();
                } catch (error) {
                    if (job) storageError(error);
                    else notice(error.message);
                }
            }
        } finally { saving--; updateStatus(); }
    }
    function bindField(row, container) {
        const field = row.field;
        let controls = [...container.querySelectorAll('input:not([type=hidden]):not([type=button]):not([type=submit]),textarea,select')];
        if (field.type === 'file') {
            controls = controls.filter(control => control.type === 'file');
            if (!controls.length) {
                const input = el('input'); input.type = 'file'; input.multiple = true;
                input.className = 'filecabinet-offline-file-input'; input.setAttribute('aria-label', field.label);
                const dropzone = container.querySelector('.dropzone');
                if (dropzone) {
                    dropzone.append(input);
                    dropzone.addEventListener('click', event => {
                        if (event.target === input) return;
                        event.preventDefault(); event.stopPropagation(); input.click();
                    });
                    dropzone.addEventListener('dragover', event => { event.preventDefault(); dropzone.classList.add('dz-drag-hover'); });
                    dropzone.addEventListener('dragleave', () => dropzone.classList.remove('dz-drag-hover'));
                    dropzone.addEventListener('drop', event => {
                        event.preventDefault(); event.stopPropagation(); dropzone.classList.remove('dz-drag-hover');
                        if (input.disabled || !event.dataTransfer?.files.length) return;
                        saveFiles({ files: event.dataTransfer.files, value: '' }, rows.get(field.id));
                    });
                } else container.append(input);
                controls = [input];
            }
            container.querySelectorAll('.fileslist').forEach(list => list.remove());
        }
        if (!controls.length) return;
        const input = controls[0];
        const entries = elements.get(field.id) || [];
        if (!entries.length && controls.length === 1) input.id = 'field-' + field.id;
        const feedback = el('div', undefined, 'filecabinet-offline-feedback');
        const status = el('p', '', 'field-status'); status.id = 'status-' + field.id + '-' + entries.length;
        const problem = el('div', undefined, 'problem'); problem.id = 'problem-' + field.id + '-' + entries.length;
        feedback.append(status, problem);
        const files = field.type === 'file' ? el('ul', undefined, 'file-queue') : null;
        if (files) feedback.append(files);
        container.append(feedback);
        const entry = { container, controls, input, status, problem, files };
        entries.push(entry); elements.set(field.id, entries);
        for (const control of controls) {
            control.setAttribute('aria-describedby', status.id + ' ' + problem.id);
            control.setAttribute('aria-required', field.required ? 'true' : 'false');
            if (field.type === 'file') control.addEventListener('change', () => saveFiles(control, rows.get(field.id)));
            else native.jquery(control).on(control.tagName === 'SELECT' || ['radio', 'checkbox'].includes(control.type) ? 'change.filecabinetOffline' : 'input.filecabinetOffline', async () => {
                const current = rows.get(field.id);
                const value = readInput(entry, current.field);
                unsaved.set(field.id, value); saving++; updateStatus();
                try {
                    for (const updated of await db.edit(current.key, value)) updateRow(updated, true);
                    for (const dependent of current.field.dependents || [])
                        for (const other of elements.get(dependent) || [])
                            if (rows.has(dependent)) setInputValue(other, rows.get(dependent));
                    if (JSON.stringify(unsaved.get(field.id)) === JSON.stringify(value)) unsaved.delete(field.id);
                    channel?.postMessage(documentKey); scheduleSync();
                } catch (error) { storageError(error); }
                finally { saving--; updateStatus(); }
            });
        }
        setInputValue(entry, row);
        updateRow(row);
    }
    function render() {
        elements.clear();
        $('title').textContent = documentData.title || 'FileCabinet';
        $('summary').textContent = `${documentData.sections.length} schede · copia scaricata il ${new Date(documentData.downloadedAt).toLocaleString('it-IT')}`;
        try { native.mount(documentData.presentation, $('questionnaire')); }
        catch (error) { notice(error.message); updateStatus(); return; }
        $('questionnaire').querySelectorAll('[data-filecabinet-row]').forEach(container => {
            const row = rows.get(container.dataset.filecabinetRow);
            if (row) {
                const currentSchema = documentData.presentation.schemas?.[row.field.id];
                const field = currentSchema && currentSchema !== row.field.schema && row.field.html
                    ? native.replace(container, row.field.html) : container;
                bindField(row, field);
            }
        });
        const recovery = $('offline-recovery'); recovery.replaceChildren(); recovery.hidden = true;
        for (const row of rows.values()) if (!elements.has(row.field.id) && (row.dirty || row.pending || [...fileJobs.values()].some(job => job.rowId === row.field.id))) {
            recovery.hidden = false;
            if (!recovery.childNodes.length) recovery.append(el('h2', 'Risposte locali da recuperare'));
            if (row.field.html) {
                const template = el('div'); template.innerHTML = row.field.html;
                const container = template.querySelector('[data-filecabinet-row]');
                if (container) { recovery.append(container); bindField(row, container); }
            } else recovery.append(el('p', row.field.label + ': ' + showValue(row.value)));
        }
        native.initialize(documentData.presentation);
        updateStatus();
    }
    $('questionnaire').addEventListener('submit', event => {
        event.preventDefault(); event.stopImmediatePropagation();
        synchronize(true);
    }, true);
    $('questionnaire').addEventListener('click', event => {
        const unavailable = event.target.closest('[data-filecabinet-online-only]');
        const link = event.target.closest('a[href]');
        if (unavailable || (link && (!navigator.onLine || link.protocol === 'javascript:') && !link.getAttribute('href').startsWith('#'))) {
            event.preventDefault(); event.stopImmediatePropagation();
            notice('Questa azione richiede la versione online. Le risposte locali restano salvate.');
        }
    }, true);
    function scheduleSync() { clearTimeout(timer); timer = setTimeout(() => synchronize(), 1500); }
    async function synchronize(manual = false) {
        if (!db || !documentData || syncing || refreshing || storageFailed || saving || (!manual && authBlocked)) return;
        syncing = true;
        if (manual) { authBlocked = false; notice(''); }
        updateStatus();
        try {
            await reloadRows();
            const candidates = [...rows.values()].filter(row => row.dirty && !row.problem && row.field.editable && row.field.type !== 'file');
            if (!candidates.length && ![...fileJobs.values()].some(job => !job.problem)) return;
            const credentials = await session();
            notice('');
            for (const candidate of candidates) {
                if (storageFailed) break;
                const prepared = await db.prepare(candidate.key, owner, crypto.randomUUID());
                for (const item of prepared) updateRow(item);
                const row = prepared.find(item => item.key === candidate.key);
                if (!row) continue;
                if (!row.pending || row.problem) continue;
                updateRow(row);
                const sent = row.pending.payload;
                try {
                    const result = await request(`api/sync/${encodeURIComponent(cabinet)}/${encodeURIComponent(row.field.dossierId)}`, {
                        method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': credentials.csrf }, body: JSON.stringify(sent)
                    });
                    for (const updated of await db.accept(row.key, result)) updateRow(updated, true);
                } catch (error) {
                    if (error.status === 409 || error.status === 422 || error.status === 404) {
                        for (const updated of await db.reject(row.key, sent, error)) updateRow(updated);
                    } else throw error;
                }
                channel?.postMessage(documentKey);
            }
            for (const candidate of await fileQueue.all(documentKey)) {
                if (storageFailed) break;
                if (candidate.problem) continue;
                const job = await fileQueue.begin(candidate.key);
                if (!job) continue;
                activeUpload = job.key; fileJobs.set(job.key, job);
                if (rows.has(job.rowId)) renderFiles(rows.get(job.rowId));
                const body = new FormData();
                for (const key of ['owner', 'operation_id', 'schema', 'sha256']) body.append(key, job[key]);
                body.append('row_id', job.rowId); body.append('file', job.blob, job.name);
                try {
                    const result = await request(`api/upload/${encodeURIComponent(cabinet)}/${encodeURIComponent(job.dossierId)}`, {
                        method: 'POST', headers: { 'X-CSRF-TOKEN': credentials.csrf }, body
                    }, 120000);
                    attachments.verifyAcknowledgement(job, result);
                    const updated = await fileQueue.complete(job.key, result);
                    fileJobs.delete(job.key);
                    if (updated) updateRow(updated, true);
                } catch (error) {
                    if ([404, 409, 413, 422].includes(error.status)) {
                        const message = error.body?.errors ? Object.values(error.body.errors).flat().join(' ') : error.message;
                        const updated = await fileQueue.fail(job.key, { kind: 'upload', message, field: error.body?.field });
                        if (updated) fileJobs.set(updated.key, updated);
                    } else throw error;
                } finally {
                    activeUpload = null;
                    if (rows.has(job.rowId)) renderFiles(rows.get(job.rowId));
                }
                channel?.postMessage(documentKey);
            }
        } catch (error) {
            if ([401, 403, 419].includes(error.status)) {
                authBlocked = true;
                notice(error.status === 419 ? 'Sessione scaduta. Premi Sincronizza ora per riprovare; se necessario accedi dalla versione online.' : error.message);
            } else if (['QuotaExceededError', 'InvalidStateError', 'OfflineStorageError'].includes(error.name)) storageError(error);
            else notice('Server non raggiungibile o temporaneamente non disponibile. Le risposte restano sul dispositivo; riproveremo automaticamente.');
        } finally { syncing = false; updateStatus(); }
    }
    async function refresh() {
        if (refreshing || syncing || saving || storageFailed) return;
        refreshing = true;
        updateStatus();
        try {
            await session();
            const snapshot = await request('api/snapshot/' + encodeURIComponent(cabinet));
            if (snapshot.owner !== owner || snapshot.id !== cabinet) throw new Error('Questionario non corrispondente.');
            documentData = await db.install(snapshot);
            await reloadRows();
            notice('');
            render();
            prepareOffline();
            channel?.postMessage(documentKey);
        } catch (error) {
            if (['QuotaExceededError', 'OfflineStorageError'].includes(error.name)) storageError(error);
            else notice(error.status ? error.message : 'Download non riuscito. Riprova quando il server è raggiungibile.');
        } finally { refreshing = false; updateStatus(); }
    }
    async function exportCopy() {
        // Include even input still in memory when IndexedDB is full or a write has failed.
        let exported;
        try { exported = await db.rows(documentKey); } catch { exported = [...rows.values()]; }
        for (const row of exported) if (unsaved.has(row.field.id)) { row.value = unsaved.get(row.field.id); row.dirty = true; }
        let queued;
        try { queued = await fileQueue.all(documentKey); } catch { queued = [...fileJobs.values()]; }
        const allFiles = new Map([...queued, ...unsavedFiles.values()].map(file => [file.key, file]));
        const files = [];
        for (const file of allFiles.values()) files.push(await attachments.backup(file));
        const data = { format: 'filecabinet-offline-backup-v2', exportedAt: new Date().toISOString(), document: documentData, rows: exported, attachments: files };
        const url = URL.createObjectURL(new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' }));
        const link = el('a');
        link.href = url;
        link.download = 'filecabinet-' + cabinet.replace(/[^a-zA-Z0-9_-]/g, '_') + '.json';
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    }
    async function prepareOffline() {
        if (!('serviceWorker' in navigator)) { $('offline-ready').textContent = 'Riapertura offline non disponibile in questo browser'; return; }
        try {
            await navigator.serviceWorker.register(new URL('sw.js', base), { scope: base.pathname });
            const registration = await navigator.serviceWorker.ready;
            const worker = registration.active;
            if (worker && documentData?.presentation) await new Promise((resolve, reject) => {
                const channel = new MessageChannel();
                const timeout = setTimeout(() => reject(new Error('Cache del tema non completata.')), 20000);
                channel.port1.onmessage = event => {
                    clearTimeout(timeout); event.data.ok ? resolve() : reject(new Error(event.data.message));
                };
                worker.postMessage({ type: 'FILECABINET_CACHE_NATIVE', urls: [...(documentData.presentation.styles || []), ...(documentData.presentation.assets || [])] }, [channel.port2]);
            });
            $('offline-ready').textContent = 'Pagina disponibile offline';
        } catch (error) { console.warn('FileCabinet offline cache:', error.message); $('offline-ready').textContent = 'Pagina non ancora disponibile offline: mantienila aperta'; }
    }
    $('sync').onclick = () => synchronize(true);
    $('refresh').onclick = refresh;
    $('export').onclick = () => exportCopy().catch(storageError);
    window.addEventListener('beforeunload', event => {
        if (saving || storageFailed) { event.preventDefault(); event.returnValue = ''; }
    });
    window.addEventListener('online', () => synchronize());
    window.addEventListener('focus', () => synchronize());
    document.addEventListener('visibilitychange', () => { if (!document.hidden) synchronize(); });
    channel?.addEventListener('message', async event => {
        if (event.data !== documentKey || saving || storageFailed || !db) return;
        await reloadRows();
        for (const row of rows.values()) updateRow(row, true);
        updateStatus();
    });
    try {
        if (!cabinet || !/^[a-f0-9]{64}$/.test(owner || '')) throw new Error('Apri un fascicolo in FileCabinet e scegli “Compila offline”.');
        if (!window.isSecureContext) throw new Error('La compilazione offline richiede HTTPS (oppure localhost per sviluppo).');
        $('online').href = new URL('../filecabinets/' + encodeURIComponent(cabinet) + '/populate', base).href;
        $('online').target = '_blank';
        $('online').rel = 'noopener';
        $('online').hidden = false;
        db = await state.Database.open();
        fileQueue = new attachments.FileQueue(db);
        documentData = await db.getDocument(documentKey);
        if (documentData) {
            await reloadRows(); render();
            if (!documentData.presentation && navigator.onLine) await refresh();
        }
        else await refresh();
        prepareOffline();
        // Persistence is best effort; an export remains available even if denied.
        navigator.storage?.persist?.().catch(() => {});
        await synchronize();
        setInterval(() => { if (!document.hidden) synchronize(); }, 30000);
    } catch (error) { notice(error.message); $('status').textContent = 'Compilazione offline non disponibile'; }
}

function bootOfflineQuestionnaire() {
    const screen = document.querySelector('[data-filecabinet-offline]');
    if (!screen || screen.dataset.filecabinetStarted) return;
    screen.dataset.filecabinetStarted = 'true';
    startOfflineQuestionnaire();
}

// Safe to require from the host application's shared app.js, including in <head>.
if (document.readyState === 'loading')
    document.addEventListener('DOMContentLoaded', bootOfflineQuestionnaire, { once: true });
else
    bootOfflineQuestionnaire();

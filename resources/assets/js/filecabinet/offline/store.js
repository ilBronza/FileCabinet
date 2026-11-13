/* Shared persistence/state transitions. No network or DOM access. */
'use strict';
const clone = value => JSON.parse(JSON.stringify(value));
function fresh(documentKey, field) {
    return { key: documentKey + ':' + field.id, documentKey, field, value: field.value,
        generation: 0, dirty: false, pending: null, problem: null };
}
function edit(row, value) {
    row.value = value;
    row.generation++;
    row.dirty = true;
    if (row.problem?.kind === 'validation') row.problem = null;
    return row;
}
function prepare(row, owner, operationId) {
    if (!row.dirty || row.problem || !row.field.editable) return row;
    if (!row.pending) row.pending = { generation: row.generation, payload: {
        owner, operation_id: operationId, row_id: row.field.id,
        schema: row.field.schema, revision: row.field.revision, value: clone(row.value)
    }};
    return row;
}
function acknowledge(row, response) {
    if (row.pending?.payload.operation_id !== response.operation_id) return row;
    if (row.generation === row.pending.generation) {
        row.value = response.field.value;
        row.dirty = false;
    }
    row.field = response.field;
    row.pending = null;
    row.problem = null;
    return row;
}
function merge(row, field) {
    if (!row || (!row.dirty && !row.pending)) return fresh(row?.documentKey, field);
    // Never replace an uncertain request: it may already have committed on the server.
    if (!row.pending && (row.field.schema !== field.schema || row.field.revision !== field.revision))
        row.problem = { kind: 'conflict', message: 'Il campo è cambiato sul server.', field };
    return row;
}
function resolve(row, keepLocal) {
    const field = row.problem?.field;
    if (!field || (keepLocal && !field.editable)) return row;
    row.field = field;
    row.pending = null;
    row.problem = null;
    row.generation++;
    row.dirty = keepLocal;
    if (!keepLocal) row.value = field.value;
    return row;
}
function prepareGroup(rows, row, owner, operationId) {
    if (!row.dirty || row.problem || !row.field.editable || row.pending) return [row];
    const members = rows.filter(item => item.field.syncGroup === row.field.syncGroup && item.field.editable && item.problem?.kind !== 'removed');
    if (members.some(item => item.problem || item.pending)) return [];
    const payload = prepare(row, owner, operationId).pending.payload;
    payload.related = members.filter(item => item.key !== row.key).map(item => ({
        row_id: item.field.id, schema: item.field.schema, revision: item.field.revision, value: clone(item.value)
    }));
    for (const item of members) {
        item.dirty = true;
        item.pending = { generation: item.generation, payload: clone(payload) };
    }
    return members;
}
class Database {
    static open() {
        return new Promise((resolve, reject) => {
            const request = indexedDB.open('filecabinet-offline-v1', 2);
            request.onupgradeneeded = () => {
                if (!request.result.objectStoreNames.contains('documents'))
                    request.result.createObjectStore('documents', { keyPath: 'key' });
                if (!request.result.objectStoreNames.contains('rows')) {
                    const rows = request.result.createObjectStore('rows', { keyPath: 'key' });
                    rows.createIndex('documentKey', 'documentKey');
                }
                if (!request.result.objectStoreNames.contains('attachments')) {
                    const files = request.result.createObjectStore('attachments', { keyPath: 'key' });
                    files.createIndex('documentKey', 'documentKey');
                }
            };
            request.onerror = () => reject(request.error);
            request.onblocked = () => reject(new Error('Chiudere le altre schede del questionario e riprovare.'));
            request.onsuccess = () => {
                request.result.onversionchange = () => request.result.close();
                resolve(new Database(request.result));
            };
        });
    }
    constructor(db) { this.db = db; }
    transaction(stores, mode, action) {
        return new Promise((resolve, reject) => {
            const tx = this.db.transaction(stores, mode);
            let result;
            tx.oncomplete = () => resolve(result);
            tx.onerror = tx.onabort = () => reject(Object.assign(new Error('Accesso al database locale non riuscito.'), {
                name: 'OfflineStorageError', cause: tx.error
            }));
            action(tx, value => { result = value; });
        });
    }
    getDocument(key) {
        return this.transaction(['documents'], 'readonly', (tx, done) => {
            tx.objectStore('documents').get(key).onsuccess = e => done(e.target.result);
        });
    }
    rows(key) {
        return this.transaction(['rows'], 'readonly', (tx, done) => {
            tx.objectStore('rows').index('documentKey').getAll(key).onsuccess = e => done(e.target.result);
        });
    }
    mutate(key, fn) {
        return this.transaction(['rows'], 'readwrite', (tx, done) => {
            const store = tx.objectStore('rows');
            store.get(key).onsuccess = e => {
                if (!e.target.result) { tx.abort(); return; }
                try {
                    const row = fn(e.target.result);
                    store.put(row);
                    done(row);
                } catch { tx.abort(); }
            };
        });
    }
    updateRows(key, fn) {
        return this.transaction(['rows'], 'readwrite', (tx, done) => {
            const store = tx.objectStore('rows');
            store.get(key).onsuccess = event => {
                const row = event.target.result;
                if (!row) { tx.abort(); return; }
                store.index('documentKey').getAll(row.documentKey).onsuccess = event => {
                    try {
                        const updates = fn(event.target.result, row);
                        for (const item of updates) store.put(item);
                        done(updates);
                    } catch { tx.abort(); }
                };
            };
        });
    }
    edit(key, value) {
        return this.updateRows(key, (rows, row) => {
            edit(row, value);
            const updates = new Map([[row.key, row]]);
            const group = rows.filter(item => row.field.syncGroup && item.field.syncGroup === row.field.syncGroup);
            for (const item of group) {
                if (item.key === row.key) continue;
                if (item.problem?.kind === 'validation') { item.problem = null; updates.set(item.key, item); }
                if ((row.field.dependents || []).includes(item.field.id)) {
                    const options = item.field.optionsByValue?.[String(value)] || [];
                    if (item.value !== null && !options.some(option => option.value === String(item.value))) {
                        edit(item, null);
                        updates.set(item.key, item);
                    }
                }
            }
            const proposal = row.field.proposals;
            const target = proposal && group.find(item => item.field.id === proposal.target);
            const parent = rows.find(item => item.field.id === row.field.dependsOn);
            const proposed = proposal?.values?.[String(parent?.value)]?.[String(value)];
            if (target?.field.editable && proposed !== undefined && (target.value === null || target.value === '' ||
                Number(target.value) === Number(target.field.value))) {
                edit(target, String(proposed));
                updates.set(target.key, target);
            }
            return [...updates.values()];
        });
    }
    prepare(key, owner, operationId) {
        return this.updateRows(key, (rows, row) => row.field.syncGroup
            ? prepareGroup(rows, rows.find(item => item.key === key), owner, operationId)
            : [prepare(row, owner, operationId)]);
    }
    accept(key, response) {
        return this.updateRows(key, rows => {
            const updates = [];
            for (const field of response.fields || [response.field]) {
                const row = rows.find(item => item.field.id === field.id);
                if (!row) continue;
                if (row.pending?.payload.operation_id === response.operation_id)
                    updates.push(acknowledge(row, { operation_id: response.operation_id, field }));
                else if (!row.dirty && !row.pending) updates.push(fresh(row.documentKey, field));
            }
            return updates;
        });
    }
    reject(key, sent, error) {
        return this.updateRows(key, rows => {
            const members = rows.filter(row => row.pending?.payload.operation_id === sent.operation_id);
            const wasEdited = members.some(row => row.generation !== row.pending.generation);
            return members.map(row => {
                row.pending = null;
                row.problem = error.status === 422 && wasEdited ? null : {
                    kind: error.status === 409 ? 'conflict' : error.status === 404 ? 'removed' : 'validation',
                    message: error.body?.errors ? Object.values(error.body.errors).flat().join(' ') : error.message,
                    field: (error.body?.fields || [error.body?.field]).find(field => field?.id === row.field.id)
                };
                return row;
            });
        });
    }
    install(snapshot) {
        const key = snapshot.owner + ':' + snapshot.id;
        return this.transaction(['documents', 'rows', 'attachments'], 'readwrite', (tx, done) => {
            tx.objectStore('attachments').index('documentKey').getAll(key).onsuccess = filesEvent => {
                const pendingFiles = new Set(filesEvent.target.result.map(file => file.rowId));
                const store = tx.objectStore('rows');
                store.index('documentKey').getAll(key).onsuccess = e => {
                    const previous = new Map(e.target.result.map(row => [row.field.id, row]));
                    const sections = snapshot.sections.map(section => ({ ...section, fields: section.fields.map(field => {
                        const old = previous.get(field.id);
                        previous.delete(field.id);
                        store.put(old ? merge(old, field) : fresh(key, field));
                        return field.id;
                    }) }));
                    const removed = [];
                    for (const row of previous.values()) {
                        if (row.dirty || row.pending || pendingFiles.has(row.field.id)) {
                            row.problem = { kind: 'removed', message: 'Campo rimosso: la risposta locale è conservata nella copia esportabile.' };
                            store.put(row);
                            removed.push(row.field.id);
                        } else store.delete(row.key);
                    }
                    if (removed.length) sections.push({ id: 'removed', title: 'Risposte da recuperare', fields: removed });
                    const document = { ...snapshot, key, sections };
                    tx.objectStore('documents').put(document);
                    done(document);
                };
            };
        });
    }
}
module.exports = { fresh, edit, prepare, prepareGroup, acknowledge, merge, resolve, Database };

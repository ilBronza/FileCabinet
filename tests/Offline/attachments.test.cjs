const test = require('node:test');
const assert = require('node:assert/strict');
require('fake-indexeddb/auto');
const { File } = require('node:buffer');
const { Database } = require('../../resources/assets/js/filecabinet/offline/store.js');
const { FileQueue, createJob } = require('../../resources/assets/js/filecabinet/offline/attachments.js');
const field = { id: 'file-row', dossierId: 'dossier', type: 'file', editable: true, uploadable: true, maxFileBytes: 4096, value: null, files: [], schema: 's1', revision: 'r1' };
const snapshot = { owner: 'owner', id: 'cabinet', sections: [{ id: 'section', fields: [field] }] };
const documentKey = 'owner:cabinet';
async function reset() {
    await new Promise((resolve, reject) => {
        const request = indexedDB.deleteDatabase('filecabinet-offline-v1');
        request.onsuccess = resolve; request.onerror = () => reject(request.error);
    });
}
async function fixture() {
    await reset();
    const db = await Database.open();
    await db.install(snapshot);
    const row = (await db.rows(documentKey))[0];
    const job = await createJob(new File(['File offline\0con byte'], 'prova.txt', { type: 'text/plain' }), row, documentKey, 'owner', 'operation');
    return { db, queue: new FileQueue(db), row, job };
}
const response = job => ({ operation_id: job.operation_id, sha256: job.sha256, field: { ...field, files: [{ id: 'media', name: job.name, url: '/download' }] } });

test('upgrading the local database retains previously downloaded questionnaires and answers', async () => {
    await reset();
    const old = await new Promise((resolve, reject) => {
        const request = indexedDB.open('filecabinet-offline-v1', 1);
        request.onupgradeneeded = () => {
            request.result.createObjectStore('documents', { keyPath: 'key' });
            request.result.createObjectStore('rows', { keyPath: 'key' }).createIndex('documentKey', 'documentKey');
        };
        request.onsuccess = () => resolve(request.result); request.onerror = () => reject(request.error);
    });
    await new Promise(resolve => {
        const tx = old.transaction(['documents', 'rows'], 'readwrite');
        tx.objectStore('documents').put({ key: documentKey, title: 'Copia precedente' });
        tx.objectStore('rows').put({ key: 'old-answer', documentKey, value: 'Risposta precedente' });
        tx.oncomplete = resolve;
    });
    old.close();
    const db = await Database.open();
    try {
        assert.equal((await db.getDocument(documentKey)).title, 'Copia precedente');
        assert.equal((await db.rows(documentKey))[0].value, 'Risposta precedente');
        assert.deepEqual(await new FileQueue(db).all(documentKey), []);
    } finally { db.db.close(); }
});

test('queued attachment bytes survive a database reopen and remain scoped to their user and questionnaire', async () => {
    const { db, queue, job } = await fixture();
    await queue.add(job); db.db.close();
    const reopened = await Database.open();
    try {
        const files = new FileQueue(reopened);
        const saved = (await files.all(documentKey))[0];
        assert.equal(await saved.blob.text(), 'File offline\0con byte');
        assert.equal(saved.sha256, job.sha256);
        assert.equal(saved.name, 'prova.txt');
        assert.deepEqual(await files.all('another-owner:cabinet'), []);
        assert.deepEqual(await files.all('owner:another-cabinet'), []);
    } finally { reopened.db.close(); }
});

test('an uncertain upload retains its bytes until the matching content and operation are acknowledged', async () => {
    const { db, queue, job } = await fixture();
    try {
        await queue.add(job); await queue.begin(job.key);
        await assert.rejects(queue.remove(job.key));
        await assert.rejects(queue.complete(job.key, { ...response(job), sha256: 'wrong' }));
        assert.equal((await queue.all(documentKey)).length, 1);
        await queue.complete(job.key, response(job));
        assert.deepEqual(await queue.all(documentKey), []);
        assert.equal((await db.rows(documentKey))[0].field.files[0].id, 'media');
    } finally { db.db.close(); }
});

test('replaying an older receipt keeps other attachments already confirmed for the same field', async () => {
    const { db, queue, job } = await fixture();
    try {
        const second = { ...job, key: job.key + '-two', operation_id: 'two' };
        await queue.add(job); await queue.add(second);
        await queue.complete(second.key, { ...response(second), field: { ...field, files: [{ id: 'first' }, { id: 'second' }] } });
        await queue.complete(job.key, { ...response(job), field: { ...field, files: [{ id: 'first' }] } });
        assert.deepEqual((await db.rows(documentKey))[0].field.files.map(file => file.id), ['first', 'second']);
    } finally { db.db.close(); }
});

test('refreshing a deleted question keeps its queued file visible for local recovery', async () => {
    const { db, queue, job } = await fixture();
    try {
        await queue.add(job);
        const document = await db.install({ ...snapshot, sections: [] });
        assert.deepEqual(document.sections[0].fields, ['file-row']);
        assert.equal((await db.rows(documentKey))[0].problem.kind, 'removed');
        assert.equal(await (await queue.all(documentKey))[0].blob.text(), 'File offline\0con byte');
        await queue.remove(job.key);
        await db.install({ ...snapshot, sections: [] });
        assert.deepEqual(await db.rows(documentKey), []);
    } finally { db.db.close(); }
});

test('a definitive rejection can be retried with the updated field without losing the file', async () => {
    const { db, queue, job } = await fixture();
    try {
        await queue.add(job); await queue.begin(job.key);
        await queue.fail(job.key, { message: 'Campo modificato', field: { ...field, schema: 's2' } });
        await queue.retry(job.key, { ...field, schema: 's2' }, 'new-operation');
        const retry = (await queue.all(documentKey))[0];
        assert.equal(retry.schema, 's2'); assert.equal(retry.operation_id, 'new-operation');
        assert.equal(retry.sha256, job.sha256); assert.equal(retry.attempted, false);
        assert.equal(await retry.blob.text(), 'File offline\0con byte');
    } finally { db.db.close(); }
});

test('files above the configured limit are rejected before they enter the local queue', async () => {
    const { db, queue, row } = await fixture();
    try {
        await assert.rejects(createJob(new File([new Uint8Array(5000)], 'grande.pdf'), row, documentKey, 'owner', 'big'), /dimensione massima/);
        assert.deepEqual(await queue.all(documentKey), []);
    } finally { db.db.close(); }
});

test('a quota failure aborts the queue transaction and leaves the original file available to the caller', async () => {
    const { db, queue, job } = await fixture();
    const add = IDBObjectStore.prototype.add;
    try {
        IDBObjectStore.prototype.add = function () { throw new DOMException('Full disk', 'QuotaExceededError'); };
        await assert.rejects(queue.add(job));
        assert.deepEqual(await queue.all(documentKey), []);
        assert.equal(await job.blob.text(), 'File offline\0con byte');
    } finally { IDBObjectStore.prototype.add = add; db.db.close(); }
});

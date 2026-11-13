'use strict';

async function createJob(file, row, documentKey, owner, operationId) {
    if (!row.field.uploadable) throw new Error('Questo campo non consente allegati offline.');
    if (file.size > row.field.maxFileBytes) throw new Error(`Il file “${file.name}” supera la dimensione massima consentita.`);
    const digest = await crypto.subtle.digest('SHA-256', await file.arrayBuffer());
    return {
        key: documentKey + ':' + operationId, documentKey, rowKey: row.key,
        rowId: row.field.id, dossierId: row.field.dossierId, owner, operation_id: operationId,
        schema: row.field.schema, sha256: [...new Uint8Array(digest)].map(byte => byte.toString(16).padStart(2, '0')).join(''),
        name: file.name, type: file.type, size: file.size, lastModified: file.lastModified,
        blob: file, attempted: false, problem: null, createdAt: Date.now(),
    };
}

function verifyAcknowledgement(job, response) {
    if (response.operation_id !== job.operation_id || response.sha256 !== job.sha256 || response.field?.id !== job.rowId || response.field?.dossierId !== job.dossierId)
        throw new Error('La conferma del caricamento non corrisponde al file locale.');
}

class FileQueue {
    constructor(database) { this.database = database; }
    all(documentKey) {
        return this.database.transaction(['attachments'], 'readonly', (tx, done) => {
            tx.objectStore('attachments').index('documentKey').getAll(documentKey).onsuccess = event => done(event.target.result);
        });
    }
    add(job) {
        return this.database.transaction(['rows', 'attachments'], 'readwrite', (tx, done) => {
            tx.objectStore('rows').get(job.rowKey).onsuccess = event => {
                if (!event.target.result?.field.uploadable) { tx.abort(); return; }
                try { tx.objectStore('attachments').add(job); done(job); }
                catch { tx.abort(); }
            };
        });
    }
    change(key, fn) {
        return this.database.transaction(['attachments'], 'readwrite', (tx, done) => {
            const store = tx.objectStore('attachments');
            store.get(key).onsuccess = event => {
                const job = event.target.result;
                if (!job) { done(null); return; }
                try { fn(job); store.put(job); done(job); } catch { tx.abort(); }
            };
        });
    }
    begin(key) { return this.change(key, job => { job.attempted = true; }); }
    fail(key, problem) { return this.change(key, job => { job.problem = problem; }); }
    retry(key, field, operationId) {
        return this.change(key, job => {
            if (!field.uploadable) throw new Error('Campo non modificabile.');
            job.schema = field.schema;
            job.operation_id = operationId;
            job.attempted = false;
            job.problem = null;
        });
    }
    remove(key) {
        return this.database.transaction(['attachments'], 'readwrite', (tx, done) => {
            const store = tx.objectStore('attachments');
            store.get(key).onsuccess = event => {
                const job = event.target.result;
                // An interrupted request may already have committed. Recover its receipt first.
                if (job?.attempted && !job.problem) { tx.abort(); return; }
                store.delete(key);
                done(true);
            };
        });
    }
    complete(key, response) {
        return this.database.transaction(['rows', 'attachments'], 'readwrite', (tx, done) => {
            const files = tx.objectStore('attachments');
            files.get(key).onsuccess = event => {
                const job = event.target.result;
                if (!job) { done(null); return; }
                try { verifyAcknowledgement(job, response); } catch { tx.abort(); return; }
                const rows = tx.objectStore('rows');
                rows.get(job.rowKey).onsuccess = event => {
                    const row = event.target.result;
                    try {
                        if (row) {
                            // Receipt replays can arrive after another append. Retain both known attachments.
                            const media = new Map([...(row.field.files || []), ...(response.field.files || [])].map(file => [file.id, file]));
                            row.field = { ...response.field, files: [...media.values()] };
                            rows.put(row);
                        }
                        files.delete(key);
                        done(row || null);
                    } catch { tx.abort(); }
                };
            };
        });
    }
}

function backup(job) {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onerror = () => reject(reader.error);
        reader.onload = () => {
            const { blob, ...metadata } = job;
            resolve({ ...metadata, dataUrl: reader.result });
        };
        reader.readAsDataURL(job.blob);
    });
}

module.exports = { createJob, verifyAcknowledgement, FileQueue, backup };

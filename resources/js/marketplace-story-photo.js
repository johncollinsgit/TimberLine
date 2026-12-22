const day = 24 * 60 * 60 * 1000;
const types = {jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', webp: 'image/webp'};
const maxBytes = 4 * 1024 * 1024;
let database;

function openPhotos() {
    if (!database) {
        database = new Promise((resolve, reject) => {
            const request = indexedDB.open('marketplace-story-draft-photos', 1);
            request.onupgradeneeded = () => {
                const photos = request.result.createObjectStore('photos', {keyPath: 'id'});
                photos.createIndex('expires', 'expires');
            };
            request.onblocked = () => reject(new Error('Photo storage is unavailable'));
            request.onerror = () => reject(request.error);
            request.onsuccess = () => resolve(request.result);
        });
    }
    return database;
}

async function withPhotos(mode, use) {
    const db = await openPhotos();
    return new Promise((resolve, reject) => {
        const transaction = db.transaction('photos', mode);
        const result = use(transaction.objectStore('photos'));
        transaction.oncomplete = () => resolve(result?.result);
        transaction.onabort = () => reject(transaction.error);
    });
}

const expiresAt = record => record.expires <= Date.now();
const privateKey = reference => crypto.subtle.importKey(
    'raw', Uint8Array.from(atob(reference.secret), char => char.charCodeAt(0)),
    'AES-GCM', false, ['encrypt', 'decrypt'],
);
const parameters = (scope, id, iv) => ({name: 'AES-GCM', iv, additionalData: new TextEncoder().encode(scope + ':' + id)});

export function newPhotoReference() {
    return {
        id: crypto.randomUUID(),
        secret: btoa(String.fromCharCode(...crypto.getRandomValues(new Uint8Array(32)))),
    };
}

export async function keepPhoto(scope, reference, file) {
    const type = file.type || types[file.name.split('.').pop().toLowerCase()];
    if (!Object.values(types).includes(type) || !file.size || file.size > maxBytes) throw new Error('Unsupported draft photo');
    const iv = crypto.getRandomValues(new Uint8Array(12));
    const bytes = await crypto.subtle.encrypt(parameters(scope, reference.id, iv), await privateKey(reference), await file.arrayBuffer());
    await withPhotos('readwrite', photos => photos.put({id: reference.id, type, iv, bytes, expires: Date.now() + day}));
}

export async function loadPhoto(scope, reference) {
    const record = await withPhotos('readonly', photos => photos.get(reference.id));
    if (!record || expiresAt(record)) return;
    const bytes = await crypto.subtle.decrypt(parameters(scope, reference.id, record.iv), await privateKey(reference), record.bytes);
    return new File([bytes], 'photo.' + record.type.split('/')[1].replace('jpeg', 'jpg'), {type: record.type});
}

export const forgetPhoto = reference => reference && withPhotos('readwrite', photos => photos.delete(reference.id)).catch(() => {});

export function prunePhotos() {
    return withPhotos('readwrite', photos => {
        const expired = photos.index('expires').openKeyCursor(IDBKeyRange.upperBound(Date.now()));
        expired.onsuccess = () => {
            const row = expired.result;
            if (row) {
                photos.delete(row.primaryKey);
                row.continue();
            }
        };
    }).catch(() => {});
}

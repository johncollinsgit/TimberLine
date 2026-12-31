const CACHE = 'everbranch-collins-field-88082692be59a7d6';
const ASSETS = ["/field-collins/assets/CrewMapScreen-6NFAjwvW.css","/field-collins/assets/CrewMapScreen-D_ieN7Ww.js","/field-collins/assets/base-OPr6JDFU.js","/field-collins/assets/base-Pz1fvtUK.js","/field-collins/assets/dist-YNvqDffm.js","/field-collins/assets/index-Ber28ZP_.css","/field-collins/assets/index-DxYgp1OF.js","/field-collins/assets/maplibre-gl-worker-rAGZGcJB.js","/field-collins/assets/native-C7grbkoN.js","/field-collins/assets/native-CfaCoCPd.js","/field-collins/assets/pdf-C3XBPKLk.js","/field-collins/assets/pdf.worker.min-CjEcRF4W.js","/field-collins/assets/preload-helper-ZiNyG9Lo.js","/field-collins/assets/web-B5SyWDaV.js","/field-collins/assets/web-B8_oK9mX.js","/field-collins/assets/web-Bsyxwiv2.js","/field-collins/assets/web-CxF7b4Fe.js","/field-collins/assets/web-CxQ_hbUw.js","/field-collins/assets/web-DRb_HUpZ.js","/field-collins/brand/collins-192.png","/field-collins/brand/collins-512.png","/field-collins/brand/collins-thunder.mp3","/field-collins/brand/everbranch-field-icon.svg","/field-collins/brand/everbranch-lockup.svg","/field-collins/brand/everbranch-mark.png","/field-collins/brand/evergrove-signature.mp4","/field-collins/brand/field-192.png","/field-collins/brand/field-512.png","/field-collins/brand/field-adaptive-foreground.svg","/field-collins/favicon.svg","/field-collins/icons.svg","/field-collins/index.html","/field-collins/manifest.webmanifest","/field-collins/sample/assets/job-complete.png","/field-collins/sample/assets/job-inspection.jpg","/field-collins/sample/assets/job-panel.png","/field-collins/sample/assets/job-work.jpg"];
self.addEventListener('install', event => event.waitUntil(caches.open(CACHE).then(cache => cache.addAll(ASSETS))));
self.addEventListener('message', event => { if(event.data?.type === 'SKIP_WAITING') self.skipWaiting(); });
self.addEventListener('activate', event => event.waitUntil(caches.keys().then(async keys => { for(const key of keys) if(key.startsWith('everbranch-collins-field-') && key !== CACHE) await caches.delete(key); await self.clients.claim(); })));
self.addEventListener('fetch', event => { const url = new URL(event.request.url); if(event.request.method !== 'GET' || url.origin !== self.location.origin || !url.pathname.startsWith('/field-collins/')) return; if(event.request.mode === 'navigate') { event.respondWith(fetch(event.request, {cache:'no-store'}).catch(() => caches.open(CACHE).then(cache => cache.match('/field-collins/index.html')))); return; } if(!ASSETS.includes(url.pathname)) return; event.respondWith(caches.open(CACHE).then(async cache => (await cache.match(event.request)) || fetch(event.request))); });
// Appended to the cache worker. Notification data never supplies a URL.
self.addEventListener('push', event => {
  let data
  try { data = event.data?.json() } catch { data = null }
  const valid = ['message', 'alert', 'test'].includes(data?.kind)
  const target = valid ? { kind: data.kind, id: data.id, workspace: data.workspace, viewer: data.viewer } : {}
  event.waitUntil(Promise.all([
    self.registration.showNotification('Everbranch Field', {
      body: valid && typeof data.body === 'string' ? data.body : 'Open Field to see your updates.',
      tag: valid ? data.tag : 'field-update', data: target, icon: '/field-collins/brand/field-192.png',
    }),
    self.navigator.setAppBadge?.().catch(() => {}),
    self.clients.matchAll({type: 'window'}).then(windows => {
      for (const client of windows) client.postMessage({ type: 'FIELD_CHANGED', target })
    }).catch(() => {}),
  ]))
})
self.addEventListener('notificationclick', event => {
  event.notification.close()
  event.waitUntil((async () => {
    const target = event.notification.data || {}
    const windows = await self.clients.matchAll({type: 'window'})
    const existing = windows.find(client => new URL(client.url).pathname === '/field-collins/')
    if (existing) {
      await existing.focus()
      existing.postMessage({ type: 'FIELD_OPEN', target })
      return
    }
    await self.clients.openWindow('/field-collins/#notice=' + encodeURIComponent(JSON.stringify(target)))
  })())
})

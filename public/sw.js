// Service worker minimal : rend le site installable, sans cache (les pages restent toujours à jour)
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));
self.addEventListener('fetch', () => {});

// service-worker.js
const CACHE_NAME = 'learnng-cache-v1';
const STATIC_ASSETS = [
  '/',
  '/index.php',
  '/lessons.php',
  '/enrolled-courses.php',
  '/assets/css/style.css',     // ← add your main CSS
  '/assets/js/main.js',        // ← if you have any
  'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css'
];

// Install event – cache core assets
self.addEventListener('install', event => {
  event.waitUntil(
    caches.open(CACHE_NAME).then(cache => {
      return cache.addAll(STATIC_ASSETS);
    })
  );
  // Skip waiting so new SW activates immediately
  self.skipWaiting();
});

// Activate event – clean old caches
self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys().then(cacheNames => {
      return Promise.all(
        cacheNames.filter(name => name !== CACHE_NAME)
          .map(name => caches.delete(name))
      );
    })
  );
  // Take control of all clients immediately
  self.clients.claim();
});

// Fetch event – serve from cache first, then network
self.addEventListener('fetch', event => {
  // Skip non-GET requests and browser chrome requests
  if (event.request.method !== 'GET' || 
      event.request.url.includes('browser-sync') || 
      event.request.url.includes('chrome-extension')) {
    return;
  }

  event.respondWith(
    caches.match(event.request).then(cachedResponse => {
      // Return cached response if found
      if (cachedResponse) {
        return cachedResponse;
      }

      // Otherwise fetch from network
      return fetch(event.request).then(networkResponse => {
        // Don't cache non-successful responses or non-cacheable content
        if (!networkResponse || networkResponse.status !== 200 || 
            networkResponse.type !== 'basic' || 
            networkResponse.url.includes('?')) {
          return networkResponse;
        }

        // Clone and cache successful responses
        const responseToCache = networkResponse.clone();
        caches.open(CACHE_NAME).then(cache => {
          cache.put(event.request, responseToCache);
        });

        return networkResponse;
      }).catch(() => {
        // Fallback for offline HTML pages (optional)
        if (event.request.mode === 'navigate') {
          return caches.match('/index.php');
        }
      });
    })
  );
});

const CACHE_NAME = 'learnng-v1';
const urlsToCache = [
    '/',
    '/styles/main.css',
    '/scripts/app.js',
    '/assets/logo.png'
];

self.addEventListener('install', event => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then(cache => {
                return cache.addAll(urlsToCache);
            })
    );
});

self.addEventListener('fetch', event => {
    event.respondWith(
        caches.match(event.request)
            .then(response => {
                if (response) {
                    return response;
                }
                
                return fetch(event.request).then(
                    response => {
                        if (!response || response.status !== 200 || response.type !== 'basic') {
                            return response;
                        }
                        
                        const responseToCache = response.clone();
                        caches.open(CACHE_NAME)
                            .then(cache => {
                                cache.put(event.request, responseToCache);
                            });
                        
                        return response;
                    }
                ).catch(() => {
                    // Return offline page or cached response
                    if (event.request.headers.get('accept').includes('text/html')) {
                        return caches.match('/offline.html');
                    }
                });
            })
    );
});

self.addEventListener('activate', event => {
    event.waitUntil(
        caches.keys().then(cacheNames => {
            return Promise.all(
                cacheNames.map(cacheName => {
                    if (cacheName !== CACHE_NAME) {
                        return caches.delete(cacheName);
                    }
                })
            );
        })
    );
});

// Background sync for offline actions
self.addEventListener('sync', event => {
    if (event.tag === 'sync-notes') {
        event.waitUntil(syncNotes());
    }
});

async function syncNotes() {
    const db = await openDB();
    const notes = await db.getAll('notes');
    
    for (const note of notes) {
        try {
            await fetch('/api/save-note', {
                method: 'POST',
                body: JSON.stringify(note)
            });
            await db.delete('notes', note.id);
        } catch (err) {
            console.error('Sync failed:', err);
        }
    }
}
// sw.js - Service Worker لـ PWA
const CACHE_NAME = 'waei-v1';
const urlsToCache = [
    '/',
    '/index.html',
    '/Dashboard.html',
    '/Library.html',
    '/Login.html',
    '/Register.html',
    '/manifest.json',
    '/icons/icon-72x72.png',
    '/icons/icon-192x192.png',
    '/icons/icon-512x512.png'
];

// تثبيت Service Worker
self.addEventListener('install', function(event) {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then(function(cache) {
                console.log('✅ تم فتح الكاش');
                return cache.addAll(urlsToCache);
            })
            .catch(function(error) {
                console.warn('⚠️ فشل في تخزين بعض الملفات:', error);
            })
    );
});

// تفعيل Service Worker
self.addEventListener('activate', function(event) {
    event.waitUntil(
        caches.keys().then(function(cacheNames) {
            return Promise.all(
                cacheNames.map(function(cacheName) {
                    if (cacheName !== CACHE_NAME) {
                        console.log('🗑️ حذف الكاش القديم:', cacheName);
                        return caches.delete(cacheName);
                    }
                })
            );
        })
    );
});

// اعتراض الطلبات
self.addEventListener('fetch', function(event) {
    // تجاهل طلبات API
    if (event.request.url.includes('/api/')) {
        event.respondWith(fetch(event.request));
        return;
    }
    
    // تجاهل طلبات storage
    if (event.request.url.includes('/storage/')) {
        event.respondWith(fetch(event.request));
        return;
    }
    
    // تجاهل طلبات assets/sounds
    if (event.request.url.includes('/assets/')) {
        event.respondWith(fetch(event.request));
        return;
    }
    
    event.respondWith(
        caches.match(event.request)
            .then(function(response) {
                // إذا وجد في الكاش، أعده
                if (response) {
                    return response;
                }
                
                // وإلا، جلب من الشبكة
                return fetch(event.request)
                    .then(function(response) {
                        // التحقق من صحة الاستجابة
                        if (!response || response.status !== 200 || response.type !== 'basic') {
                            return response;
                        }
                        
                        // نسخ الاستجابة للكاش
                        var responseToCache = response.clone();
                        caches.open(CACHE_NAME)
                            .then(function(cache) {
                                cache.put(event.request, responseToCache);
                            });
                        
                        return response;
                    })
                    .catch(function(error) {
                        console.warn('⚠️ فشل في جلب:', event.request.url, error);
                        // يمكن عرض صفحة Offline هنا
                    });
            })
    );
});
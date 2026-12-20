// Global CSRF Token Helper
// Ensures all fetch requests include CSRF token
(function () {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

    if (!csrfToken) {
        console.warn('CSRF token not found in meta tag');
        return;
    }

    // Store original fetch
    const originalFetch = window.fetch;

    // Override fetch to automatically include CSRF token for non-GET requests
    window.fetch = function (url, options = {}) {
        const method = (options.method || 'GET').toUpperCase();

        // Add CSRF token for state-changing methods
        if (['POST', 'PUT', 'PATCH', 'DELETE'].includes(method)) {
            options.headers = options.headers || {};

            // Only add if not already present
            if (!options.headers['X-CSRF-TOKEN'] && !options.headers['x-csrf-token']) {
                if (options.headers instanceof Headers) {
                    options.headers.set('X-CSRF-TOKEN', csrfToken);
                } else {
                    options.headers['X-CSRF-TOKEN'] = csrfToken;
                }
            }
        }

        return originalFetch(url, options);
    };

    // Also expose a helper function for manual use
    window.getCsrfToken = function () {
        return csrfToken;
    };
})();

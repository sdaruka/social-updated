import axios from 'axios';

// Create a configured instance of axios
const apiClient = axios.create({
    baseURL: '/api/v1',
    timeout: 10000,
    headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json'
    }
});

// Request Interceptor
apiClient.interceptors.request.use(config => {
    // 1. Bearer Token (for API Auth)
    const token = localStorage.getItem('token') || sessionStorage.getItem('token');
    if (token) {
        config.headers['Authorization'] = `Bearer ${token}`;
    }

    // 2. CSRF Token (for Laravel Sanctum Cookie Auth)
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
    if (csrfToken) {
        config.headers['X-CSRF-TOKEN'] = csrfToken;
    }

    return config;
}, error => {
    return Promise.reject(error);
});

// Response Interceptor
apiClient.interceptors.response.use(
    response => response,
    error => {
        // Standardized Error Handling
        if (error.response) {
            switch (error.response.status) {
                case 401:
                    // Clear Auth State to prevent loop
                    localStorage.removeItem('token');
                    localStorage.removeItem('user');
                    sessionStorage.removeItem('token');
                    sessionStorage.removeItem('user');

                    // Redirect to login if unauthorized
                    if (window.location.pathname !== '/login') {
                        window.location.href = '/login';
                    }
                    break;
                case 403:
                    console.error('Permission denied');
                    break;
                // Add other status codes as needed
            }
        }
        return Promise.reject(error);
    }
);

export default apiClient;

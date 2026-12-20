import './bootstrap';
import { createApp } from 'vue';
import { registerSW } from 'virtual:pwa-register';

// Register PWA Service Worker
const updateSW = registerSW({
    onNeedRefresh() { },
    onOfflineReady() { },
})

// SW registration is handled by registerSW from virtual:pwa-register
import { createPinia } from 'pinia';
import router from './router';
import vuetify from './plugins/vuetify';
import App from './App.vue';

// Initialize Vue App
const app = createApp(App);
const pinia = createPinia();

app.use(pinia);
app.use(router);
app.use(vuetify);

// Initialize Auth
import { useAuthStore } from '@/store/auth';
const authStore = useAuthStore();

// Only mount after auth check
const mountApp = async () => {
    await authStore.initializeAuth();

    if (document.getElementById('app')) {
        app.mount('#app');
    }
}

mountApp();

// Legacy helpers (can be phased out once everything is in Vue)
import './csrf-helper';
import * as bootstrap from 'bootstrap';
window.bootstrap = bootstrap;

// Alpine.js Setup
import Alpine from 'alpinejs';
import aiProvider from './ai-settings';

window.Alpine = Alpine;
Alpine.data('aiProvider', aiProvider);
Alpine.start();

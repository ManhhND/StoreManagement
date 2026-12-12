import 'bulma/css/bulma.css';
import '@fortawesome/fontawesome-free/css/all.css';
import { createPinia } from 'pinia';
import { createApp, markRaw } from 'vue';
import App from './App.vue';
import { configureClient } from './api/client';
import router from './router';
import { useAuthStore } from './stores/auth';

const app = createApp(App);
const pinia = createPinia();

// Stores can navigate (auth.logout() → /login) without importing the router.
pinia.use(() => ({ router: markRaw(router) }));

// Any 401 outside the session check: the session expired, go sign in again.
configureClient({
    onUnauthorized() {
        useAuthStore(pinia).clear();
        const current = router.currentRoute.value;
        if (current.name !== 'login') {
            router.push({ name: 'login', query: { redirect: current.fullPath } });
        }
    },
});

app.use(pinia);
app.use(router);
app.mount('#app');

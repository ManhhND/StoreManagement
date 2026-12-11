// Placeholder entry from wave 0 so `npm run build` works.
// Ticket W2 replaces this with the real Vue 3 app (router, Pinia, layout).
import 'bulma/css/bulma.css';
import '@fortawesome/fontawesome-free/css/all.css';
import { createApp, h } from 'vue';

createApp({
    render: () => h('section', { class: 'section' }, [h('h1', { class: 'title' }, 'StoreManagement')]),
}).mount('#app');

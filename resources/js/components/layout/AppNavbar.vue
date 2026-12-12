<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
const route = useRoute();

/** Items with `prefix` stay highlighted on their sub-pages (e.g. /invoices/12). */
const isUnder = (item) => item.prefix === true && route.path.startsWith(`${item.to}/`);

const adminItems = computed(() =>
    [
        { to: '/sale', icon: 'fas fa-shopping-cart', label: 'Sale' },
        { to: '/products', icon: 'fas fa-cube', label: 'Product' },
        { to: '/product-types', icon: 'fas fa-list-ul', label: 'Product Type' },
        { to: '/invoices', icon: 'fas fa-file-invoice', label: 'Invoice', prefix: true },
        { to: '/users', icon: 'fas fa-user', label: 'User', adminOnly: true },
        { to: '/customers', icon: 'fas fa-users', label: 'Customer' },
        { to: '/vendors', icon: 'fas fa-industry', label: 'Vendor' },
    ].filter((item) => !item.adminOnly || auth.isAdmin),
);
</script>

<template>
    <aside class="column is-2 aside app-navbar">
        <nav class="menu" aria-label="Main menu">
            <p class="menu-label"><b>GENERAL</b></p>
            <ul class="menu-list">
                <li>
                    <router-link to="/" exact-active-class="is-active" active-class="">
                        <span class="icon is-small" aria-hidden="true"><i class="fas fa-chalkboard"></i></span>
                        Dashboard
                    </router-link>
                </li>
            </ul>
            <p class="menu-label"><b>Administration</b></p>
            <ul class="menu-list">
                <li v-for="item in adminItems" :key="item.to">
                    <router-link :to="item.to" :class="{ 'is-active': isUnder(item) }">
                        <span class="icon is-small" aria-hidden="true"><i :class="item.icon"></i></span>
                        {{ item.label }}
                    </router-link>
                </li>
            </ul>
        </nav>
    </aside>
</template>

<style scoped>
.app-navbar {
    background-color: yellow;
}
@media screen and (min-width: 769px) {
    .app-navbar {
        min-height: calc(100vh - 3.25rem - 36px);
    }
}
.menu-label {
    color: #363636;
}
.menu-list .icon {
    margin-right: 0.25em;
}
</style>

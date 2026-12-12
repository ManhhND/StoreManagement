<script setup>
import { ref } from 'vue';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
const menuOpen = ref(false);
const dropdownOpen = ref(false);
const loggingOut = ref(false);

async function logout() {
    loggingOut.value = true;
    dropdownOpen.value = false;
    try {
        await auth.logout();
    } finally {
        loggingOut.value = false;
    }
}
</script>

<template>
    <header class="hero is-light">
        <div class="hero-head">
            <nav class="navbar has-shadow is-dark app-header" role="navigation" aria-label="main navigation">
                <div class="navbar-brand">
                    <router-link to="/" class="navbar-item app-brand" active-class="" exact-active-class="" aria-label="QLBH home">
                        <span class="icon" aria-hidden="true"><i class="fas fa-store"></i></span>
                        <strong>QLBH</strong>
                    </router-link>
                    <a
                        role="button"
                        class="navbar-burger"
                        :class="{ 'is-active': menuOpen }"
                        aria-label="menu"
                        :aria-expanded="menuOpen"
                        @click="menuOpen = !menuOpen"
                    >
                        <span aria-hidden="true"></span>
                        <span aria-hidden="true"></span>
                        <span aria-hidden="true"></span>
                    </a>
                </div>

                <div class="navbar-menu" :class="{ 'is-active': menuOpen }">
                    <div class="navbar-end">
                        <div
                            class="navbar-item has-dropdown is-hoverable"
                            :class="{ 'is-active': dropdownOpen }"
                            data-testid="user-menu"
                        >
                            <a class="navbar-link" @click="dropdownOpen = !dropdownOpen">
                                <span class="icon is-medium" aria-hidden="true"><i class="fas fa-user-circle fa-lg"></i></span>
                                <span data-testid="user-greeting">Hi, {{ auth.user?.name }}</span>
                            </a>

                            <div class="navbar-dropdown is-right">
                                <router-link to="/profile" class="navbar-item" @click="dropdownOpen = false">
                                    <span class="icon is-small" aria-hidden="true"><i class="fas fa-user-circle"></i></span>
                                    <span>Profile</span>
                                </router-link>
                                <hr class="navbar-divider" />
                                <a class="navbar-item" role="button" :aria-disabled="loggingOut" @click="logout">
                                    <span class="icon is-small" aria-hidden="true"><i class="fas fa-sign-out-alt"></i></span>
                                    <span>Logout</span>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </nav>
        </div>
    </header>
</template>

<style scoped>
/* Old header: dark navbar, background #333 (Bulma is-dark handles text and hover colors). */
.app-header {
    background-color: #333;
}
.app-brand .icon,
.navbar-link .icon,
.navbar-dropdown .icon {
    margin-right: 0.5em;
}
</style>

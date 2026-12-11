<script setup>
import AppFooter from '@/components/layout/AppFooter.vue';
import AppHeader from '@/components/layout/AppHeader.vue';
import AppNavbar from '@/components/layout/AppNavbar.vue';
</script>

<template>
    <div>
        <AppHeader />
        <div class="wrapper">
            <div class="columns app-columns">
                <AppNavbar />
                <main class="column main">
                    <div class="app-main">
                        <router-view />
                    </div>
                </main>
            </div>
        </div>
        <AppFooter />
    </div>
</template>

<style scoped>
.app-columns {
    margin: 0;
}
.app-main {
    padding: 5px;
}
</style>

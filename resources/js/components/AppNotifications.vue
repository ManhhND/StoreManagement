<script setup>
import { useNotifications } from '@/composables/useNotifications';

const { notifications, dismiss } = useNotifications();
</script>

<template>
    <div class="app-notifications" aria-live="polite">
        <div
            v-for="item in notifications"
            :key="item.id"
            class="notification"
            :class="`is-${item.type}`"
            :role="item.type === 'danger' ? 'alert' : 'status'"
            data-testid="app-notification"
        >
            <button type="button" class="delete" aria-label="Dismiss" @click="dismiss(item.id)"></button>
            {{ item.message }}
        </div>
    </div>
</template>

<style scoped>
.app-notifications {
    /* Bottom-right so toasts do not cover the header, Add button or row actions. */
    position: fixed;
    bottom: 3rem;
    right: 1rem;
    z-index: 100;
    width: 22rem;
    max-width: calc(100vw - 2rem);
}
.notification {
    box-shadow: 0 0.5em 1em -0.125em rgba(10, 10, 10, 0.2);
}
</style>

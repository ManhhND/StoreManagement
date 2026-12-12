<script setup>
/** Delete confirmation dialog (replaces window.confirm). */
defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, default: 'Confirm delete' },
    message: { type: String, default: 'Are you sure you want to delete this item?' },
    busy: { type: Boolean, default: false },
    confirmLabel: { type: String, default: 'Delete' },
});

const emit = defineEmits(['confirm', 'cancel']);
</script>

<template>
    <div v-if="open" class="modal is-active">
        <div class="modal-background" @click="!busy && emit('cancel')"></div>
        <div class="modal-card" role="alertdialog" aria-modal="true" :aria-label="title">
            <header class="modal-card-head">
                <p class="modal-card-title">{{ title }}</p>
                <button type="button" class="delete" aria-label="close" :disabled="busy" @click="emit('cancel')"></button>
            </header>
            <section class="modal-card-body">
                <slot>{{ message }}</slot>
            </section>
            <footer class="modal-card-foot">
                <button type="button" class="button is-danger" :class="{ 'is-loading': busy }" :disabled="busy" @click="emit('confirm')">
                    {{ confirmLabel }}
                </button>
                <button type="button" class="button" :disabled="busy" @click="emit('cancel')">Cancel</button>
            </footer>
        </div>
    </div>
</template>

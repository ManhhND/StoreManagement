<script setup>
import { onBeforeUnmount, watch } from 'vue';

/**
 * Bulma modal-card wrapping a <form>. Enter in an input submits.
 * Emits `submit` (the parent saves) and `close` (X, Cancel, background, Esc).
 */
const props = defineProps({
    title: { type: String, required: true },
    open: { type: Boolean, default: false },
    saving: { type: Boolean, default: false },
    submitLabel: { type: String, default: 'Save' },
    cancelLabel: { type: String, default: 'Cancel' },
});

const emit = defineEmits(['submit', 'close']);

function close() {
    if (!props.saving) {
        emit('close');
    }
}

function onKeydown(event) {
    if (event.key === 'Escape') {
        close();
    }
}

watch(
    () => props.open,
    (open) => {
        if (open) {
            document.addEventListener('keydown', onKeydown);
        } else {
            document.removeEventListener('keydown', onKeydown);
        }
    },
    { immediate: true },
);

onBeforeUnmount(() => document.removeEventListener('keydown', onKeydown));
</script>

<template>
    <div v-if="open" class="modal is-active">
        <div class="modal-background" @click="close"></div>
        <form class="modal-card" role="dialog" aria-modal="true" :aria-label="title" novalidate @submit.prevent="emit('submit')">
            <header class="modal-card-head">
                <p class="modal-card-title">{{ title }}</p>
                <button type="button" class="delete" aria-label="close" @click="close"></button>
            </header>
            <section class="modal-card-body">
                <slot />
            </section>
            <footer class="modal-card-foot">
                <button type="submit" class="button is-success" :class="{ 'is-loading': saving }" :disabled="saving">
                    {{ submitLabel }}
                </button>
                <button type="button" class="button" :disabled="saving" @click="close">{{ cancelLabel }}</button>
            </footer>
        </form>
    </div>
</template>

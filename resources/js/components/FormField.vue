<script setup>
import { computed, useId } from 'vue';

/**
 * Bulma field: label, control and the first 422 error for `name`.
 *
 * Default slot props: { id, invalid } — bind `:id="id"` on the input so the
 * label points at it, and `:class="{ 'is-danger': invalid }"`.
 */
const props = defineProps({
    label: { type: String, default: '' },
    name: { type: String, required: true },
    /** Laravel 422 `errors` object: { [field]: string[] } */
    errors: { type: Object, default: () => ({}) },
    help: { type: String, default: '' },
});

const id = `field-${props.name.replace(/[^\w-]/g, '-')}-${useId()}`;
const message = computed(() => props.errors?.[props.name]?.[0] ?? '');
</script>

<template>
    <div class="field">
        <label v-if="label" class="label" :for="id">{{ label }}</label>
        <div class="control">
            <slot :id="id" :invalid="message !== ''" />
        </div>
        <p v-if="message" class="help is-danger" :data-error-for="name">{{ message }}</p>
        <p v-else-if="help" class="help">{{ help }}</p>
    </div>
</template>

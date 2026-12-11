<script setup>
import { onBeforeUnmount, ref, watch } from 'vue';

/** Search input with icon; updates v-model 300 ms after the user stops typing. */
const model = defineModel({ type: String, default: '' });

const props = defineProps({
    placeholder: { type: String, default: 'Search..' },
    delay: { type: Number, default: 300 },
});

const text = ref(model.value);
let timer = null;

watch(text, (value) => {
    clearTimeout(timer);
    timer = setTimeout(() => {
        model.value = value.trim();
    }, props.delay);
});

watch(model, (value) => {
    if (value !== text.value.trim()) {
        text.value = value;
    }
});

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <div class="field">
        <p class="control has-icons-left">
            <input v-model="text" class="input" type="search" :placeholder="placeholder" :aria-label="placeholder" />
            <span class="icon is-small is-left" aria-hidden="true"><i class="fas fa-search"></i></span>
        </p>
    </div>
</template>

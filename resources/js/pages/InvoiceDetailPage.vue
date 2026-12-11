<script setup>
// Placeholder from W2. Replaced by ticket W3-A.
defineProps({ id: { type: Number, required: true } });
</script>

<template>
    <section class="section">
        <h1 class="title">Invoice #{{ id }}</h1>
    </section>
</template>

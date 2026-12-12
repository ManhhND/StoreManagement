<script setup>
/**
 * Bulma table for list screens.
 *
 * Slots:
 *   #cell-<key>="{ row, value }"  custom content for one column
 *   #actions="{ row }"            last "Action" column (omitted when the slot is absent)
 *   #empty                        content when there are no rows
 */
const props = defineProps({
    /** @type {{ key: string, label: string, class?: string }[]} */
    columns: { type: Array, required: true },
    rows: { type: Array, default: () => [] },
    loading: { type: Boolean, default: false },
    rowKey: { type: String, default: 'id' },
    actionsLabel: { type: String, default: 'Action' },
    emptyText: { type: String, default: 'No data.' },
});

const slots = defineSlots();

function colspan() {
    return props.columns.length + (slots.actions ? 1 : 0);
}
</script>

<template>
    <div class="table-container">
        <table class="table is-bordered is-fullwidth is-hoverable" :aria-busy="loading">
            <thead>
                <tr>
                    <th v-for="column in columns" :key="column.key" :class="column.class">{{ column.label }}</th>
                    <th v-if="$slots.actions" class="data-table-actions">{{ actionsLabel }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-if="loading && rows.length === 0">
                    <td :colspan="colspan()" class="has-text-centered has-text-grey">Loading…</td>
                </tr>
                <tr v-else-if="rows.length === 0">
                    <td :colspan="colspan()" class="has-text-centered has-text-grey">
                        <slot name="empty">{{ emptyText }}</slot>
                    </td>
                </tr>
                <template v-else>
                    <tr v-for="row in rows" :key="row[rowKey]" :class="{ 'is-loading-row': loading }">
                        <td v-for="column in columns" :key="column.key" :class="column.class">
                            <slot :name="`cell-${column.key}`" :row="row" :value="row[column.key]">
                                {{ row[column.key] }}
                            </slot>
                        </td>
                        <td v-if="$slots.actions" class="data-table-actions">
                            <slot name="actions" :row="row" />
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</template>

<style scoped>
.data-table-actions {
    white-space: nowrap;
    width: 1%;
}
.is-loading-row {
    opacity: 0.5;
}
</style>

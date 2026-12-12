<script setup>
defineProps({
    title: { type: String, default: '' },
    subtitle: { type: String, default: '' },
    dense: { type: Boolean, default: false },
})
</script>

<template>
    <section class="rounded-xl border border-gray-200 bg-white" :class="dense ? 'p-4' : 'p-5'">
        <div v-if="title || $slots.actions" class="flex items-start justify-between gap-3" :class="$slots.default ? 'mb-3' : ''">
            <div>
                <h2 v-if="title" class="text-sm font-semibold uppercase tracking-wide text-gray-900">{{ title }}</h2>
                <p v-if="subtitle" class="mt-0.5 text-xs text-gray-400">{{ subtitle }}</p>
            </div>
            <div v-if="$slots.actions" class="flex-shrink-0">
                <slot name="actions" />
            </div>
        </div>
        <slot />
    </section>
</template>

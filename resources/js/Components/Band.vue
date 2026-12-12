<script setup>
// One chapter's band across the page, from TrojanConnect: its surface is
// what tells the chapters apart at a glance.
const TONES = {
    white: 'border-t border-gray-200 bg-white',
    sand: 'border-t border-sand-200 bg-sand-50',
    gray: 'border-t border-gray-200 bg-gray-100',
    navy: 'bg-blue-950 text-white',
    page: 'border-t border-gray-200',
}

defineProps({
    tone: { type: String, default: 'white' },
    title: { type: String, required: true },
})
</script>

<template>
    <section :aria-label="title" :class="['scroll-mt-4', TONES[tone]]">
        <div class="page-frame py-10">
            <slot />
        </div>
    </section>
</template>

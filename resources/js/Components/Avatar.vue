<script setup>
import { initialOf } from '@/format.js'

// A face: their picture, or their initial on sand (TrojanConnect's stand-in).
defineProps({
    name: { type: String, required: true },
    src: { type: String, default: null },
    size: { type: String, default: 'h-12 w-12 text-base' },
})
</script>

<template>
    <img v-if="src" :src="src" :alt="name" :class="[size, 'shrink-0 rounded-full object-cover object-top']" />
    <span v-else aria-hidden="true" :class="[size, 'flex shrink-0 items-center justify-center rounded-full bg-sand-200 font-semibold text-sand-800']">{{ initialOf(name) }}</span>
</template>

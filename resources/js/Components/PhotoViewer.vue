<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import Lightbox from '@/Components/Lightbox.vue'

// A mosaic tile opens here: the photo large, its caption and album, and the
// way to its own page (tags and comments), with arrows through the set.
const props = defineProps({
    photos: { type: Array, required: true },
    current: { type: [Object, null], default: null },
})
const emit = defineEmits(['update:current'])

const index = computed(() => props.photos.findIndex((p) => p.id === props.current?.id))
const step = (delta) => {
    const next = props.photos[(index.value + delta + props.photos.length) % props.photos.length]
    emit('update:current', next)
}
</script>

<template>
    <Lightbox :open="!!current" :label="current?.caption || 'Photo'" @close="emit('update:current', null)">
        <figure v-if="current" class="flex max-w-5xl cursor-default flex-col items-center gap-3" @click.stop>
            <img :src="current.src" :alt="current.caption || 'Photo'" class="max-h-[78vh] w-auto rounded-lg object-contain shadow-2xl" />
            <figcaption class="flex w-full flex-wrap items-center justify-between gap-3 text-sm text-white/85">
                <span>
                    {{ current.caption }}
                    <Link v-if="current.event" :href="route('events.album', { event: current.event.id, photo: current.id })" class="ml-2 text-white/60 hover:text-white">{{ current.event.title }}</Link>
                </span>
                <span class="flex items-center gap-4">
                    <button v-if="photos.length > 1" type="button" class="cursor-pointer hover:text-white" @click="step(-1)">← Prev</button>
                    <button v-if="photos.length > 1" type="button" class="cursor-pointer hover:text-white" @click="step(1)">Next →</button>
                    <Link :href="route('photos.show', current.id)" class="font-medium text-white hover:underline">Tags &amp; comments →</Link>
                </span>
            </figcaption>
        </figure>
    </Lightbox>
</template>

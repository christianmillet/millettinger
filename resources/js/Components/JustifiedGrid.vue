<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { justify } from '@/justify.js'

// The album grid: every photo at its own shape, in tight rows with thin gaps.
// Photos load as they scroll into view over a soft placeholder; clips carry a
// play mark and their length; a photo people reacted to shows its counts.
const props = defineProps({
    photos: { type: Array, required: true },
    gap: { type: Number, default: 4 },
})
const emit = defineEmits(['open'])

const box = ref(null)
const width = ref(0)
let observer
const measure = () => { width.value = box.value?.clientWidth || 0 }
onMounted(() => {
    measure()
    observer = new ResizeObserver(measure)
    if (box.value) observer.observe(box.value)
})
onBeforeUnmount(() => observer?.disconnect())

const target = computed(() => (width.value < 640 ? 140 : width.value < 1024 ? 190 : 230))
const rows = computed(() => justify(props.photos, width.value, target.value, props.gap))

const loaded = reactive({})
const lengths = reactive({})
const length = (seconds) => {
    if (!Number.isFinite(seconds)) return ''
    const s = Math.round(seconds)
    return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`
}
</script>

<template>
    <div ref="box" class="w-full">
        <div v-for="(row, r) in rows" :key="r" class="flex" :style="{ gap: `${gap}px`, marginTop: r ? `${gap}px` : 0 }">
            <button v-for="t in row.tiles" :key="t.item.id" type="button"
                    class="group relative shrink-0 cursor-zoom-in overflow-hidden bg-gradient-to-br from-stone-200 to-stone-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-900 focus-visible:ring-offset-2"
                    :style="{ width: `${t.width}px`, height: `${row.height}px` }"
                    :aria-label="t.item.caption || (t.item.kind === 'video' ? 'Video clip' : 'Photo')"
                    @click="emit('open', t.item)">
                <video v-if="t.item.kind === 'video'" :src="`${t.item.src}#t=0.1`" preload="metadata" muted playsinline
                       class="h-full w-full object-cover"
                       @loadedmetadata="lengths[t.item.id] = $event.target.duration" />
                <img v-else :src="t.item.thumb || t.item.src" alt="" loading="lazy" decoding="async"
                     :class="['h-full w-full object-cover transition duration-500 group-hover:brightness-95', loaded[t.item.id] ? 'opacity-100 blur-0' : 'opacity-0 blur-md']"
                     @load="loaded[t.item.id] = true" />

                <span v-if="t.item.kind === 'video'" class="pointer-events-none absolute inset-0 flex items-center justify-center">
                    <span class="flex h-11 w-11 items-center justify-center rounded-full bg-black/45 text-white backdrop-blur-sm">
                        <svg class="ml-0.5 h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z" /></svg>
                    </span>
                </span>
                <span v-if="t.item.kind === 'video' && lengths[t.item.id]" class="pointer-events-none absolute bottom-1.5 left-1.5 rounded bg-black/55 px-1.5 py-0.5 text-[11px] font-medium tabular-nums text-white">
                    {{ length(lengths[t.item.id]) }}
                </span>

                <span v-if="t.item.hearts || t.item.comments" class="pointer-events-none absolute bottom-1.5 right-1.5 flex items-center gap-2 rounded-full bg-black/50 px-2 py-0.5 text-[11px] font-semibold text-white backdrop-blur-sm">
                    <span v-if="t.item.hearts" class="flex items-center gap-0.5">
                        <svg class="h-3 w-3" viewBox="0 0 24 24" :fill="t.item.hearted ? '#fb7185' : 'currentColor'" aria-hidden="true"><path d="M12 21s-7.5-4.6-9.5-9.2C1.1 8.4 3.2 5 6.6 5c2 0 3.5 1.1 4.4 2.5C11.9 6.1 13.4 5 15.4 5c3.4 0 5.5 3.4 4.1 6.8C19.5 16.4 12 21 12 21z" /></svg>{{ t.item.hearts }}
                    </span>
                    <span v-if="t.item.comments" class="flex items-center gap-0.5">
                        <svg class="h-3 w-3" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M4 4h16a1 1 0 0 1 1 1v11a1 1 0 0 1-1 1H9l-5 4v-4H4a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1z" /></svg>{{ t.item.comments }}
                    </span>
                </span>

                <span v-if="t.item.hidden" class="pointer-events-none absolute inset-0 flex items-start bg-white/55 p-1.5">
                    <span class="rounded bg-gray-900/80 px-1.5 py-0.5 text-[11px] font-medium text-white">Hidden</span>
                </span>
            </button>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'

const props = defineProps({
    photos: { type: Array, default: () => [] },
    mode: { type: String, default: 'mosaic' }, // 'mosaic' (varied spans) | 'grid' (uniform)
    gap: { type: Number, default: 8 },
})

const emit = defineEmits(['open'])

const container = ref(null)
const width = ref(0)
let observer

function measure() {
    width.value = container.value?.clientWidth || 0
}

onMounted(() => {
    measure()
    observer = new ResizeObserver(measure)
    if (container.value) observer.observe(container.value)
})
onBeforeUnmount(() => observer?.disconnect())

const cols = computed(() => (width.value < 560 ? 2 : width.value < 960 ? 3 : 4))

// Square base cell so 2x2 / 2x1 / 1x2 spans render as clean rectangles.
const cellSize = computed(() => {
    const c = cols.value
    return c ? (width.value - props.gap * (c - 1)) / c : 0
})

const aspect = (p) => (p.w && p.h ? p.w / p.h : 1)

// Assign each tile a span: wide landscapes → 2x1, tall portraits → 1x2,
// roughly every 6th photo a 2x2 "hero". Uniform 1x1 in grid mode.
function span(p, i) {
    if (props.mode === 'grid') return { c: 1, r: 1 }

    const c = cols.value
    if (c >= 2 && i % 6 === 2) return { c: 2, r: 2 }

    const ar = aspect(p)
    if (ar >= 1.4) return { c: Math.min(2, c), r: 1 }
    if (ar <= 0.72) return { c: 1, r: 2 }
    return { c: 1, r: 1 }
}

const tiles = computed(() => props.photos.map((p, i) => ({ photo: p, ...span(p, i) })))

const gridStyle = computed(() => ({
    display: 'grid',
    gridTemplateColumns: `repeat(${cols.value}, 1fr)`,
    gridAutoRows: `${cellSize.value}px`,
    gridAutoFlow: 'dense',
    gap: `${props.gap}px`,
}))
</script>

<template>
    <div ref="container">
        <div :style="gridStyle">
            <button v-for="t in tiles" :key="t.photo.id" type="button" @click="emit('open', t.photo)"
                    class="group relative overflow-hidden rounded-lg bg-gray-100 cursor-zoom-in"
                    :style="{ gridColumn: `span ${t.c}`, gridRow: `span ${t.r}` }">
                <img :src="t.photo.thumb" :alt="t.photo.caption || 'Photo'" loading="lazy"
                     class="h-full w-full object-cover transition group-hover:scale-105" />
                <slot name="badge" :photo="t.photo" />
            </button>
        </div>
    </div>
</template>

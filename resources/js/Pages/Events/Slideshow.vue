<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { Head, Link } from '@inertiajs/vue3'

// The album as a show for the TV in the living room at the next gathering:
// title cards for chapters, photos fading slowly into each other, clips
// playing in full with sound. It loops until stopped. To reach a TV, play it
// full screen and use the screen sharing the phone or laptop already has.
const props = defineProps({
    event: { type: Object, required: true },
    slides: { type: Array, required: true },
    chapter: { type: Number, default: null },
    loved: { type: Boolean, default: false },
})

const speeds = [{ label: 'Slow', ms: 9000 }, { label: 'Normal', ms: 6000 }, { label: 'Quick', ms: 3500 }]
const speed = ref(1)
const at = ref(0)
const started = ref(false)
const paused = ref(false)
const slide = computed(() => props.slides[at.value])
const nothing = computed(() => !props.slides.some((s) => s.type !== 'title'))

let timer = null
const clear = () => { clearTimeout(timer); timer = null }
function schedule() {
    clear()
    if (!started.value || paused.value || !slide.value) return
    if (slide.value.type === 'video') return // a clip moves on when it ends
    const ms = speeds[speed.value].ms * (slide.value.type === 'title' ? 0.7 : 1)
    timer = setTimeout(() => next(), ms)
}
const next = () => { at.value = (at.value + 1) % props.slides.length }
const prev = () => { at.value = (at.value - 1 + props.slides.length) % props.slides.length }
watch([at, speed, paused, started], schedule)

// Have the next photo ready before it fades in.
watch(at, () => {
    const upcoming = props.slides[(at.value + 1) % props.slides.length]
    if (upcoming?.type === 'photo') new Image().src = upcoming.src
}, { immediate: true })

const stage = ref(null)
const full = ref(false)
async function start() {
    started.value = true
    try {
        await stage.value?.requestFullscreen?.()
    } catch {
        // Full screen is a nicety; the show plays either way.
    }
}
const toggleFull = () => (document.fullscreenElement ? document.exitFullscreen() : stage.value?.requestFullscreen?.())
const onFull = () => { full.value = !!document.fullscreenElement }

// The controls fade away while the show plays, and come back on a touch.
const idle = ref(false)
let idleTimer = null
function wake() {
    idle.value = false
    clearTimeout(idleTimer)
    idleTimer = setTimeout(() => { idle.value = started.value && !paused.value }, 2500)
}
function onKey(e) {
    wake()
    if (e.key === 'ArrowRight') next()
    else if (e.key === 'ArrowLeft') prev()
    else if (e.key === ' ') { e.preventDefault(); if (!started.value) start(); else paused.value = !paused.value }
}
onMounted(() => {
    window.addEventListener('keydown', onKey)
    document.addEventListener('fullscreenchange', onFull)
})
onBeforeUnmount(() => {
    clear()
    clearTimeout(idleTimer)
    window.removeEventListener('keydown', onKey)
    document.removeEventListener('fullscreenchange', onFull)
})

const what = computed(() => (props.loved ? 'The most loved' : props.chapter ? props.slides.find((s) => s.type === 'title' && s !== props.slides[0])?.title || 'One chapter' : 'The whole album'))
const back = computed(() => route('events.album', props.event.id))
</script>

<template>
    <Head :title="`${event.title} · Slideshow`" />
    <div ref="stage" class="fixed inset-0 select-none overflow-hidden bg-black text-white" :class="{ 'cursor-none': idle }" @mousemove="wake" @click="wake">
        <TransitionGroup enter-active-class="transition-opacity duration-[1600ms] ease-in-out" leave-active-class="transition-opacity duration-[1600ms] ease-in-out absolute inset-0"
                         enter-from-class="opacity-0" leave-to-class="opacity-0" tag="div" class="absolute inset-0">
            <div v-if="started && slide" :key="at" class="absolute inset-0 flex items-center justify-center">
                <div v-if="slide.type === 'title'" class="max-w-4xl px-8 text-center">
                    <h1 class="font-serif text-5xl font-semibold leading-tight sm:text-7xl">{{ slide.title }}</h1>
                    <p v-if="slide.story" class="mx-auto mt-6 max-w-2xl font-serif text-xl italic text-white/75 sm:text-2xl">{{ slide.story }}</p>
                </div>
                <video v-else-if="slide.type === 'video'" :src="slide.src" autoplay playsinline class="max-h-full max-w-full" @ended="next" @error="next" />
                <img v-else :src="slide.src" alt="" class="max-h-full max-w-full object-contain" />
            </div>
        </TransitionGroup>

        <!-- Before it starts: one tap, which also lets clips play with sound. -->
        <div v-if="!started" class="absolute inset-0 flex flex-col items-center justify-center gap-6 px-6 text-center">
            <p class="text-sm uppercase tracking-[0.2em] text-white/50">{{ what }}</p>
            <h1 class="font-serif text-4xl font-semibold sm:text-6xl">{{ event.title }}</h1>
            <template v-if="!nothing">
                <button type="button" class="cursor-pointer rounded-full bg-white px-8 py-4 text-lg font-semibold text-black hover:bg-white/90" @click="start">▶ Play</button>
                <p class="max-w-md text-sm text-white/50">It plays full screen and loops until you stop it. To show it on a TV, share this screen from your phone or laptop.</p>
            </template>
            <p v-else class="text-white/60">There are no photos to play here yet.</p>
            <Link :href="back" class="text-sm text-white/60 hover:text-white">← Back to the album</Link>
        </div>

        <!-- Controls -->
        <div v-if="started" :class="['absolute inset-x-0 bottom-0 flex flex-wrap items-center justify-between gap-3 bg-gradient-to-t from-black/80 to-transparent px-5 pb-5 pt-16 text-sm transition-opacity duration-500', idle ? 'pointer-events-none opacity-0' : 'opacity-100']">
            <div class="flex items-center gap-2">
                <button type="button" class="cursor-pointer rounded-full bg-white/15 px-3 py-2 hover:bg-white/25" aria-label="Previous" @click="prev">‹</button>
                <button type="button" class="w-28 cursor-pointer whitespace-nowrap rounded-full bg-white/15 px-4 py-2 font-medium hover:bg-white/25" @click="paused = !paused">{{ paused ? '▶ Play' : '❚❚ Pause' }}</button>
                <button type="button" class="cursor-pointer rounded-full bg-white/15 px-3 py-2 hover:bg-white/25" aria-label="Next" @click="next">›</button>
                <span class="ml-2 tabular-nums text-white/50">{{ at + 1 }} / {{ slides.length }}</span>
            </div>
            <div class="flex items-center gap-1 rounded-full bg-white/10 p-1">
                <button v-for="(s, i) in speeds" :key="s.label" type="button"
                        :class="['cursor-pointer rounded-full px-3 py-1.5', speed === i ? 'bg-white text-black' : 'text-white/70 hover:text-white']"
                        @click="speed = i">{{ s.label }}</button>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" class="cursor-pointer rounded-full bg-white/15 px-4 py-2 hover:bg-white/25" @click="toggleFull">{{ full ? 'Exit full screen' : 'Full screen' }}</button>
                <Link :href="back" class="rounded-full bg-white/15 px-4 py-2 hover:bg-white/25">Stop</Link>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import Avatar from '@/Components/Avatar.vue'
import AlbumComments from '@/Components/AlbumComments.vue'
import { api } from '@/api.js'

// A photo full screen on a dark background. Beside it on a computer, under
// it on a phone: who is in it, who took it, its chapter, who loved it and the
// conversation. Arrow keys or a swipe move on; Esc or a swipe down closes.
// A double tap on the photo hearts it.
const props = defineProps({
    photos: { type: Array, required: true },
    current: { type: Number, default: null },
    chapters: { type: Array, default: () => [] },
    eventId: { type: Number, required: true },
})
const emit = defineEmits(['update:current', 'changed'])

const index = computed(() => props.photos.findIndex((p) => p.id === props.current))
const photo = computed(() => (index.value >= 0 ? props.photos[index.value] : null))
const open = computed(() => photo.value !== null)
const go = (delta) => {
    if (props.photos.length < 2) return
    const next = props.photos[(index.value + delta + props.photos.length) % props.photos.length]
    emit('update:current', next.id)
}
const close = () => emit('update:current', null)

// What sits beside the photo, fetched once per photo.
const confirmingHide = ref(false)
const cache = new Map()
const info = ref(null)
const loading = ref(false)
async function load(id, fresh = false) {
    if (!fresh && cache.has(id)) {
        info.value = cache.get(id)
        return
    }
    loading.value = !cache.has(id)
    try {
        const data = await api('GET', route('photos.details', id))
        cache.set(id, data)
        if (props.current === id) info.value = data
    } finally {
        loading.value = false
    }
}
watch(() => props.current, (id) => {
    info.value = id && cache.has(id) ? cache.get(id) : null
    confirmingHide.value = false
    if (id) {
        load(id)
        // Have the next and previous photos ready.
        ;[1, -1].forEach((d) => {
            const p = props.photos[(index.value + d + props.photos.length) % props.photos.length]
            if (p && p.kind === 'photo') new Image().src = p.src
        })
    }
}, { immediate: true })

// Hearts: public reactions, with the faces of who gave them.
const burst = ref(false)
async function heart(only = false) {
    if (!info.value || (only && info.value.hearts.mine)) {
        if (only) pop()
        return
    }
    const id = info.value.id
    const mine = !info.value.hearts.mine
    info.value.hearts = { ...info.value.hearts, mine, count: info.value.hearts.count + (mine ? 1 : -1) }
    if (mine) pop()
    const data = await api('POST', route('photos.heart', id))
    const merged = { ...cache.get(id), ...data }
    cache.set(id, merged)
    if (props.current === id) info.value = merged
    emit('changed', { id, hearts: data.hearts.count, hearted: data.hearts.mine })
}
function pop() {
    burst.value = false
    nextTick(() => { burst.value = true; setTimeout(() => { burst.value = false }, 700) })
}
const heartLine = computed(() => {
    const h = info.value?.hearts
    if (!h || !h.count) return 'Be the first to love this one.'
    const names = h.faces.slice(0, 2).map((f) => (f.person_id === null || f.name.includes('(') ? f.name : f.name.split(' ')[0]))
    const rest = h.count - names.length
    return rest > 0 ? `${names.join(', ')} and ${rest} other${rest === 1 ? '' : 's'} loved this` : `${names.join(' and ')} loved this`
})

// Double tap on a phone, double click on a computer.
let lastTap = 0
function tap() {
    const now = Date.now()
    if (now - lastTap < 300) heart(true)
    lastTap = now
}

// Swipes: sideways moves on, down closes.
let touch = null
const onTouchStart = (e) => { touch = { x: e.touches[0].clientX, y: e.touches[0].clientY } }
function onTouchEnd(e) {
    if (!touch) return
    const dx = e.changedTouches[0].clientX - touch.x
    const dy = e.changedTouches[0].clientY - touch.y
    touch = null
    if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy)) go(dx < 0 ? 1 : -1)
    else if (dy > 90 && Math.abs(dy) > Math.abs(dx)) close()
}

function typing(el) {
    return el instanceof HTMLElement && (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName))
}
function onKey(e) {
    if (!open.value || e.isComposing) return
    if (e.key === 'Escape') {
        e.preventDefault()
        if (typing(e.target) && e.target.value?.trim()) e.target.blur()
        else close()
    } else if (!typing(e.target) && (e.key === 'ArrowRight' || e.key === 'ArrowLeft')) {
        e.preventDefault()
        go(e.key === 'ArrowRight' ? 1 : -1)
    }
}

const closeButton = ref(null)
let returnFocus = null
let overflow = ''
watch(open, (isOpen) => {
    if (isOpen) {
        returnFocus = document.activeElement
        overflow = document.body.style.overflow
        document.body.style.overflow = 'hidden'
        window.addEventListener('keydown', onKey)
        nextTick(() => closeButton.value?.focus())
    } else {
        document.body.style.overflow = overflow
        window.removeEventListener('keydown', onKey)
        if (returnFocus instanceof HTMLElement && returnFocus.isConnected) returnFocus.focus({ preventScroll: true })
    }
}, { immediate: true })
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKey)
    if (open.value) document.body.style.overflow = overflow
})

// Host and uploader tools.
const reload = () => router.reload({ only: ['photos', 'loved', 'life', 'event'], preserveScroll: true })
async function hide() {
    await api('POST', route('photos.hide', info.value.id))
    cache.delete(info.value.id)
    await load(info.value.id, true)
    confirmingHide.value = false
    reload()
}
async function unhide() {
    await api('DELETE', route('photos.unhide', info.value.id))
    await load(info.value.id, true)
    reload()
}
const move = (chapterId) => router.patch(route('photos.update', info.value.id), { chapter_id: chapterId || null }, {
    preserveScroll: true,
    preserveState: true,
    only: ['photos'],
    onSuccess: () => load(info.value.id, true),
})
const makeCover = () => router.post(route('events.album.cover', props.eventId), { photo_id: info.value.id }, { preserveScroll: true, preserveState: true, only: ['event'] })
const taken = computed(() => (info.value ? new Date(info.value.at).toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }) : ''))
const commentCount = (n) => emit('changed', { id: info.value.id, comments: n })
</script>

<template>
    <div v-if="open" role="dialog" aria-modal="true" :aria-label="photo.caption || 'Photo'"
         class="fixed inset-0 z-50 overflow-y-auto bg-neutral-950 text-white lg:overflow-hidden">
        <button ref="closeButton" type="button" aria-label="Close" @click="close"
                class="fixed right-3 top-3 z-20 inline-flex h-11 w-11 cursor-pointer items-center justify-center rounded-full bg-black/50 text-white/90 hover:bg-black/70 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
        </button>

        <div class="flex min-h-full flex-col lg:h-full lg:flex-row">
            <!-- The photo -->
            <div class="relative flex h-[68vh] shrink-0 select-none items-center justify-center lg:h-full lg:flex-1"
                 @touchstart.passive="onTouchStart" @touchend="onTouchEnd">
                <video v-if="photo.kind === 'video'" :key="photo.id" :src="photo.src" controls autoplay playsinline class="max-h-full max-w-full" />
                <img v-else :key="photo.id" :src="photo.src" :alt="photo.caption || 'Photo'" class="max-h-full max-w-full object-contain p-2 lg:p-8"
                     draggable="false" @click="tap" @dblclick.prevent />
                <span v-if="burst" class="pointer-events-none absolute inset-0 flex items-center justify-center" aria-hidden="true">
                    <svg class="h-28 w-28 animate-[ping_0.7s_ease-out_1] text-rose-500 drop-shadow-xl" viewBox="0 0 24 24" fill="currentColor"><path d="M12 21s-7.5-4.6-9.5-9.2C1.1 8.4 3.2 5 6.6 5c2 0 3.5 1.1 4.4 2.5C11.9 6.1 13.4 5 15.4 5c3.4 0 5.5 3.4 4.1 6.8C19.5 16.4 12 21 12 21z" /></svg>
                </span>
                <template v-if="photos.length > 1">
                    <button type="button" aria-label="Previous photo" class="absolute left-2 top-1/2 hidden h-12 w-12 -translate-y-1/2 cursor-pointer items-center justify-center rounded-full bg-black/40 text-white/80 hover:bg-black/70 hover:text-white sm:flex" @click="go(-1)">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 18l-6-6 6-6" /></svg>
                    </button>
                    <button type="button" aria-label="Next photo" class="absolute right-2 top-1/2 hidden h-12 w-12 -translate-y-1/2 cursor-pointer items-center justify-center rounded-full bg-black/40 text-white/80 hover:bg-black/70 hover:text-white sm:flex" @click="go(1)">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 18l6-6-6-6" /></svg>
                    </button>
                    <p class="absolute bottom-2 left-1/2 -translate-x-1/2 text-xs tabular-nums text-white/50">{{ index + 1 }} / {{ photos.length }}</p>
                </template>
            </div>

            <!-- Who, when, the hearts and the talk -->
            <aside class="w-full shrink-0 border-t border-white/10 bg-neutral-900 lg:h-full lg:w-[400px] lg:overflow-y-auto lg:border-l lg:border-t-0">
                <div class="space-y-6 p-5 lg:pt-16">
                    <div v-if="info?.hidden" class="rounded-lg bg-gold-400/15 px-3 py-2.5 text-sm text-gold-100">
                        <template v-if="info.hidden_by_me">You hid this photo. Only you, whoever added it and the hosts can see it.</template>
                        <template v-else>Someone in this photo hid it. Only you, them and the hosts can still see it.</template>
                        <button v-if="info.can.unhide" type="button" class="mt-2 block cursor-pointer font-semibold text-gold-50 underline" @click="unhide">Show it in the album again</button>
                    </div>

                    <p v-if="photo.caption" class="text-lg leading-snug">{{ photo.caption }}</p>

                    <!-- Hearts -->
                    <div class="flex items-center gap-3">
                        <button type="button" :aria-pressed="info?.hearts.mine ? 'true' : 'false'" :disabled="!info"
                                :class="['flex cursor-pointer items-center gap-2 rounded-full px-4 py-2 text-sm font-semibold transition',
                                         info?.hearts.mine ? 'bg-rose-500 text-white hover:bg-rose-400' : 'bg-white/10 text-white hover:bg-white/20']"
                                @click="heart()">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" :fill="info?.hearts.mine ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 21s-7.5-4.6-9.5-9.2C1.1 8.4 3.2 5 6.6 5c2 0 3.5 1.1 4.4 2.5C11.9 6.1 13.4 5 15.4 5c3.4 0 5.5 3.4 4.1 6.8C19.5 16.4 12 21 12 21z" /></svg>
                            {{ info?.hearts.mine ? 'Loved' : 'Love' }}
                        </button>
                        <div v-if="info?.hearts.count" class="flex -space-x-2">
                            <Avatar v-for="(f, i) in info.hearts.faces.slice(0, 5)" :key="i" :name="f.name" :src="f.avatar" size="h-7 w-7 text-[10px] ring-2 ring-neutral-900" />
                        </div>
                    </div>
                    <p class="-mt-3 text-sm text-white/60">{{ info ? heartLine : ' ' }}</p>

                    <!-- Who's in it, who took it -->
                    <div v-if="info" class="space-y-3 text-sm">
                        <div v-if="info.people.length">
                            <p class="text-xs font-semibold uppercase tracking-wide text-white/40">In this photo</p>
                            <div class="mt-2 flex flex-wrap gap-2">
                                <Link v-for="p in info.people" :key="p.id" :href="route('people.show', p.id)"
                                      class="flex items-center gap-1.5 rounded-full bg-white/10 py-0.5 pl-0.5 pr-3 hover:bg-white/20">
                                    <Avatar :name="p.name" :src="p.avatar" size="h-6 w-6 text-[10px]" />{{ p.name }}
                                </Link>
                            </div>
                        </div>
                        <p class="text-white/60">
                            <template v-if="info.uploader">Shared by <Link v-if="info.uploader.person_id" :href="route('people.show', info.uploader.person_id)" class="text-white hover:underline">{{ info.uploader.name }}</Link><span v-else class="text-white">{{ info.uploader.name }}</span> · </template>{{ taken }}
                        </p>
                        <p v-if="info.chapter && !info.can.move" class="text-white/60">In <span class="text-white">{{ info.chapter.title }}</span></p>
                        <label v-if="info.can.move && chapters.length" class="block text-white/60">Chapter
                            <select :value="info.chapter?.id || ''" class="mt-1 block w-full rounded-lg border border-white/15 bg-neutral-800 px-2 py-1.5 text-sm text-white" @change="move($event.target.value)">
                                <option value="">Not in a chapter</option>
                                <option v-for="c in chapters" :key="c.id" :value="c.id">{{ c.title }}</option>
                            </select>
                        </label>
                    </div>

                    <!-- The talk -->
                    <div v-if="info">
                        <p class="mb-3 text-xs font-semibold uppercase tracking-wide text-white/40">Comments</p>
                        <AlbumComments :key="info.id" on="photo" :id="info.id" :comments="info.comments" dark placeholder="Say something about this one…" @changed="commentCount" />
                    </div>
                    <p v-else-if="loading" class="text-sm text-white/40">Loading…</p>

                    <!-- Quiet actions -->
                    <div v-if="info" class="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-white/10 pt-4 text-sm text-white/60">
                        <a :href="route('photos.file', { photo: info.id, download: 1 })" class="hover:text-white">Download</a>
                        <button v-if="info.can.cover" type="button" class="cursor-pointer hover:text-white" @click="makeCover">Make it the cover</button>
                        <button v-if="info.can.hide && !confirmingHide" type="button" class="cursor-pointer hover:text-white" @click="confirmingHide = true">Hide this photo</button>
                    </div>
                    <div v-if="confirmingHide" class="rounded-lg bg-white/5 p-3 text-sm">
                        <p class="text-white/80">You’re in this photo, so you can take it out of the album. It leaves the album, the slideshow and everyone’s pages. Whoever added it will see that it was hidden, but not by whom. You can show it again later.</p>
                        <div class="mt-3 flex gap-2">
                            <button type="button" class="cursor-pointer rounded-lg bg-white px-3 py-1.5 font-medium text-gray-900 hover:bg-white/90" @click="hide">Hide it</button>
                            <button type="button" class="cursor-pointer rounded-lg px-3 py-1.5 text-white/70 hover:text-white" @click="confirmingHide = false">Keep it</button>
                        </div>
                    </div>
                </div>
            </aside>
        </div>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import Avatar from '@/Components/Avatar.vue'
import AlbumComments from '@/Components/AlbumComments.vue'
import AlbumViewer from '@/Components/AlbumViewer.vue'
import JustifiedGrid from '@/Components/JustifiedGrid.vue'
import PhotoUploader from '@/Components/PhotoUploader.vue'

// The event album: the part of the event page people come back to. It opens
// on a cover like stepping into the occasion, tells the day in chapters, and
// is made for reacting together, not for collecting files.
const props = defineProps({
    event: { type: Object, required: true },
    photos: { type: Array, default: () => [] },
    chapters: { type: Array, default: () => [] },
    loved: { type: Array, default: () => [] },
    life: { type: Object, required: true },
    tagPeople: { type: Array, default: () => [] },
    canManage: { type: Boolean, default: false },
    waiting: { type: Array, default: () => [] },
    open: { type: Number, default: null },
})

// A local copy, so hearts and comments counts move as soon as people react.
const items = ref(props.photos.map((p) => ({ ...p })))
watch(() => props.photos, (p) => { items.value = p.map((x) => ({ ...x })) })
const byId = computed(() => new Map(items.value.map((p) => [p.id, p])))
const onChanged = ({ id, ...patch }) => { const p = byId.value.get(id); if (p) Object.assign(p, patch) }

// Chapters in order, then everything not in one.
const sections = computed(() => {
    const list = props.chapters.map((c) => ({ ...c, key: `chapter-${c.id}`, photos: items.value.filter((p) => p.chapter_id === c.id) }))
    const loose = items.value.filter((p) => !p.chapter_id || !props.chapters.some((c) => c.id === p.chapter_id))
    if (loose.length) list.push({ id: null, key: 'more', title: props.chapters.length ? 'More from the day' : null, story: null, photos: loose })
    return list.filter((s) => s.photos.length || (props.canManage && s.id))
})
// A moment opens on its highlights; the rest is one tap away.
const opened = ref(new Set(typeof window !== 'undefined' && window.location.hash ? [window.location.hash.slice(1)] : []))
const leads = (s) => s.photos.filter((p) => p.lead)
const isShort = (s) => !opened.value.has(s.key) && leads(s).length > 0 && leads(s).length < s.photos.length
const inView = (s) => (isShort(s) ? leads(s) : s.photos)
const toggle = (s) => { const next = new Set(opened.value); next.has(s.key) ? next.delete(s.key) : next.add(s.key); opened.value = next }
const pickHighlights = () => router.post(route('batches.store', props.event.id), { kind: 'album' })

const sequence = computed(() => sections.value.flatMap((s) => s.photos))
const lovedPhotos = computed(() => props.loved.map((id) => byId.value.get(id)).filter(Boolean))

// The viewer, with its own link per photo (?photo=…), so a notice can open the exact photo.
const viewing = ref(props.open && props.photos.some((p) => p.id === props.open) ? props.open : null)
watch(viewing, (id) => {
    const url = new URL(window.location.href)
    if (id) url.searchParams.set('photo', id)
    else url.searchParams.delete('photo')
    window.history.replaceState(window.history.state, '', url)
})

// The cover: one quiet line of life under the title.
const dateLine = computed(() => new Date(props.event.starts_at).toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }))
const plural = (n, one, many = `${one}s`) => `${n.toLocaleString('en-US')} ${n === 1 ? one : many}`
const lifeLine = computed(() => [
    props.life.going && `${props.life.going} were there`,
    plural(props.life.photos, 'photo'),
    props.life.hearts && plural(props.life.hearts, 'heart'),
    props.life.comments && plural(props.life.comments, 'comment'),
].filter(Boolean).join(' · '))
const relive = () => document.getElementById('album-start')?.scrollIntoView({ behavior: 'smooth' })
const coverVideo = ref(null)
const slow = typeof navigator !== 'undefined' && (navigator.connection?.saveData || ['slow-2g', '2g'].includes(navigator.connection?.effectiveType))

// The chapter bar, pinned while scrolling, marks where you are.
const active = ref(null)
let spy
onMounted(() => {
    spy = new IntersectionObserver((entries) => {
        const seen = entries.filter((e) => e.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)[0]
        if (seen) active.value = seen.target.id
    }, { rootMargin: '-80px 0px -60% 0px' })
    document.querySelectorAll('[data-chapter]').forEach((el) => spy.observe(el))
})
watch(sections, () => setTimeout(() => {
    spy?.disconnect()
    document.querySelectorAll('[data-chapter]').forEach((el) => spy?.observe(el))
}, 0))
onBeforeUnmount(() => spy?.disconnect())
const jump = (key) => document.getElementById(key)?.scrollIntoView({ behavior: 'smooth' })
const navItems = computed(() => [
    ...(lovedPhotos.value.length ? [{ key: 'most-loved', title: 'Most loved' }] : []),
    ...sections.value.filter((s) => s.title).map((s) => ({ key: s.key, title: s.title })),
])

// Adding photos, and the slideshow.
const showUpload = ref(false)
const playing = ref(false)
const slideshow = (params = {}) => route('events.slideshow', { event: props.event.id, ...params })

// Host: name the chapters and write their story lines.
const arranging = ref(false)
const newChapter = useForm({ title: '', story: '' })
const addChapter = () => newChapter.post(route('chapters.store', props.event.id), { preserveScroll: true, onSuccess: () => newChapter.reset() })
const editing = ref(null)
const edit = useForm({ title: '', story: '' })
const startEdit = (c) => { editing.value = c.id; edit.title = c.title; edit.story = c.story || '' }
const saveEdit = () => edit.patch(route('chapters.update', [props.event.id, editing.value]), { preserveScroll: true, onSuccess: () => { editing.value = null } })
const moveChapter = (c, direction) => router.post(route('chapters.move', [props.event.id, c.id]), { direction }, { preserveScroll: true })
const removeChapter = (c) => router.delete(route('chapters.destroy', [props.event.id, c.id]), { preserveScroll: true })
const resetCover = () => router.post(route('events.album.cover', props.event.id), { photo_id: null }, { preserveScroll: true })
</script>

<template>
    <AppLayout :title="`${event.title} · Album`" :framed="false">
        <!-- The cover: one full-screen photo or silent looping clip, the name over it. -->
        <section class="relative isolate flex min-h-[78svh] items-end overflow-hidden bg-neutral-900 text-white">
            <template v-if="event.cover_url">
                <video v-if="event.cover_kind === 'video' && !slow" ref="coverVideo" :src="event.cover_url" autoplay muted loop playsinline
                       class="absolute inset-0 -z-10 h-full w-full object-cover" />
                <img v-else :src="event.cover_kind === 'video' ? event.cover_still : event.cover_url" alt="" class="absolute inset-0 -z-10 h-full w-full object-cover" />
            </template>
            <div v-else class="absolute inset-0 -z-10 bg-gradient-to-br from-sage-950 via-sage-900 to-stone-800" />
            <div class="absolute inset-0 -z-10 bg-gradient-to-b from-black/10 via-black/25 to-black/80" aria-hidden="true" />

            <div class="page-frame w-full pb-12 pt-24 sm:pb-16">
                <Link :href="route('events.show', event.id)" class="text-sm text-white/70 hover:text-white">← Event page</Link>
                <h1 class="mt-4 max-w-4xl font-serif text-4xl font-semibold leading-[1.05] [text-shadow:0_2px_30px_rgba(0,0,0,0.45)] sm:text-7xl">{{ event.title }}</h1>
                <p class="mt-4 text-lg text-white/90">{{ dateLine }}<template v-if="event.location"> · {{ event.location }}</template></p>
                <div class="mt-5 flex flex-wrap items-center gap-3">
                    <div v-if="life.faces.length" class="flex -space-x-2">
                        <Link v-for="f in life.faces.slice(0, 10)" :key="f.id" :href="route('people.show', f.id)" :title="f.name">
                            <Avatar :name="f.name" :src="f.avatar" size="h-8 w-8 text-xs ring-2 ring-black/40" />
                        </Link>
                    </div>
                    <p class="text-sm text-white/80">{{ lifeLine }}</p>
                </div>
                <div class="mt-8 flex flex-wrap gap-3">
                    <button type="button" class="cursor-pointer rounded-full bg-white px-6 py-3 text-sm font-semibold text-gray-900 shadow-lg hover:bg-white/90" @click="relive">Relive it ↓</button>
                    <Link v-if="sequence.length" :href="slideshow()" class="rounded-full bg-white/15 px-5 py-3 text-sm font-semibold text-white backdrop-blur hover:bg-white/25">▶ Play slideshow</Link>
                </div>
            </div>
        </section>

        <!-- The chapter bar, pinned across the top while scrolling. -->
        <nav id="album-start" class="sticky top-0 z-30 scroll-mt-0 border-b border-gray-200 bg-white/90 backdrop-blur">
            <div class="page-frame flex items-center gap-3 py-2.5">
                <div class="-mx-1 flex min-w-0 flex-1 gap-1 overflow-x-auto px-1 [scrollbar-width:none]">
                    <button v-for="n in navItems" :key="n.key" type="button"
                            :class="['shrink-0 cursor-pointer rounded-full px-3.5 py-1.5 text-sm transition', active === n.key ? 'bg-sage-900 font-medium text-white' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900']"
                            @click="jump(n.key)">{{ n.title }}</button>
                    <span v-if="!navItems.length" class="py-1.5 text-sm text-gray-500">{{ plural(life.photos, 'photo') }} from everyone who was there</span>
                </div>
                <div class="relative flex shrink-0 items-center gap-2">
                    <div v-if="sequence.length" class="relative hidden sm:block">
                        <button type="button" class="cursor-pointer rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-sm font-medium text-sage-900 hover:bg-sage-50" @click="playing = !playing">▶ Play</button>
                        <div v-if="playing" class="absolute right-0 top-full z-40 mt-1 w-56 overflow-hidden rounded-xl border border-gray-200 bg-white py-1 text-sm shadow-lg" @click="playing = false">
                            <Link :href="slideshow()" class="block px-4 py-2 hover:bg-gray-50">The whole album</Link>
                            <Link :href="slideshow({ highlights: 1 })" class="block px-4 py-2 hover:bg-gray-50">Only the highlights</Link>
                            <Link v-if="lovedPhotos.length" :href="slideshow({ loved: 1 })" class="block px-4 py-2 hover:bg-gray-50">Only the most loved</Link>
                            <Link v-for="c in sections.filter((s) => s.id && s.photos.length)" :key="c.id" :href="slideshow({ chapter: c.id })" class="block truncate px-4 py-2 hover:bg-gray-50">{{ c.title }}</Link>
                        </div>
                    </div>
                    <button type="button" class="cursor-pointer rounded-lg bg-clay-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-clay-700" @click="showUpload = !showUpload">{{ showUpload ? 'Cancel' : '+ Add' }}<span v-if="!showUpload" class="hidden sm:inline"> yours</span></button>
                </div>
            </div>
        </nav>

        <div class="page-frame space-y-14 py-10">
            <ul v-if="waiting.length" class="space-y-2">
                <li v-for="w in waiting" :key="w.id" class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-gold-50 px-4 py-3 text-sm text-gold-950">
                    <span>{{ w.done ? `You left out ${plural(w.count, 'photo')}. Only you can see them.` : `You have ${plural(w.count, 'photo')} waiting to be added.` }}</span>
                    <Link :href="route('batches.show', w.id)" class="font-medium underline">{{ w.done ? 'Look again' : 'Finish adding them' }}</Link>
                </li>
            </ul>
            <div v-if="showUpload || canManage" class="space-y-4">
                <PhotoUploader v-if="showUpload" :event-id="event.id" :people="tagPeople" :chapters="chapters" @done="showUpload = false" />

                <!-- Host: chapters and the cover. -->
                <section v-if="canManage" class="rounded-2xl border border-sage-200 bg-sage-50/50 p-5">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="font-semibold text-gray-900">Tell it in chapters</h2>
                            <p class="text-sm text-gray-600">Name the parts of the day and give each a line of story. Pick a cover by opening a photo and choosing “Make it the cover”.</p>
                        </div>
                        <div class="flex gap-2">
                            <button v-if="event.cover_photo_id" type="button" class="cursor-pointer rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm" @click="resetCover">Use the invitation as the cover</button>
                            <button v-if="sequence.length" type="button" class="cursor-pointer rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-sage-900" @click="pickHighlights">Pick highlights</button>
                            <button type="button" class="cursor-pointer rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-sage-900" @click="arranging = !arranging">{{ arranging ? 'Done' : chapters.length ? 'Arrange chapters' : 'Add chapters' }}</button>
                        </div>
                    </div>
                    <div v-if="arranging" class="mt-4 space-y-3">
                        <div v-for="(c, i) in chapters" :key="c.id" class="rounded-xl border border-gray-200 bg-white p-3">
                            <form v-if="editing === c.id" class="space-y-2" @submit.prevent="saveEdit">
                                <input v-model="edit.title" type="text" maxlength="120" class="w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium" />
                                <textarea v-model="edit.story" rows="2" maxlength="1000" placeholder="A line or two of story" class="w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm" />
                                <div class="flex gap-2">
                                    <button type="submit" class="cursor-pointer rounded-lg bg-clay-600 px-3 py-1.5 text-sm font-medium text-white">Save</button>
                                    <button type="button" class="cursor-pointer px-3 py-1.5 text-sm text-gray-500" @click="editing = null">Cancel</button>
                                </div>
                            </form>
                            <div v-else class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="font-medium">{{ c.title }}</p>
                                    <p v-if="c.story" class="text-sm text-gray-500">{{ c.story }}</p>
                                </div>
                                <div class="flex shrink-0 items-center gap-1 text-sm text-gray-500">
                                    <button type="button" :disabled="i === 0" class="cursor-pointer rounded px-1.5 hover:bg-gray-100 disabled:opacity-30" aria-label="Move earlier" @click="moveChapter(c, 'up')">↑</button>
                                    <button type="button" :disabled="i === chapters.length - 1" class="cursor-pointer rounded px-1.5 hover:bg-gray-100 disabled:opacity-30" aria-label="Move later" @click="moveChapter(c, 'down')">↓</button>
                                    <button type="button" class="cursor-pointer rounded px-1.5 hover:bg-gray-100" @click="startEdit(c)">Edit</button>
                                    <button type="button" class="cursor-pointer rounded px-1.5 hover:bg-red-50 hover:text-red-600" @click="removeChapter(c)">Remove</button>
                                </div>
                            </div>
                        </div>
                        <form class="space-y-2 rounded-xl border border-dashed border-gray-300 bg-white p-3" @submit.prevent="addChapter">
                            <input v-model="newChapter.title" type="text" maxlength="120" placeholder="New chapter, like “Arrivals” or “The toast”" class="w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm" />
                            <textarea v-model="newChapter.story" rows="2" maxlength="1000" placeholder="A line of story, like “Grandpa’s toast ran eleven minutes and nobody minded.”" class="w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm" />
                            <p v-if="newChapter.errors.title" class="text-xs text-red-600">{{ newChapter.errors.title }}</p>
                            <button type="submit" :disabled="newChapter.processing || !newChapter.title.trim()" class="cursor-pointer rounded-lg bg-clay-600 px-3 py-1.5 text-sm font-medium text-white disabled:opacity-50">Add chapter</button>
                        </form>
                        <p class="text-xs text-gray-500">Photos people add go in the chapter they pick, or stay unsorted. Move one by opening it.</p>
                    </div>
                </section>
            </div>

            <!-- Most loved: what the family keeps coming back to. -->
            <section v-if="lovedPhotos.length" id="most-loved" data-chapter class="scroll-mt-20">
                <h2 class="font-serif text-3xl font-semibold text-gray-900">Most loved</h2>
                <p class="mt-1 text-sm text-gray-500">The photos with the most hearts so far.</p>
                <div class="mt-5 flex snap-x gap-3 overflow-x-auto pb-2">
                    <button v-for="p in lovedPhotos" :key="p.id" type="button" class="group relative h-56 shrink-0 cursor-zoom-in snap-start overflow-hidden rounded-xl bg-stone-200 sm:h-72"
                            :style="{ aspectRatio: p.w && p.h ? `${p.w} / ${p.h}` : '4 / 3' }" @click="viewing = p.id">
                        <img :src="p.thumb || p.src" alt="" loading="lazy" class="h-full w-full object-cover transition duration-500 group-hover:scale-[1.03]" />
                        <span class="absolute bottom-2 right-2 flex items-center gap-1 rounded-full bg-black/55 px-2.5 py-1 text-xs font-semibold text-white">
                            <svg class="h-3.5 w-3.5 text-rose-400" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 21s-7.5-4.6-9.5-9.2C1.1 8.4 3.2 5 6.6 5c2 0 3.5 1.1 4.4 2.5C11.9 6.1 13.4 5 15.4 5c3.4 0 5.5 3.4 4.1 6.8C19.5 16.4 12 21 12 21z" /></svg>{{ p.hearts }}
                        </span>
                    </button>
                </div>
            </section>

            <!-- The chapters, then the rest. -->
            <section v-for="s in sections" :id="s.key" :key="s.key" data-chapter class="scroll-mt-20">
                <header v-if="s.title" class="mb-5 max-w-3xl">
                    <h2 class="font-serif text-3xl font-semibold text-gray-900 sm:text-4xl">{{ s.title }}</h2>
                    <p v-if="s.story" class="mt-2 font-serif text-lg italic leading-relaxed text-gray-600">{{ s.story }}</p>
                </header>
                <JustifiedGrid v-if="s.photos.length" :photos="inView(s)" @open="viewing = $event.id" />
                <p v-else class="rounded-xl border border-dashed border-gray-300 bg-white px-5 py-6 text-center text-sm text-gray-500">No photos in this chapter yet.</p>

                <div v-if="s.photos.length && (isShort(s) || opened.has(s.key))" class="mt-4 text-center">
                    <button type="button" class="cursor-pointer rounded-full border border-gray-300 bg-white px-5 py-2 text-sm font-medium text-sage-900 hover:border-sage-400 hover:bg-sage-50" @click="toggle(s)">{{ opened.has(s.key) ? 'Just the highlights' : `See all ${s.photos.length.toLocaleString('en-US')}` }}</button>
                </div>

                <details v-if="s.id" class="group mt-4 max-w-2xl" :open="s.comments.length > 0">
                    <summary class="cursor-pointer list-none text-sm font-medium text-sage-900 hover:underline">
                        {{ s.comments.length ? plural(s.comments.reduce((n, c) => n + 1 + c.replies.length, 0), 'comment') + ' on this chapter' : 'Talk about this chapter' }}
                    </summary>
                    <div class="mt-3 rounded-2xl border border-gray-200 bg-white p-4">
                        <AlbumComments on="chapter" :id="s.id" :comments="s.comments" :placeholder="`What do you remember about ${s.title}?`" />
                    </div>
                </details>
            </section>

            <div v-if="!sequence.length" class="rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-14 text-center">
                <p class="font-serif text-2xl text-gray-800">The album is waiting for its first photo.</p>
                <p class="mt-2 text-sm text-gray-500">Were you there? Add yours and everyone invited will see them.</p>
                <button type="button" class="mt-5 cursor-pointer rounded-full bg-clay-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-clay-700" @click="showUpload = true">+ Add photos or clips</button>
            </div>
        </div>

        <AlbumViewer v-model:current="viewing" :photos="sequence" :chapters="chapters" :event-id="event.id" @changed="onChanged" />
    </AppLayout>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import Avatar from '@/Components/Avatar.vue'
import Lightbox from '@/Components/Lightbox.vue'
import { api } from '@/api.js'
import { inParallel, presence, reasonFor, represent, swapTake, takes } from '@/curate.js'

// Going over a pile of photos: what to keep, what leads each moment, and
// whether the people the day was about are in it. Everything here is a
// recommendation until the button at the bottom.
const props = defineProps({
    batch: { type: Object, required: true },
    event: { type: Object, required: true },
    photos: { type: Array, required: true },
    moments: { type: Array, required: true },
    mayAdd: { type: Boolean, default: false },
    key_people: { type: Array, default: () => [] },
    people: { type: Array, default: () => [] },
})
const isAlbum = props.batch.kind === 'album'
const plural = (n, one, many = `${one}s`) => `${n.toLocaleString('en-US')} ${n === 1 ? one : many}`

const list = ref([])
const moments = ref([])
const load = () => {
    list.value = props.photos.map((p) => ({ ...p, people: [...p.people] }))
    moments.value = props.moments.map((m) => ({ ...m }))
    if (props.batch.status === 'ready') props.key_people.forEach((k) => represent(list.value, k))
}
load()

// Looking them over, a few at a time. Closing the page only pauses it.
const working = ref(props.batch.status === 'open' && props.photos.length > 0)
const stuck = ref(false)
const stage = ref('sort')
const looked = ref(props.photos.filter((p) => p.looked).length)
const look = async () => {
    working.value = true
    stuck.value = false
    try {
        stage.value = 'sort'
        const { looks } = await api('POST', route('batches.sort', props.batch.id))
        stage.value = 'look'
        looked.value = props.photos.length - looks.flat().length
        const failed = await inParallel(looks, 3, async (ids) => {
            await api('POST', route('batches.look', props.batch.id), { photos: ids })
            looked.value += ids.length
        })
        if (failed.length) throw failed[0].error
        stage.value = 'arrange'
        await api('POST', route('batches.arrange', props.batch.id))
        router.reload({ onSuccess: () => { load(); working.value = false }, onError: () => { stuck.value = true } })
    } catch {
        stuck.value = true
    }
}
onMounted(() => { if (working.value) look() })
const stageLine = computed(() => ({
    sort: 'Putting near-identical shots together',
    look: `Looked at ${Math.min(looked.value, props.photos.length)} of ${props.photos.length}`,
    arrange: 'Sorting them into moments and choosing highlights',
})[stage.value])

const inAlbum = computed(() => list.value.filter((p) => p.pick !== 'out'))
const out = computed(() => list.value.filter((p) => p.pick === 'out'))
const highlights = computed(() => list.value.filter((p) => p.pick === 'highlight'))
const sections = computed(() => {
    const known = new Set(moments.value.map((m) => m.key))
    return [
        ...moments.value.map((m) => ({ ...m, moment: m, photos: inAlbum.value.filter((p) => p.moment === m.key) })),
        { key: '', title: 'Not in a moment', photos: inAlbum.value.filter((p) => !known.has(p.moment)) },
    ].filter((s) => s.photos.length)
})
const others = (p) => takes(list.value, p).length - 1

const toggleIn = (p) => { p.pick = p.pick === 'out' ? 'album' : 'out' }
const toggleStar = (p) => { p.pick = p.pick === 'highlight' ? 'album' : 'highlight' }
const keepAll = () => list.value.forEach((p) => { if (p.pick === 'out') p.pick = 'album' })

// Who's in it. Tags save as they're tapped, like everywhere else.
const tagging = ref(null)
const tagError = ref(false)
const tag = async (p, personId) => {
    const before = [...p.people]
    p.people = before.includes(personId) ? before.filter((id) => id !== personId) : [...before, personId]
    const key = props.key_people.find((k) => k.id === personId)
    if (key && p.people.includes(personId)) represent(list.value, key)
    tagError.value = false
    try { await api('PATCH', route('photos.update', p.id), { people: p.people }) } catch { p.people = before; tagError.value = true }
}
const roles = { honoree: 'Guest of honor', host: 'Host', uploader: 'You' }
const standing = (k) => {
    const s = presence(list.value, k)
    if (!s.tagged) return 'Not tagged in any yet'
    return s.highlights ? `In ${plural(s.highlights, 'highlight')}` : `In ${plural(s.tagged, 'photo')}, no highlights`
}

const viewing = ref(null)
const shown = computed(() => list.value.find((p) => p.id === viewing.value) ?? null)
const comparing = ref(null)
const compared = computed(() => (comparing.value ? takes(list.value, comparing.value) : []))
const open = (p) => (tagging.value ? tag(p, tagging.value.id) : (viewing.value = p.id))
const step = (d) => {
    const row = shown.value.pick === 'out' ? out.value : sections.value.flatMap((s) => s.photos)
    viewing.value = row[(row.findIndex((p) => p.id === viewing.value) + d + row.length) % row.length].id
}
const showOut = ref(false)
watch(tagging, (t) => { if (t) showOut.value = false })

const saving = ref(false)
const errors = reactive({ list: [] })
const publish = () => {
    saving.value = true
    errors.list = []
    router.put(route('batches.publish', props.batch.id), {
        photos: list.value.map((p) => ({ id: p.id, pick: p.pick, moment: p.moment || null })),
        moments: moments.value.map(({ key, title, chapter_id }) => ({ key, title, chapter_id })),
    }, {
        onError: (e) => { errors.list = [...new Set(Object.values(e))] },
        onFinish: () => { saving.value = false },
    })
}
const discard = () => router.delete(route('batches.destroy', props.batch.id))
const asking = ref(false)
</script>

<template>
    <AppLayout :title="`${isAlbum ? 'Pick highlights' : 'Your photos'} · ${event.title}`">
        <Link :href="route('events.album', event.id)" class="text-sm text-sage-900 hover:text-sage-700">← {{ event.title }}</Link>

        <!-- Looking them over -->
        <div v-if="working" class="mx-auto max-w-xl py-16 text-center">
            <template v-if="!stuck">
                <div role="status">
                    <h1 class="font-serif text-3xl font-semibold text-gray-900">{{ batch.claude ? 'Claude is looking over' : 'Looking over' }} {{ plural(photos.length, 'photo') }}</h1>
                    <p class="mt-3 text-gray-600">{{ stageLine }}</p>
                </div>
                <div class="mx-auto mt-5 h-2 max-w-sm overflow-hidden rounded-full bg-gray-200"><div class="h-full rounded-full bg-sage-700 transition-all duration-500" :style="{ width: `${stage === 'arrange' ? 100 : Math.max(4, (looked / photos.length) * 95)}%` }" /></div>
                <p class="mt-5 text-sm text-gray-500">Only you can see these for now. If you leave, come back from the album and it picks up where it stopped.</p>
            </template>
            <template v-else>
                <h1 class="font-serif text-3xl font-semibold text-gray-900">That stopped partway</h1>
                <p class="mt-3 text-gray-600">Your photos are safe. Pick up where it left off.</p>
                <button type="button" class="mt-5 cursor-pointer rounded-lg bg-clay-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-clay-700" @click="look">Carry on</button>
            </template>
            <div class="mt-10 flex flex-wrap justify-center gap-1.5">
                <img v-for="p in photos.filter((x) => x.thumb).slice(0, 24)" :key="p.id" :src="p.thumb" alt="" class="h-14 w-14 rounded object-cover" />
            </div>
        </div>

        <p v-else-if="!photos.length" class="mt-10 text-gray-600">There’s nothing here yet. <Link :href="route('events.album', event.id)" class="text-sage-900 underline">Add photos from the album.</Link></p>

        <template v-else>
            <header class="mt-3 max-w-3xl">
                <h1 class="font-serif text-3xl font-semibold text-gray-900 sm:text-4xl">{{ isAlbum ? 'Pick what leads each moment' : 'Here’s what we’d put in' }}</h1>
                <p class="mt-2 text-gray-600">
                    <template v-if="isAlbum">Highlights are what people see first. Everything else stays in the album, a tap away.</template>
                    <template v-else>{{ inAlbum.length }} of {{ plural(list.length, 'photo') }}, with {{ plural(highlights.length, 'highlight') }}. Nothing is shared until you add them.</template>
                    Star a photo to make it a highlight.
                </p>
                <p v-if="batch.by_hand" class="mt-3 rounded-lg bg-gold-50 px-4 py-2.5 text-sm text-gold-950">
                    {{ batch.claude ? 'Claude couldn’t look at some of these, so they were only checked for repeats and blur. Give them a closer look yourself.' : 'These were only checked for repeats and blur, because Claude isn’t connected to the site yet. Closed eyes and poor framing are yours to catch.' }}
                </p>
            </header>

            <!-- The people it was about -->
            <section v-if="key_people.length" class="mt-6 rounded-2xl border border-sage-200 bg-sage-50/60 p-4 sm:p-5">
                <h2 class="font-semibold text-gray-900">Are they in it?</h2>
                <p class="text-sm text-gray-600">Choose someone, then tap the photos they’re in. Their best one becomes a highlight.</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <button v-for="k in key_people" :key="k.id" type="button" :aria-pressed="tagging?.id === k.id"
                            :class="['flex cursor-pointer items-center gap-2.5 rounded-xl border px-3 py-2 text-left transition', tagging?.id === k.id ? 'border-sage-900 bg-sage-900 text-white' : 'border-gray-200 bg-white hover:border-sage-400']"
                            @click="tagging = tagging?.id === k.id ? null : k">
                        <Avatar :name="k.name" :src="k.avatar" size="h-9 w-9 text-xs" />
                        <span><span class="block text-sm font-medium">{{ k.name }} <span :class="['font-normal', tagging?.id === k.id ? 'text-white/70' : 'text-gray-500']">{{ roles[k.role] }}</span></span>
                            <span :class="['block text-xs', tagging?.id === k.id ? 'text-white/80' : presence(list, k).highlights ? 'text-sage-800' : 'text-clay-700']">{{ standing(k) }}</span></span>
                    </button>
                </div>
            </section>
            <div v-if="tagging" class="sticky top-0 z-20 -mx-1 mt-3 flex items-center justify-between gap-3 rounded-xl bg-sage-900 px-4 py-2.5 text-sm text-white shadow-lg">
                <span>{{ tagError ? 'That tag didn’t save. Try again.' : `Tap every photo ${tagging.name} is in.` }}</span>
                <button type="button" class="cursor-pointer rounded-lg bg-white px-3 py-1 font-medium text-sage-900" @click="tagging = null">Done</button>
            </div>

            <!-- What goes in, moment by moment -->
            <section v-for="s in sections" :key="s.key" class="mt-9">
                <div class="flex items-baseline gap-3">
                    <input v-if="s.moment && !s.chapter_id" v-model="s.moment.title" type="text" maxlength="120" aria-label="Name of this moment"
                           class="field-sizing-content min-w-24 max-w-[70%] rounded-md border border-transparent bg-transparent px-1 py-0.5 font-serif text-2xl font-semibold text-gray-900 underline decoration-gray-300 decoration-dashed underline-offset-4 hover:border-gray-200 focus:border-sage-700 focus:bg-white focus:no-underline" />
                    <h2 v-else class="font-serif text-2xl font-semibold text-gray-900">{{ s.title }}</h2>
                    <span class="shrink-0 text-sm text-gray-500">{{ plural(s.photos.length, 'photo') }}</span>
                </div>
                <ul class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-6">
                    <li v-for="p in s.photos" :key="p.id" class="relative">
                        <button type="button" :aria-label="tagging ? `Tag ${tagging.name}` : p.about || 'Open photo'" :aria-pressed="tagging ? p.people.includes(tagging.id) : undefined"
                                :class="['block aspect-square w-full cursor-pointer overflow-hidden rounded-lg bg-stone-200', tagging && p.people.includes(tagging.id) ? 'ring-4 ring-sage-700' : p.pick === 'highlight' ? 'ring-3 ring-gold-400' : '']" @click="open(p)">
                            <video v-if="p.kind === 'video'" :src="`${p.src}#t=0.1`" preload="metadata" muted playsinline class="h-full w-full object-cover" />
                            <img v-else :src="p.thumb" alt="" loading="lazy" class="h-full w-full object-cover" />
                        </button>
                        <span v-if="p.kind === 'video'" class="pointer-events-none absolute bottom-1.5 right-1.5 rounded bg-black/60 px-1.5 py-0.5 text-xs text-white">▶ Clip</span>
                        <template v-if="!tagging">
                            <button type="button" :aria-pressed="p.pick === 'highlight'" aria-label="Highlight" :class="['absolute left-1.5 top-1.5 flex h-9 w-9 cursor-pointer items-center justify-center rounded-full text-lg shadow', p.pick === 'highlight' ? 'bg-gold-400 text-gold-950' : 'bg-black/45 text-white hover:bg-black/65']" @click="toggleStar(p)">★</button>
                            <button v-if="!isAlbum" type="button" aria-label="Leave out" class="absolute right-1.5 top-1.5 flex h-9 w-9 cursor-pointer items-center justify-center rounded-full bg-black/45 text-white shadow hover:bg-black/65" @click="toggleIn(p)">✕</button>
                            <button v-if="!isAlbum && others(p)" type="button" class="absolute bottom-1.5 left-1.5 cursor-pointer rounded-full bg-white/95 px-2.5 py-1 text-xs font-medium text-gray-900 shadow hover:bg-white" @click="comparing = p">{{ others(p) }} similar</button>
                        </template>
                    </li>
                </ul>
            </section>

            <!-- What we'd leave out, and why -->
            <section v-if="out.length" class="mt-12 border-t border-gray-200 pt-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <button type="button" class="cursor-pointer text-left" :aria-expanded="showOut" @click="showOut = !showOut">
                        <span class="text-lg font-semibold text-gray-900">Left out: {{ out.length }} {{ showOut ? '▴' : '▾' }}</span>
                        <span class="block text-sm text-gray-500">Only you can see these. Tap one to put it back.</span>
                    </button>
                    <button type="button" class="cursor-pointer rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm" @click="keepAll">Put them all in</button>
                </div>
                <ul v-if="showOut" class="mt-4 grid grid-cols-3 gap-2 sm:grid-cols-5 lg:grid-cols-8">
                    <li v-for="p in out" :key="p.id">
                        <button type="button" aria-label="Put this photo back in" class="block aspect-square w-full cursor-pointer overflow-hidden rounded-lg bg-stone-200 opacity-70 transition hover:opacity-100" @click="tagging ? tag(p, tagging.id) : toggleIn(p)">
                            <img v-if="p.thumb" :src="p.thumb" alt="" loading="lazy" class="h-full w-full object-cover" />
                            <video v-else :src="`${p.src}#t=0.1`" preload="metadata" muted class="h-full w-full object-cover" />
                        </button>
                        <p class="mt-1 text-xs leading-snug text-gray-500">{{ reasonFor(p) }}</p>
                    </li>
                </ul>
                <div class="mt-4 text-sm">
                    <button v-if="batch.status === 'published' && !asking" type="button" class="cursor-pointer text-gray-500 underline hover:text-red-700" @click="asking = true">Delete these {{ out.length }}</button>
                    <p v-else-if="asking" class="text-gray-700">This can’t be undone.
                        <button type="button" class="ml-2 cursor-pointer font-medium text-red-700 underline" @click="discard">Delete them</button>
                        <button type="button" class="ml-3 cursor-pointer underline" @click="asking = false">Keep them</button>
                    </p>
                </div>
            </section>

            <div class="sticky bottom-0 z-20 -mx-4 mt-10 border-t border-gray-200 bg-white/95 px-4 py-3 backdrop-blur sm:mx-0 sm:rounded-t-xl sm:border-x">
                <p v-for="e in errors.list" :key="e" class="mb-2 text-sm text-red-700">{{ e }}</p>
                <div class="flex items-center justify-between gap-4">
                    <p class="text-sm text-gray-600">{{ plural(highlights.length, 'highlight') }}<template v-if="!isAlbum && out.length"> · {{ out.length }} left out</template></p>
                    <button type="button" :disabled="saving || !inAlbum.length" class="cursor-pointer rounded-lg bg-clay-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-clay-700 disabled:opacity-50" @click="publish">
                        {{ isAlbum ? 'Use these highlights' : `Add ${plural(inAlbum.length, 'photo')}` }}
                    </button>
                </div>
            </div>
        </template>

        <!-- One photo, large -->
        <Lightbox :open="!!shown" label="Photo" @close="viewing = null">
            <div v-if="shown" class="flex max-h-full w-full max-w-5xl cursor-default flex-col items-center gap-3" @click.stop>
                <video v-if="shown.kind === 'video'" :src="shown.src" controls playsinline class="max-h-[62vh] w-auto rounded-lg" />
                <img v-else :src="shown.src" alt="" class="max-h-[62vh] w-auto rounded-lg object-contain" />
                <div class="flex flex-wrap items-center justify-center gap-2 text-sm">
                    <button type="button" class="cursor-pointer rounded-lg bg-white/15 px-3 py-2 text-white" @click="step(-1)">← Prev</button>
                    <button type="button" :aria-pressed="shown.pick === 'highlight'" :class="['cursor-pointer rounded-lg px-3 py-2 font-medium', shown.pick === 'highlight' ? 'bg-gold-400 text-gold-950' : 'bg-white/15 text-white']" @click="toggleStar(shown)">★ Highlight</button>
                    <button v-if="!isAlbum" type="button" class="cursor-pointer rounded-lg bg-white/15 px-3 py-2 text-white" @click="toggleIn(shown)">{{ shown.pick === 'out' ? 'Put it in' : 'Leave it out' }}</button>
                    <select v-if="moments.length && !isAlbum" v-model="shown.moment" aria-label="Moment" class="rounded-lg bg-white px-2 py-2 text-gray-900">
                        <option :value="null">Not in a moment</option>
                        <option v-for="m in moments" :key="m.key" :value="m.key">{{ m.title }}</option>
                    </select>
                    <button type="button" class="cursor-pointer rounded-lg bg-white/15 px-3 py-2 text-white" @click="step(1)">Next →</button>
                </div>
                <div v-if="people.length" class="flex max-h-24 flex-wrap justify-center gap-1.5 overflow-y-auto">
                    <button v-for="p in people" :key="p.id" type="button" :aria-pressed="shown.people.includes(p.id)"
                            :class="['cursor-pointer rounded-full px-2.5 py-1 text-xs', shown.people.includes(p.id) ? 'bg-white text-sage-950' : 'bg-white/15 text-white/85 hover:bg-white/25']" @click="tag(shown, p.id)">{{ p.name }}</button>
                </div>
            </div>
        </Lightbox>

        <!-- Takes of the same shot, side by side -->
        <Lightbox :open="!!comparing" label="Choose the best take" @close="comparing = null">
            <div v-if="comparing" class="max-h-[88vh] w-full max-w-5xl cursor-default overflow-y-auto" @click.stop>
                <p class="mb-3 text-center text-white">Tap the take you like best.</p>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <button v-for="p in compared" :key="p.id" type="button" :class="['relative cursor-pointer overflow-hidden rounded-lg', !p.better ? 'ring-4 ring-gold-400' : 'opacity-85 hover:opacity-100']" @click="swapTake(list, p); comparing = null">
                        <img :src="p.src" alt="" loading="lazy" class="w-full" />
                        <span class="absolute bottom-2 left-2 rounded-full bg-black/60 px-2.5 py-1 text-xs text-white">{{ !p.better ? 'Picked' : p.issues.length ? reasonFor({ ...p, better: null }) : 'Use this one' }}</span>
                    </button>
                </div>
            </div>
        </Lightbox>
    </AppLayout>
</template>

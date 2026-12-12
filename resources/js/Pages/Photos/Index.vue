<script setup>
import { computed, ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PhotoMosaic from '@/Components/PhotoMosaic.vue'
import PhotoViewer from '@/Components/PhotoViewer.vue'
import PhotoUploader from '@/Components/PhotoUploader.vue'
import { shortDate } from '@/format.js'

// The Photos section, after TrojanConnect's photos page: the albums (one per
// event) on a shelf, then the wall of everything, newest first. An album
// narrows the wall; "Family photos" are the ones that belong to no event.
const props = defineProps({
    photos: { type: Object, required: true },
    albums: { type: Array, default: () => [] },
    album: { type: [Object, null], default: null },
    filter: { type: [String, null], default: null },
    uploadTo: { type: Array, default: () => [] },
    people: { type: Array, default: () => [] },
})

const viewing = ref(null)
const adding = ref(false)
const items = ref([...props.photos.data])
const nextUrl = ref(props.photos.next)
const stills = computed(() => items.value.filter((p) => p.kind !== 'video'))
const clips = computed(() => items.value.filter((p) => p.kind === 'video'))

const more = () => router.get(nextUrl.value, {}, {
    preserveState: true, preserveScroll: true, only: ['photos'],
    onSuccess: (page) => { items.value.push(...page.props.photos.data); nextUrl.value = page.props.photos.next },
})

const heading = computed(() => props.album?.title || (props.filter === 'family' ? 'Family photos' : 'Photos'))
const chip = (active) => ['shrink-0 rounded-full px-3 py-1.5 text-sm font-medium transition', active ? 'bg-blue-900 text-white' : 'bg-white text-gray-700 ring-1 ring-gray-200 hover:ring-blue-300']
</script>

<template>
    <AppLayout :title="heading">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p v-if="album" class="text-sm"><Link :href="route('photos')" class="text-blue-900 hover:text-blue-700">Photos</Link> › album</p>
                <h1 class="text-3xl font-bold tracking-tight text-gray-900">{{ heading }}</h1>
                <p class="mt-1 text-gray-500">
                    <template v-if="album">{{ shortDate(album.date) }} · {{ photos.total }} {{ photos.total === 1 ? 'item' : 'items' }} · <Link :href="route('events.show', album.id)" class="text-blue-900 hover:text-blue-700">the event page →</Link></template>
                    <template v-else>Every picture and clip from every gathering you were invited to, in one place.</template>
                </p>
            </div>
            <button type="button" class="rounded-lg bg-blue-900 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800" @click="adding = !adding">Add photos</button>
        </div>

        <PhotoUploader v-if="adding" class="mt-6" :event-id="album?.id ?? null" :events="uploadTo" :people="people" @done="adding = false" />

        <!-- The album shelf -->
        <div v-if="!album && albums.length" class="mt-8">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-gray-900">Albums</h2>
            <div class="mt-3 flex snap-x gap-4 overflow-x-auto pb-3">
                <Link v-for="a in albums" :key="a.id" :href="route('photos', { album: a.id })" class="group w-48 shrink-0 snap-start">
                    <div class="grid aspect-square grid-cols-2 grid-rows-2 gap-0.5 overflow-hidden rounded-xl bg-gray-200">
                        <img v-for="(src, i) in a.covers" :key="i" :src="src" alt="" loading="lazy" :class="['h-full w-full object-cover', a.covers.length === 1 ? 'col-span-2 row-span-2' : '']" />
                    </div>
                    <p class="mt-2 truncate text-sm font-semibold text-gray-900 group-hover:text-blue-900">{{ a.title }}</p>
                    <p class="text-xs text-gray-500">{{ shortDate(a.date) }} · {{ a.count }}</p>
                </Link>
            </div>
        </div>

        <div v-if="!album" class="mt-6 flex gap-2 overflow-x-auto">
            <Link :href="route('photos')" :class="chip(!filter)">Everything</Link>
            <Link :href="route('photos', { show: 'family' })" :class="chip(filter === 'family')">Family photos</Link>
        </div>

        <section v-if="clips.length" class="mt-8">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-gray-900">Clips</h2>
            <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <figure v-for="v in clips" :key="v.id">
                    <video :src="v.src" controls preload="metadata" playsinline class="aspect-video w-full rounded-lg bg-black"></video>
                    <figcaption class="mt-1 text-xs text-gray-500">
                        <Link :href="route('photos.show', v.id)" class="hover:text-blue-900">{{ v.caption || 'Clip' }}</Link>
                    </figcaption>
                </figure>
            </div>
        </section>

        <section class="mt-8">
            <PhotoMosaic v-if="stills.length" :photos="stills" @open="viewing = $event" />
            <p v-else-if="!clips.length" class="rounded-xl border border-dashed border-gray-300 bg-white p-10 text-center text-gray-500">No photos here yet. Be the first to add some.</p>
            <div v-if="nextUrl" class="mt-6 text-center">
                <button type="button" class="rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm font-medium text-blue-900 hover:border-blue-200" @click="more">Show more</button>
            </div>
        </section>

        <PhotoViewer v-model:current="viewing" :photos="stills" />
    </AppLayout>
</template>

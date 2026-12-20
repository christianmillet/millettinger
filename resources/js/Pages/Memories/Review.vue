<script setup>
import { Link, router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'

// What the image filter held back, for hosts. Release what it got wrong (a
// baby in the bath, a day at the beach); remove the rest for good.
defineProps({ photos: { type: Array, default: () => [] } })

const release = (p) => router.post(route('review.release', p.id), {}, { preserveScroll: true })
const remove = (p) => {
    if (window.confirm('Remove this photo for good?')) router.delete(route('review.remove', p.id), { preserveScroll: true })
}
</script>

<template>
    <AppLayout title="Photos to review">
        <p class="text-sm"><Link :href="route('memories')" class="text-blue-900 hover:text-blue-700">Memories</Link> › review</p>
        <h1 class="text-3xl font-bold tracking-tight text-gray-900">Photos to review</h1>
        <p class="mt-1 max-w-2xl text-gray-500">The image filter held these back, so nobody else has seen them. Release any it got wrong. Only hosts see this page.</p>

        <div v-if="photos.length" class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            <figure v-for="p in photos" :key="p.id" class="overflow-hidden rounded-xl border border-gray-200 bg-white">
                <video v-if="p.kind === 'video'" :src="p.src" controls preload="metadata" class="aspect-video w-full bg-black"></video>
                <img v-else :src="p.thumb || p.src" alt="" class="aspect-[4/3] w-full object-cover blur-xl transition hover:blur-none" />
                <figcaption class="space-y-2 p-4 text-sm">
                    <p class="text-gray-900">From <strong>{{ p.uploaded_by || 'someone' }}</strong>
                        <template v-if="p.moment"> for <Link :href="route('memories.show', p.moment.id)" class="text-blue-900 hover:underline">{{ p.moment.title }}</Link></template>
                        <template v-else-if="p.event"> for <Link :href="route('events.show', p.event.id)" class="text-blue-900 hover:underline">{{ p.event.title }}</Link></template>
                    </p>
                    <p class="text-xs text-gray-500">{{ p.note }}</p>
                    <div class="flex gap-2 pt-1">
                        <button type="button" class="cursor-pointer rounded-lg bg-blue-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-blue-800" @click="release(p)">Release</button>
                        <button type="button" class="cursor-pointer rounded-lg border border-gray-200 px-3 py-1.5 text-sm text-red-700 hover:bg-red-50" @click="remove(p)">Remove</button>
                    </div>
                </figcaption>
            </figure>
        </div>
        <p v-else class="mt-8 rounded-xl border border-dashed border-gray-300 bg-white p-10 text-center text-gray-500">Nothing waiting. Every photo so far has been cleared.</p>
    </AppLayout>
</template>

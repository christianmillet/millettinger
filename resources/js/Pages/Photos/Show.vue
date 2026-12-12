<script setup>
import { ref } from 'vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import CommentThread from '@/Components/CommentThread.vue'
import { shortDate } from '@/format.js'

// One photo or clip on its own page: large, who's in it, and the comments.
// Anyone who can see it may tag people; its owner may re-caption or remove it.
const props = defineProps({
    photo: { type: Object, required: true },
    comments: { type: Array, default: () => [] },
    everyone: { type: Array, default: () => [] },
    newer: { type: [Number, null], default: null },
    older: { type: [Number, null], default: null },
})

const tagging = ref(false)
const form = useForm({ caption: props.photo.caption || '', people: props.photo.people.map((p) => p.id) })
const save = () => form.patch(route('photos.update', props.photo.id), { preserveScroll: true, onSuccess: () => { tagging.value = false } })
const remove = () => router.delete(route('photos.destroy', props.photo.id))
const back = props.photo.event ? route('photos', { album: props.photo.event.id }) : route('photos', { show: 'family' })
</script>

<template>
    <AppLayout :title="photo.caption || 'Photo'" :framed="false">
        <section class="bg-gray-950">
            <div class="page-frame flex items-center justify-between py-3 text-sm text-white/70">
                <Link :href="back" class="hover:text-white">← {{ photo.event?.title || 'Family photos' }}</Link>
                <span class="flex gap-4">
                    <Link v-if="newer" :href="route('photos.show', newer)" class="hover:text-white">‹ Newer</Link>
                    <Link v-if="older" :href="route('photos.show', older)" class="hover:text-white">Older ›</Link>
                </span>
            </div>
            <div class="flex justify-center pb-6">
                <video v-if="photo.kind === 'video'" :src="photo.src" controls playsinline class="max-h-[75vh] w-auto max-w-full"></video>
                <img v-else :src="photo.src" :alt="photo.caption || 'Photo'" class="max-h-[75vh] w-auto max-w-full object-contain" />
            </div>
        </section>

        <div class="page-frame grid gap-10 py-8 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <div>
                <p v-if="photo.caption" class="text-lg text-gray-900">{{ photo.caption }}</p>
                <p class="mt-1 text-sm text-gray-500">
                    <template v-if="photo.uploaded_by">Added by {{ photo.uploaded_by }} · </template>{{ shortDate(photo.at) }}
                    <template v-if="photo.event"> · <Link :href="route('events.show', photo.event.id)" class="text-blue-900 hover:text-blue-700">{{ photo.event.title }}</Link></template>
                </p>
                <h2 class="mt-8 text-sm font-semibold uppercase tracking-wide text-gray-900">Comments</h2>
                <CommentThread class="mt-4" on="photo" :id="photo.id" :comments="comments" />
            </div>

            <aside class="space-y-6">
                <div>
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold uppercase tracking-wide text-gray-900">In this {{ photo.kind === 'video' ? 'clip' : 'photo' }}</h2>
                        <button type="button" class="text-sm font-medium text-blue-900 hover:text-blue-700" @click="tagging = !tagging">{{ tagging ? 'Cancel' : 'Tag people' }}</button>
                    </div>
                    <div v-if="!tagging" class="mt-3 flex flex-wrap gap-2">
                        <Link v-for="p in photo.people" :key="p.id" :href="route('people.show', p.id)" class="rounded-full bg-white px-3 py-1 text-sm ring-1 ring-gray-200 hover:ring-blue-300">{{ p.name }}</Link>
                        <p v-if="!photo.people.length" class="text-sm text-gray-500">Nobody tagged yet.</p>
                    </div>
                    <form v-else class="mt-3 space-y-3" @submit.prevent="save">
                        <textarea v-if="photo.can_edit" v-model="form.caption" rows="2" placeholder="Caption" class="w-full rounded-lg border-gray-300 text-sm"></textarea>
                        <select v-model="form.people" multiple size="8" class="w-full rounded-lg border-gray-300 text-sm">
                            <option v-for="p in everyone" :key="p.id" :value="p.id">{{ p.name }}</option>
                        </select>
                        <button :disabled="form.processing" class="rounded-lg bg-blue-900 px-4 py-2 text-sm font-medium text-white">Save</button>
                    </form>
                </div>
                <div class="flex gap-3 text-sm">
                    <a :href="photo.src" download class="font-medium text-blue-900 hover:text-blue-700">Download</a>
                    <button v-if="photo.can_edit" type="button" class="text-gray-500 hover:text-red-600" @click="remove">Remove</button>
                </div>
            </aside>
        </div>
    </AppLayout>
</template>

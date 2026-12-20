<script setup>
import { computed, ref } from 'vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import Avatar from '@/Components/Avatar.vue'
import Card from '@/Components/Card.vue'
import CommentThread from '@/Components/CommentThread.vue'
import PhotoMosaic from '@/Components/PhotoMosaic.vue'
import PhotoViewer from '@/Components/PhotoViewer.vue'

// One moment: its photos, what happened, who it's about and who was there,
// and an "add yours" for everyone who was, so one dinner is one moment with
// everyone's pictures rather than five posts.
const props = defineProps({
    moment: { type: Object, required: true },
    comments: { type: Array, default: () => [] },
    canUntag: { type: Array, default: () => [] },
})

const viewing = ref(null)
const adding = ref(false)
const stills = computed(() => props.moment.photos.filter((p) => p.kind !== 'video'))
const clips = computed(() => props.moment.photos.filter((p) => p.kind === 'video'))

const upload = useForm({ photos: [] })
const pick = (e) => { upload.photos = Array.from(e.target.files || []) }
const addYours = () => upload.post(route('memories.photos', props.moment.id), {
    forceFormData: true, preserveScroll: true, onSuccess: () => { upload.reset(); adding.value = false },
})
const untag = (p) => router.delete(route('memories.untag', [props.moment.id, p.id]), { preserveScroll: true })
const remove = () => {
    if (window.confirm('Remove this moment and the photos you added to it?')) router.delete(route('memories.destroy', props.moment.id))
}
</script>

<template>
    <AppLayout :title="moment.title">
        <p class="text-sm"><Link :href="route('memories')" class="text-blue-900 hover:text-blue-700">Memories</Link> › moment</p>

        <div class="mt-1 flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <p v-if="moment.milestone || moment.kind !== 'everyday'" class="flex flex-wrap items-center gap-2">
                    <span :class="['rounded-full px-2.5 py-0.5 text-xs font-semibold', moment.milestone ? 'bg-amber-400 text-amber-950' : 'bg-gray-200 text-gray-800']">{{ moment.kind_label }}</span>
                    <span v-if="moment.owner" class="text-xs text-gray-500">{{ moment.owner }}</span>
                </p>
                <h1 class="mt-1 text-3xl font-bold tracking-tight text-gray-900">{{ moment.title }}</h1>
                <p class="mt-1 text-gray-500">
                    {{ moment.when }}<template v-if="moment.place"> · {{ moment.place }}</template>
                    <template v-if="moment.event"> · <Link :href="route('events.show', moment.event.id)" class="text-blue-900 hover:text-blue-700">{{ moment.event.title }}</Link></template>
                </p>
            </div>
            <div class="flex gap-2">
                <button v-if="moment.can_add" type="button" class="cursor-pointer rounded-lg bg-blue-900 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800" @click="adding = !adding">
                    {{ adding ? 'Cancel' : 'Add yours' }}
                </button>
                <Link v-if="moment.can_edit" :href="route('memories.edit', moment.id)" class="rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm font-medium text-blue-900 hover:bg-blue-50">Edit</Link>
                <button v-if="moment.can_edit" type="button" class="cursor-pointer rounded-lg px-3 py-2 text-sm text-gray-500 hover:text-red-700" @click="remove">Remove</button>
            </div>
        </div>

        <Card v-if="adding" dense class="mt-5">
            <input type="file" accept="image/*,video/*" multiple class="block w-full text-sm text-gray-600 file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-3 file:py-1.5 file:text-blue-900" @change="pick" />
            <p class="mt-1 text-xs text-gray-400">Your photos join this moment and everyone in it is tagged. Each one is checked by the image filter first.</p>
            <p v-for="(e, k) in upload.errors" :key="k" class="mt-1 text-xs text-red-600">{{ e }}</p>
            <div class="mt-3 flex justify-end">
                <button type="button" :disabled="!upload.photos.length || upload.processing" class="cursor-pointer rounded-lg bg-blue-900 px-4 py-1.5 text-sm font-medium text-white disabled:opacity-50" @click="addYours">
                    {{ upload.progress ? `Uploading… ${upload.progress.percentage}%` : `Add ${upload.photos.length || ''}` }}
                </button>
            </div>
        </Card>

        <p v-if="moment.mine_held" class="mt-5 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
            {{ moment.mine_held === 1 ? 'One of your photos here is' : `${moment.mine_held} of your photos here are` }} waiting for a host to check {{ moment.mine_held === 1 ? 'it' : 'them' }}.
        </p>

        <div class="mt-6 grid gap-8 lg:grid-cols-[minmax(0,1fr)_320px]">
            <div class="space-y-6">
                <p v-if="moment.story" class="max-w-prose whitespace-pre-line text-[17px] leading-relaxed text-gray-800">{{ moment.story }}</p>
                <PhotoMosaic v-if="stills.length" :photos="stills" @open="viewing = $event" />
                <div v-if="clips.length" class="grid gap-3 sm:grid-cols-2">
                    <video v-for="v in clips" :key="v.id" :src="v.src" controls preload="metadata" playsinline class="aspect-video w-full rounded-lg bg-black"></video>
                </div>
                <p v-if="!moment.photos.length" class="rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-500">No photos yet.</p>

                <section>
                    <h2 class="text-sm font-semibold uppercase tracking-wide text-gray-900">Comments</h2>
                    <CommentThread class="mt-3" on="moment" :id="moment.id" :comments="comments" />
                </section>
            </div>

            <aside class="space-y-4">
                <Card v-if="moment.about.length" title="About">
                    <ul class="space-y-2">
                        <li v-for="p in moment.about" :key="p.id" class="flex items-center gap-2.5">
                            <Link :href="route('people.show', p.id)" class="flex min-w-0 flex-1 items-center gap-2.5 text-sm font-medium hover:text-blue-900">
                                <Avatar :name="p.name" :src="p.avatar" size="h-8 w-8 text-xs" />{{ p.name }}
                            </Link>
                            <button v-if="canUntag.includes(p.id)" type="button" class="cursor-pointer text-xs text-gray-400 hover:text-red-600" @click="untag(p)">Take out</button>
                        </li>
                    </ul>
                </Card>
                <Card v-if="moment.there.length" title="Was there">
                    <ul class="space-y-2">
                        <li v-for="p in moment.there" :key="p.id" class="flex items-center gap-2.5">
                            <Link :href="route('people.show', p.id)" class="flex min-w-0 flex-1 items-center gap-2.5 text-sm hover:text-blue-900">
                                <Avatar :name="p.name" :src="p.avatar" size="h-8 w-8 text-xs" />{{ p.name }}
                            </Link>
                            <button v-if="canUntag.includes(p.id)" type="button" class="cursor-pointer text-xs text-gray-400 hover:text-red-600" @click="untag(p)">Take out</button>
                        </li>
                    </ul>
                </Card>
                <Card v-if="moment.pets.length" title="Pets">
                    <div class="flex flex-wrap gap-2">
                        <Link v-for="p in moment.pets" :key="p.id" :href="route('pets.show', p.id)" class="flex items-center gap-2 rounded-full border border-gray-200 py-1 pl-1 pr-3 text-sm hover:border-blue-200">
                            <Avatar :name="p.name" :src="p.avatar" size="h-7 w-7 text-xs" />{{ p.name }}
                        </Link>
                    </div>
                </Card>
                <Card title="Who sees it">
                    <p class="text-sm text-gray-600">{{ moment.audience }}</p>
                    <p class="mt-2 text-xs text-gray-400">Posted by {{ moment.posted_by }} on {{ new Date(moment.posted_at).toLocaleDateString(undefined, { month: 'long', day: 'numeric', year: 'numeric' }) }}</p>
                </Card>
            </aside>
        </div>

        <PhotoViewer v-model:current="viewing" :photos="stills" />
    </AppLayout>
</template>

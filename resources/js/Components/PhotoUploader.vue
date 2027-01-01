<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import Card from '@/Components/Card.vue'
import { api, upload } from '@/api.js'
import { inParallel } from '@/curate.js'

// Add one or many photos: to an event's album, or as family photos with no
// event. A handful go straight in, with a caption and tags. A pile for an
// event goes up one by one and on to the review page, where the best are
// already picked out.
const props = defineProps({
    eventId: { type: Number, default: null },
    events: { type: Array, default: () => [] },
    people: { type: Array, default: () => [] },
    tag: { type: Number, default: null },
    chapters: { type: Array, default: () => [] },
})
const emit = defineEmits(['done'])

// From this many on, sorting is worth it; past the second, it's the only way up.
const PILE = 4
const MOST_AT_ONCE = 30

const form = useForm({ photos: [], event_id: props.eventId, chapter_id: null, caption: '', people: props.tag ? [props.tag] : [] })
const count = computed(() => form.photos.length)
const wantSorting = ref(true)
const canSort = computed(() => form.event_id && count.value >= PILE)
const sorting = computed(() => canSort.value && (wantSorting.value || count.value > MOST_AT_ONCE))
const tooMany = computed(() => !form.event_id && count.value > MOST_AT_ONCE)

const input = ref(null)
const over = ref(false)
const take = (files) => { form.photos = Array.from(files || []).filter((f) => /^(image|video)\//.test(f.type) || /\.(heic|heif)$/i.test(f.name)) }
const drop = (e) => { over.value = false; if (!going.value) take(e.dataTransfer?.files) }

const submit = () => form.post(route('photos.store'), {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => { form.reset(); emit('done') },
})

// The pile: three at a time, each one tried twice, then the ones that made it go to review.
const going = ref(false)
const sent = ref(0)
const problems = ref([])
const batch = ref(null)
const total = ref(0)
const sendPile = async (files) => {
    going.value = true
    sent.value = 0
    total.value = files.length
    problems.value = []
    try {
        batch.value ??= await api('POST', route('batches.store', form.event_id))
    } catch {
        problems.value = [{ item: null, error: new Error('Couldn’t start. Check your connection and try again.') }]
        going.value = false
        return
    }
    const one = (file) => upload(route('batches.add', batch.value.id), { photo: file, taken: file.lastModified })
    problems.value = await inParallel(files, 3, async (file) => {
        try { await one(file) } catch { await one(file) }
        sent.value++
    })
    going.value = false
    if (!problems.value.length) review()
}
const review = () => router.visit(batch.value.url)
const start = () => (sorting.value ? sendPile(form.photos) : submit())

const warn = (e) => { if (going.value) e.preventDefault() }
onMounted(() => window.addEventListener('beforeunload', warn))
onBeforeUnmount(() => window.removeEventListener('beforeunload', warn))

const errors = computed(() => Object.entries(form.errors).filter(([k]) => k.startsWith('photos')).map(([, v]) => v))
</script>

<template>
    <Card dense>
        <div class="space-y-3">
            <div v-if="going" class="py-6 text-center" role="status">
                <p class="font-medium text-gray-900">Uploading {{ sent }} of {{ total }}</p>
                <div class="mx-auto mt-3 h-2 max-w-md overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-sage-700 transition-all" :style="{ width: `${(sent / total) * 100}%` }" /></div>
                <p class="mt-3 text-sm text-gray-500">Keep this page open. Next you’ll see the best ones picked out, and nothing is shared until you say so.</p>
            </div>
            <template v-else>
                <button type="button"
                        :class="['block w-full cursor-pointer rounded-xl border-2 border-dashed px-5 py-8 text-center transition', over ? 'border-sage-700 bg-sage-50' : 'border-gray-300 hover:border-sage-400 hover:bg-sage-50/50']"
                        @click="input.click()" @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="drop">
                    <span class="block font-medium text-sage-900">{{ count ? `${count} chosen. Tap to choose again` : 'Choose photos and clips' }}</span>
                    <span class="mt-1 block text-sm text-gray-500">{{ form.event_id ? 'Bring the whole camera roll from the day, or drop files here. We’ll help pick the best.' : 'Or drop files here.' }}</span>
                </button>
                <input ref="input" type="file" accept="image/*,video/*,.heic,.heif" multiple class="sr-only" tabindex="-1" aria-label="Choose photos and clips" @change="take($event.target.files)" />
                <p v-for="(e, i) in errors" :key="i" class="text-xs text-red-600">{{ e }}</p>
                <div v-if="problems.length" class="rounded-lg bg-gold-50 px-4 py-3 text-sm text-gold-950">
                    <p class="font-medium">{{ problems[0].item ? `${problems.length} didn’t upload` : problems[0].error.message }}</p>
                    <ul v-if="problems[0].item" class="mt-1 max-h-32 space-y-0.5 overflow-y-auto text-xs">
                        <li v-for="(p, i) in problems" :key="i">{{ p.item.name }}: {{ p.error.message }}</li>
                    </ul>
                    <div v-if="problems[0].item" class="mt-2 flex gap-3">
                        <button type="button" class="cursor-pointer font-medium underline" @click="sendPile(problems.map((p) => p.item))">Try those again</button>
                        <button v-if="total > problems.length" type="button" class="cursor-pointer font-medium underline" @click="review">Go on without them</button>
                    </div>
                </div>
                <label v-if="!eventId && events.length" class="block text-xs text-gray-500">Album
                    <select v-model="form.event_id" class="mt-1 w-full rounded-md border border-gray-200 px-2 py-1.5 text-sm" @change="batch = null">
                        <option :value="null">Family photos (no event)</option>
                        <option v-for="e in events" :key="e.id" :value="e.id">{{ e.title }}</option>
                    </select>
                </label>
                <label v-if="canSort && count <= MOST_AT_ONCE" class="flex cursor-pointer items-start gap-2 text-sm text-gray-700">
                    <input v-model="wantSorting" type="checkbox" class="mt-0.5" />
                    <span>Help me pick the best ones</span>
                </label>
                <p v-if="sorting" class="text-xs text-gray-500">Claude looks at small copies to spot repeats, closed eyes and blurry shots. You choose what goes in.</p>
                <template v-else>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label v-if="chapters.length" class="text-xs text-gray-500">Chapter
                            <select v-model="form.chapter_id" class="mt-1 w-full rounded-md border border-gray-200 px-2 py-1.5 text-sm">
                                <option :value="null">Not sure (the host can sort it)</option>
                                <option v-for="c in chapters" :key="c.id" :value="c.id">{{ c.title }}</option>
                            </select>
                        </label>
                        <label class="text-xs text-gray-500">Caption
                            <input v-model="form.caption" type="text" maxlength="500" placeholder="Optional" class="mt-1 w-full rounded-md border border-gray-200 px-2 py-1.5 text-sm" />
                        </label>
                    </div>
                    <div v-if="people.length">
                        <p class="text-xs text-gray-500">Who’s in them?</p>
                        <div class="mt-1 flex max-h-32 flex-wrap gap-1.5 overflow-y-auto">
                            <label v-for="p in people" :key="p.id"
                                   :class="['cursor-pointer rounded-full border px-2.5 py-0.5 text-xs', form.people.includes(p.id) ? 'border-sage-900 bg-sage-50 text-sage-900' : 'border-gray-200 text-gray-600 hover:border-sage-200']">
                                <input v-model="form.people" type="checkbox" :value="p.id" class="sr-only" />{{ p.name }}
                            </label>
                        </div>
                    </div>
                </template>
                <p v-if="tooMany" class="text-xs text-red-600">Family photos go up {{ MOST_AT_ONCE }} at a time. Pick an album to bring more.</p>
                <div class="flex items-center justify-end gap-3">
                    <span v-if="form.progress" class="text-xs text-gray-500">Uploading… {{ form.progress.percentage }}%</span>
                    <button type="button" :disabled="form.processing || !count || tooMany" @click="start"
                            class="cursor-pointer rounded-lg bg-clay-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-clay-700 disabled:opacity-50">
                        {{ sorting ? `Upload ${count} and pick the best` : count > 1 ? `Add ${count} photos` : 'Add photo' }}
                    </button>
                </div>
            </template>
        </div>
    </Card>
</template>

<script setup>
import { computed } from 'vue'
import { useForm } from '@inertiajs/vue3'
import Card from '@/Components/Card.vue'

// Add one or many photos: to an event's album, or as family photos with no
// event. Tag people while adding (TrojanConnect tags after; here both work).
const props = defineProps({
    eventId: { type: Number, default: null },
    events: { type: Array, default: () => [] },
    people: { type: Array, default: () => [] },
    tag: { type: Number, default: null },
    chapters: { type: Array, default: () => [] },
})
const emit = defineEmits(['done'])

const form = useForm({ photos: [], event_id: props.eventId, chapter_id: null, caption: '', people: props.tag ? [props.tag] : [] })
const count = computed(() => form.photos.length)
const pick = (e) => { form.photos = Array.from(e.target.files || []) }
const submit = () => form.post(route('photos.store'), {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => { form.reset(); emit('done') },
})
const errors = computed(() => Object.entries(form.errors).filter(([k]) => k.startsWith('photos')).map(([, v]) => v))
</script>

<template>
    <Card dense>
        <div class="space-y-3">
            <input type="file" accept="image/*,video/*" multiple @change="pick"
                   class="block w-full text-sm text-gray-600 file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-3 file:py-1.5 file:text-blue-900 hover:file:bg-blue-100" />
            <p class="text-xs text-gray-400">Photos and short clips, as many as you like. Everyone who can see the event sees its album.</p>
            <p v-for="(e, i) in errors" :key="i" class="text-xs text-red-600">{{ e }}</p>
            <div class="grid gap-3 sm:grid-cols-2">
                <label v-if="!eventId && events.length" class="text-xs text-gray-500">Album
                    <select v-model="form.event_id" class="mt-1 w-full rounded-md border border-gray-200 px-2 py-1.5 text-sm">
                        <option :value="null">Family photos (no event)</option>
                        <option v-for="e in events" :key="e.id" :value="e.id">{{ e.title }}</option>
                    </select>
                </label>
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
                           :class="['cursor-pointer rounded-full border px-2.5 py-0.5 text-xs', form.people.includes(p.id) ? 'border-blue-900 bg-blue-50 text-blue-900' : 'border-gray-200 text-gray-600 hover:border-blue-200']">
                        <input v-model="form.people" type="checkbox" :value="p.id" class="sr-only" />{{ p.name }}
                    </label>
                </div>
            </div>
            <div class="flex items-center justify-end gap-3">
                <span v-if="form.progress" class="text-xs text-gray-500">Uploading… {{ form.progress.percentage }}%</span>
                <button type="button" :disabled="form.processing || !count" @click="submit"
                        class="cursor-pointer rounded-lg bg-blue-900 px-4 py-1.5 text-sm font-medium text-white hover:bg-blue-800 disabled:opacity-50">
                    {{ count > 1 ? `Add ${count} photos` : 'Add photo' }}
                </button>
            </div>
        </div>
    </Card>
</template>

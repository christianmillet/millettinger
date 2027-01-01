<script setup>
import { computed, ref } from 'vue'
import { useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'

const props = defineProps({
    event: { type: Object, default: null },
    selection: { type: Object, required: true },
    statuses: { type: Array, required: true },
    people: { type: Array, required: true },
    households: { type: Array, required: true },
    tribes: { type: Array, required: true },
})

const form = useForm({
    title: props.event?.title ?? '',
    description: props.event?.description ?? '',
    starts_at: props.event?.starts_at ?? '',
    ends_at: props.event?.ends_at ?? '',
    all_day: props.event?.all_day ?? false,
    location: props.event?.location ?? '',
    address: props.event?.address ?? '',
    rsvp_deadline: props.event?.rsvp_deadline ?? '',
    status: props.event?.status ?? 'draft',
    is_virtual: props.event?.is_virtual ?? false,
    stream_url: props.event?.stream_url ?? '',
    cover: null,
    honorees: [...(props.event?.honorees ?? [])],
    guests: { people: [...props.selection.people], households: [...props.selection.households], tribes: [...props.selection.tribes] },
})

const search = ref('')
const matches = (name) => name.toLowerCase().includes(search.value.toLowerCase())
const shownPeople = computed(() => props.people.filter((p) => matches(p.name)))

// The guest of honor: a birthday boy, a bride and groom. Usually nobody, so it's a short pick, not a list.
const honoree = ref('')
const addHonoree = () => { if (honoree.value && !form.honorees.includes(honoree.value)) form.honorees.push(honoree.value); honoree.value = '' }
const nameOf = (id) => props.people.find((p) => p.id === id)?.name

const submit = () => {
    const options = { forceFormData: true }
    props.event ? form.post(route('events.update', props.event.id), options) : form.post(route('events.store'), options)
}
const input = 'w-full rounded-lg border border-gray-300 px-3 py-2'
</script>

<template>
    <AppLayout :title="event ? 'Edit event' : 'New event'">
        <h1 class="text-2xl font-semibold">{{ event ? 'Edit event' : 'New event' }}</h1>
        <form class="mt-6 grid gap-8 lg:grid-cols-2" @submit.prevent="submit">
            <div class="space-y-4">
                <label class="block"><span class="text-sm font-medium">Name</span>
                    <input v-model="form.title" :class="input" required />
                    <span v-if="form.errors.title" class="text-sm text-red-700">{{ form.errors.title }}</span>
                </label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="block"><span class="text-sm font-medium">Starts</span>
                        <input v-model="form.starts_at" type="datetime-local" :class="input" required />
                        <span v-if="form.errors.starts_at" class="text-sm text-red-700">{{ form.errors.starts_at }}</span>
                    </label>
                    <label class="block"><span class="text-sm font-medium">Ends</span>
                        <input v-model="form.ends_at" type="datetime-local" :class="input" />
                        <span v-if="form.errors.ends_at" class="text-sm text-red-700">{{ form.errors.ends_at }}</span>
                    </label>
                </div>
                <label class="flex items-center gap-2 text-sm"><input v-model="form.all_day" type="checkbox" /> All day</label>
                <label class="block"><span class="text-sm font-medium">Where</span><input v-model="form.location" :class="input" placeholder="Grandma’s house" /></label>
                <label class="block"><span class="text-sm font-medium">Address</span><input v-model="form.address" :class="input" /></label>
                <label class="flex items-center gap-2 text-sm"><input v-model="form.is_virtual" type="checkbox" /> Online only (no place to go)</label>
                <label class="block"><span class="text-sm font-medium">Live stream or call link</span>
                    <input v-model="form.stream_url" type="url" :class="input" placeholder="https://youtube.com/live/… or a Zoom link" />
                    <span class="text-xs text-gray-500">YouTube and Vimeo play right on the event page; Zoom, FaceTime and others get a Join button.</span>
                    <span v-if="form.errors.stream_url" class="block text-sm text-red-700">{{ form.errors.stream_url }}</span>
                </label>
                <label class="block"><span class="text-sm font-medium">Details</span><textarea v-model="form.description" rows="5" :class="input" /></label>
                <div>
                    <label class="block"><span class="text-sm font-medium">Guest of honor</span>
                        <select v-model="honoree" :class="input" @change="addHonoree">
                            <option value="">{{ form.honorees.length ? 'Add another' : 'Nobody in particular' }}</option>
                            <option v-for="p in people.filter((x) => !form.honorees.includes(x.id))" :key="p.id" :value="p.id">{{ p.name }}</option>
                        </select>
                    </label>
                    <div v-if="form.honorees.length" class="mt-2 flex flex-wrap gap-1.5">
                        <button v-for="id in form.honorees" :key="id" type="button" class="cursor-pointer rounded-full border border-sage-900 bg-sage-50 px-2.5 py-0.5 text-xs text-sage-900" :aria-label="`Remove ${nameOf(id)}`" @click="form.honorees = form.honorees.filter((x) => x !== id)">{{ nameOf(id) }} ✕</button>
                    </div>
                    <span class="text-xs text-gray-500">The birthday boy, the happy couple. Photos of them lead the album.</span>
                </div>
                <label class="block"><span class="text-sm font-medium">RSVP by</span>
                    <input v-model="form.rsvp_deadline" type="datetime-local" :class="input" />
                    <span v-if="form.errors.rsvp_deadline" class="text-sm text-red-700">{{ form.errors.rsvp_deadline }}</span>
                </label>
                <label class="block"><span class="text-sm font-medium">Cover graphic</span>
                    <img v-if="event?.cover_url" :src="event.cover_url" alt="" class="my-2 h-32 rounded-lg object-cover" />
                    <input type="file" accept="image/*" class="block text-sm" @input="form.cover = $event.target.files[0]" />
                    <span v-if="form.errors.cover" class="text-sm text-red-700">{{ form.errors.cover }}</span>
                </label>
                <label class="block"><span class="text-sm font-medium">Status</span>
                    <select v-model="form.status" :class="input">
                        <option v-for="s in statuses" :key="s" :value="s">{{ s }}</option>
                    </select>
                    <span class="text-xs text-gray-500">Guests only see the event once it is published.</span>
                </label>
            </div>

            <div class="space-y-5">
                <h2 class="text-lg font-semibold">Guest list</h2>
                <fieldset>
                    <legend class="text-sm font-medium">Households</legend>
                    <label v-for="h in households" :key="h.id" class="flex items-center gap-2 text-sm">
                        <input v-model="form.guests.households" type="checkbox" :value="h.id" /> {{ h.name }} <span class="text-gray-400">({{ h.size }})</span>
                    </label>
                </fieldset>
                <fieldset v-if="tribes.length">
                    <legend class="text-sm font-medium">Tribes</legend>
                    <p class="text-xs text-gray-500">A tribe brings everyone in it, its smaller tribes included.</p>
                    <label v-for="t in tribes" :key="t.id" :class="['flex items-center gap-2 text-sm', t.depth ? 'ml-5' : '']">
                        <input v-model="form.guests.tribes" type="checkbox" :value="t.id" /> {{ t.name }} <span class="text-gray-400">({{ t.size }})</span>
                    </label>
                </fieldset>
                <fieldset>
                    <legend class="text-sm font-medium">People</legend>
                    <input v-model="search" type="search" placeholder="Find someone" class="mb-2 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm" />
                    <div class="max-h-72 overflow-y-auto rounded-lg border border-sand-200 bg-white p-2">
                        <label v-for="p in shownPeople" :key="p.id" class="flex items-center gap-2 text-sm">
                            <input v-model="form.guests.people" type="checkbox" :value="p.id" /> {{ p.name }}
                        </label>
                    </div>
                </fieldset>
                <button type="submit" :disabled="form.processing" class="rounded-lg bg-clay-600 px-5 py-2 font-medium text-white">{{ event ? 'Save' : 'Create event' }}</button>
            </div>
        </form>
    </AppLayout>
</template>

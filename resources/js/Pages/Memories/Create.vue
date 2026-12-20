<script setup>
import { computed, watch } from 'vue'
import { Link, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import Card from '@/Components/Card.vue'
import PeoplePicker from '@/Components/PeoplePicker.vue'

// Add a moment, on one screen: the photos, what happened and when, who it's
// about and who was there, and who sees it. Milestones are someone's news,
// so they ask whose news it is and only offer what this person may post.
const props = defineProps({
    moment: { type: [Object, null], default: null },
    preset: { type: Object, default: () => ({}) },
    kinds: { type: Array, default: () => [] },
    audiences: { type: Array, default: () => [] },
    owners: { type: Array, default: () => [] },
    people: { type: Array, default: () => [] },
    pets: { type: Array, default: () => [] },
    tribes: { type: Array, default: () => [] },
    events: { type: Array, default: () => [] },
})

const m = props.moment
const form = useForm({
    photos: [],
    title: m?.title ?? '',
    story: m?.story ?? '',
    kind: m?.kind ?? props.preset.kind ?? 'everyday',
    happened_on: m?.happened_on ?? props.preset.happened_on,
    date_precision: m?.date_precision ?? 'day',
    place: m?.place ?? props.preset.place ?? '',
    event_id: m?.event_id ?? props.preset.event_id ?? null,
    audience: m?.audience && m.audience !== 'event' ? m.audience : 'people',
    tribes: m?.tribes ?? [],
    about: m?.about ?? props.preset.about ?? [],
    there: m?.there ?? [],
    pets: m?.pets ?? props.preset.pets ?? [],
    owner: m?.owner_type ? `${m.owner_type}:${m.owner_id}` : '',
})

const kind = computed(() => props.kinds.find((k) => k.value === form.kind))
const everyday = computed(() => props.kinds.filter((k) => !k.milestone))
const milestones = computed(() => props.kinds.filter((k) => k.milestone))
const ownerOptions = computed(() => props.owners.map((o) => ({ ...o, key: `${o.type}:${o.id}` })))
const event = computed(() => props.events.find((e) => e.id === form.event_id))
const myTribes = computed(() => props.tribes.filter((t) => t.mine))
const otherTribes = computed(() => props.tribes.filter((t) => !t.mine))

// A milestone's audience starts at the same level as its owner.
watch(() => form.owner, (key) => {
    const [type, id] = String(key).split(':')
    if (type === 'tribe') { form.audience = 'tribes'; form.tribes = [Number(id)]; form.event_id = null }
    if (type === 'event') { form.event_id = Number(id) }
    if (type === 'person' || type === 'household') { form.audience = 'people'; form.event_id = null }
})
watch(() => form.event_id, (id) => {
    const e = props.events.find((x) => x.id === id)
    if (e && !m) { form.happened_on = e.date; if (!form.place) form.place = e.location || '' }
})

const pick = (e) => { form.photos = Array.from(e.target.files || []) }
const submit = () => form
    .transform((d) => {
        const [owner_type, owner_id] = kind.value?.milestone && d.owner ? d.owner.split(':') : [null, null]
        const { owner, ...rest } = d

        return { ...rest, owner_type, owner_id, audience: d.event_id ? null : d.audience }
    })
    .post(m ? route('memories.update', m.id) : route('memories.store'), { forceFormData: true })

const photoErrors = computed(() => Object.entries(form.errors).filter(([k]) => k.startsWith('photos')).map(([, v]) => v))
const label = 'block text-sm font-medium text-gray-700'
const field = 'mt-1 w-full rounded-md border border-gray-300 px-3 py-2 text-sm'
</script>

<template>
    <AppLayout :title="m ? 'Edit moment' : 'Add a moment'">
        <p class="text-sm"><Link :href="route('memories')" class="text-blue-900 hover:text-blue-700">Memories</Link> › {{ m ? 'edit' : 'add' }}</p>
        <h1 class="text-3xl font-bold tracking-tight text-gray-900">{{ m ? 'Edit this moment' : 'Add a moment' }}</h1>
        <p class="mt-1 text-gray-500">A few photos and a line about what happened. It lands on the page of everyone in it.</p>

        <form class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_340px]" @submit.prevent="submit">
            <div class="space-y-6">
                <Card v-if="!m">
                    <label :class="label">Photos and clips</label>
                    <input type="file" accept="image/*,video/*" multiple class="mt-2 block w-full text-sm text-gray-600 file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-3 file:py-1.5 file:text-blue-900 hover:file:bg-blue-100" @change="pick" />
                    <p class="mt-1 text-xs text-gray-400">Up to 30 at a time. Every photo is checked by an image filter before anyone else sees it.</p>
                    <p v-for="(e, i) in photoErrors" :key="i" class="mt-1 text-xs text-red-600">{{ e }}</p>
                </Card>

                <Card>
                    <div class="space-y-4">
                        <label :class="label">What happened?
                            <input v-model="form.title" type="text" maxlength="120" placeholder="Biscuit comes home" :class="field" />
                        </label>
                        <p v-if="form.errors.title" class="text-xs text-red-600">{{ form.errors.title }}</p>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <label :class="label">Kind
                                <select v-model="form.kind" :class="field">
                                    <optgroup label="Moments">
                                        <option v-for="k in everyday" :key="k.value" :value="k.value">{{ k.label }}</option>
                                    </optgroup>
                                    <optgroup label="Milestones (someone’s news)">
                                        <option v-for="k in milestones" :key="k.value" :value="k.value">{{ k.label }}</option>
                                    </optgroup>
                                </select>
                            </label>
                            <label :class="label">Where
                                <input v-model="form.place" type="text" maxlength="120" placeholder="Zach Theatre, Grandma’s house" :class="field" />
                            </label>
                        </div>

                        <div v-if="kind?.milestone" class="rounded-lg bg-amber-50 p-3 ring-1 ring-amber-200">
                            <label :class="label">Whose news is this?
                                <select v-model="form.owner" :class="field">
                                    <option value="" disabled>Choose</option>
                                    <option v-for="o in ownerOptions" :key="o.key" :value="o.key">{{ o.label }}</option>
                                </select>
                            </label>
                            <p class="mt-1 text-xs text-amber-900">Your news is yours to announce. Only the person it’s about, an adult in the household, the tribe’s steward or the event’s host can post it. Everyone else can add photos and congratulations once it’s up.</p>
                            <p v-if="form.errors.owner_type" class="mt-1 text-xs text-red-600">{{ form.errors.owner_type }}</p>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <label :class="label">When
                                <input v-model="form.happened_on" type="date" :class="field" />
                            </label>
                            <label :class="label">How sure?
                                <select v-model="form.date_precision" :class="field">
                                    <option value="day">That exact day</option>
                                    <option value="month">Sometime that month</option>
                                    <option value="year">Sometime that year</option>
                                    <option value="about">Around that year</option>
                                </select>
                            </label>
                        </div>
                        <p v-if="form.errors.happened_on" class="text-xs text-red-600">{{ form.errors.happened_on }}</p>

                        <label v-if="events.length" :class="label">Part of an event?
                            <select v-model="form.event_id" :class="field">
                                <option :value="null">No, just a moment</option>
                                <option v-for="e in events" :key="e.id" :value="e.id">{{ e.title }}</option>
                            </select>
                        </label>

                        <label :class="label">The story <span class="font-normal text-gray-400">(optional)</span>
                            <textarea v-model="form.story" rows="3" maxlength="5000" placeholder="A line or two. Or none." :class="field"></textarea>
                        </label>
                    </div>
                </Card>

                <Card>
                    <div class="space-y-5">
                        <div>
                            <p :class="label">Who is it about?</p>
                            <PeoplePicker v-model="form.about" :options="people" class="mt-1" />
                        </div>
                        <div>
                            <p :class="label">Who else was there?</p>
                            <PeoplePicker v-model="form.there" :options="people" :exclude="form.about" class="mt-1" />
                        </div>
                        <div v-if="pets.length">
                            <p :class="label">Any pets in it?</p>
                            <PeoplePicker v-model="form.pets" :options="pets" placeholder="Search pets" class="mt-1" />
                        </div>
                    </div>
                </Card>
            </div>

            <aside class="space-y-4">
                <Card>
                    <p class="font-semibold text-gray-900">Who sees it</p>
                    <p v-if="event" class="mt-2 text-sm text-gray-600">Everyone invited to <strong>{{ event.title }}</strong>. It goes in the event’s album too.</p>
                    <div v-else class="mt-3 space-y-2">
                        <label v-for="a in audiences" :key="a.value" class="flex cursor-pointer items-start gap-2 text-sm">
                            <input v-model="form.audience" type="radio" :value="a.value" class="mt-0.5" />
                            <span>{{ a.label }}</span>
                        </label>
                        <div v-if="form.audience === 'tribes'" class="ml-6 space-y-1.5 pt-1">
                            <label v-for="t in [...myTribes, ...otherTribes]" :key="t.id" class="flex cursor-pointer items-center gap-2 text-sm text-gray-700">
                                <input v-model="form.tribes" type="checkbox" :value="t.id" />{{ t.name }}<span v-if="!t.mine" class="text-xs text-gray-400">(not yours)</span>
                            </label>
                            <p class="text-xs text-gray-400">Smaller tribes inside the ones you pick see it too.</p>
                            <p v-if="form.errors.tribes" class="text-xs text-red-600">{{ form.errors.tribes }}</p>
                        </div>
                    </div>
                    <p class="mt-3 text-xs text-gray-400">The people in it can always see it, and can take themselves out.</p>
                </Card>
                <button type="submit" :disabled="form.processing" class="w-full cursor-pointer rounded-lg bg-blue-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-800 disabled:opacity-50">
                    <template v-if="form.progress">Uploading… {{ form.progress.percentage }}%</template>
                    <template v-else>{{ m ? 'Save' : 'Post it' }}</template>
                </button>
            </aside>
        </form>
    </AppLayout>
</template>

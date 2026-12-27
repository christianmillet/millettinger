<script setup>
import { computed, ref } from 'vue'
import { Link, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import AlsoFamily from '@/Components/AlsoFamily.vue'

// Putting the family on the site, one person at a time: who they are, where
// they live, how they're related to someone already here, their tribes, and
// whether they can sign in now. The form stays open for the next person.
const props = defineProps({
    households: { type: Array, default: () => [] },
    people: { type: Array, default: () => [] },
    tribes: { type: Array, default: () => [] },
    relations: { type: Array, default: () => [] },
    recent: { type: Array, default: () => [] },
})

const blank = () => ({
    first_name: '', middle_name: '', last_name: '', nickname: '', name_note: '', maiden_name: '', email: '', phone: '', birth_date: '', deceased: false, death_year: '',
    household: props.households.length ? 'existing' : 'new', household_id: '', household_name: '', city: '', state: '',
    relative_id: '', relation: 'child', also: [], tribes: [], login: true, send_link: false,
})
const form = useForm(blank())

// Picking a relative suggests their household.
const pickRelative = () => {
    const r = props.people.find((p) => p.id === Number(form.relative_id))
    if (r?.household_id && form.household === 'existing' && !form.household_id) form.household_id = r.household_id
}

const hintsUrl = computed(() => (form.relative_id ? route('people.add.hints', { relative_id: form.relative_id, relation: form.relation }) : null))
const save = () => form.post(route('people.add.store'), { preserveScroll: true, onSuccess: () => { form.defaults(blank()); form.reset() } })

const field = 'mt-1 w-full rounded-lg border-gray-300 text-sm'
const tab = (on) => ['rounded-lg px-3 py-1.5 text-sm font-medium', on ? 'bg-sage-900 text-white' : 'bg-white text-gray-700 ring-1 ring-gray-200']
const tribeSearch = ref('')
const shownTribes = computed(() => props.tribes.filter((t) => t.name.toLowerCase().includes(tribeSearch.value.toLowerCase())))
</script>

<template>
    <AppLayout title="Add people">
        <div class="mx-auto grid max-w-5xl gap-8 lg:grid-cols-[minmax(0,1fr)_16rem]">
            <form class="space-y-6" @submit.prevent="save">
                <div>
                    <h1 class="text-3xl font-bold tracking-tight text-gray-900">Add someone</h1>
                    <p class="mt-1 text-gray-500">Family or friends, living or remembered. Anyone with an email can sign in; anyone without one is still on the tree and can be invited through their household.</p>
                </div>

                <section class="rounded-2xl bg-white p-6 ring-1 ring-gray-200">
                    <h2 class="font-semibold text-gray-900">Who</h2>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <label class="text-sm">First name <input v-model="form.first_name" required :class="field" /></label>
                        <label class="text-sm">Middle name <input v-model="form.middle_name" :class="field" placeholder="Optional" /></label>
                        <label class="text-sm">Last name <input v-model="form.last_name" :class="field" /></label>
                        <label class="text-sm">Goes by <input v-model="form.nickname" :class="field" placeholder="Optional" /></label>
                        <label class="text-sm">Maiden name <input v-model="form.maiden_name" :class="field" placeholder="Optional" /></label>
                        <label class="text-sm">Tell apart by <input v-model="form.name_note" maxlength="40" :class="field" placeholder="Jeff’s son, the elder…" />
                            <span class="mt-1 block text-xs text-gray-500">Shown beside the name only when two people share it.</span>
                        </label>
                        <label class="text-sm">Email <input v-model="form.email" type="email" :class="field" placeholder="Needed to sign in" /></label>
                        <label class="text-sm">Phone <input v-model="form.phone" :class="field" /></label>
                        <label class="text-sm">Birthday <input v-model="form.birth_date" type="date" :class="field" /></label>
                        <label class="flex items-end gap-2 pb-2 text-sm"><input v-model="form.deceased" type="checkbox" /> Remembered (has passed away)</label>
                        <label v-if="form.deceased" class="text-sm">Year they died <input v-model="form.death_year" type="number" min="1500" :max="new Date().getFullYear()" :class="field" placeholder="If known" /></label>
                    </div>
                </section>

                <section class="rounded-2xl bg-white p-6 ring-1 ring-gray-200">
                    <h2 class="font-semibold text-gray-900">Related to</h2>
                    <div class="mt-4 grid gap-4 sm:grid-cols-[1fr_auto_1fr] sm:items-end">
                        <p class="text-sm text-gray-600 sm:pb-2">{{ form.first_name || 'This person' }} is the</p>
                        <select v-model="form.relation" :class="field" class="sm:w-44">
                            <option v-for="r in relations" :key="r.value" :value="r.value">{{ r.label.toLowerCase() }}</option>
                        </select>
                        <label class="text-sm">of
                            <select v-model="form.relative_id" :class="field" @change="pickRelative">
                                <option value="">Nobody yet (skip)</option>
                                <option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }}</option>
                            </select>
                        </label>
                    </div>
                    <AlsoFamily v-model="form.also" :url="hintsUrl" :who="form.first_name || 'This person'" class="mt-4" />
                    <p v-if="form.errors.relation" class="mt-2 text-sm text-red-600">{{ form.errors.relation }}</p>
                </section>

                <section class="rounded-2xl bg-white p-6 ring-1 ring-gray-200">
                    <h2 class="font-semibold text-gray-900">Household</h2>
                    <p class="text-sm text-gray-500">The people who live together. One of them can RSVP for everyone in it.</p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button type="button" :class="tab(form.household === 'existing')" :disabled="!households.length" @click="form.household = 'existing'">Joins a household</button>
                        <button type="button" :class="tab(form.household === 'new')" @click="form.household = 'new'">New household</button>
                        <button type="button" :class="tab(form.household === 'none')" @click="form.household = 'none'">None</button>
                    </div>
                    <select v-if="form.household === 'existing'" v-model="form.household_id" :class="field" class="mt-4">
                        <option value="" disabled>Pick a household</option>
                        <option v-for="h in households" :key="h.id" :value="h.id">{{ h.name }}{{ h.place ? ` (${h.place})` : '' }} · {{ h.size }}</option>
                    </select>
                    <div v-else-if="form.household === 'new'" class="mt-4 grid gap-4 sm:grid-cols-[2fr_1fr_6rem]">
                        <label class="text-sm">Name <input v-model="form.household_name" :class="field" placeholder="The Ettingers" /></label>
                        <label class="text-sm">City <input v-model="form.city" :class="field" /></label>
                        <label class="text-sm">State <input v-model="form.state" :class="field" /></label>
                    </div>
                    <p v-for="k in ['household_id', 'household_name']" v-show="form.errors[k]" :key="k" class="mt-2 text-sm text-red-600">{{ form.errors[k] }}</p>
                </section>

                <section v-if="tribes.length" class="rounded-2xl bg-white p-6 ring-1 ring-gray-200">
                    <h2 class="font-semibold text-gray-900">Tribes</h2>
                    <input v-if="tribes.length > 8" v-model="tribeSearch" type="search" placeholder="Find a tribe" :class="field" class="mb-2" />
                    <div class="mt-2 grid gap-1 sm:grid-cols-2">
                        <label v-for="t in shownTribes" :key="t.id" class="flex items-center gap-2 text-sm">
                            <input v-model="form.tribes" type="checkbox" :value="t.id" /> {{ t.name }}
                        </label>
                    </div>
                </section>

                <section class="rounded-2xl bg-white p-6 ring-1 ring-gray-200">
                    <h2 class="font-semibold text-gray-900">Signing in</h2>
                    <label class="mt-3 flex items-center gap-2 text-sm" :class="!form.email && 'opacity-50'">
                        <input v-model="form.login" type="checkbox" :disabled="!form.email" /> Let them sign in with their email
                    </label>
                    <label class="mt-2 flex items-center gap-2 text-sm" :class="!(form.email && form.login) && 'opacity-50'">
                        <input v-model="form.send_link" type="checkbox" :disabled="!(form.email && form.login)" /> Email them a welcome now, with a link to join
                    </label>
                    <p class="mt-2 text-xs text-gray-500">Either way, inviting them to an event sends a link that signs them in. They choose a password once, then stay signed in.</p>
                </section>

                <div v-if="Object.keys(form.errors).length" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">
                    <p v-for="(e, k) in form.errors" :key="k">{{ e }}</p>
                </div>
                <div class="flex justify-end">
                    <button :disabled="form.processing" class="rounded-lg bg-clay-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-clay-700">Add to the site</button>
                </div>
            </form>

            <aside v-if="recent.length" class="lg:pt-20">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-gray-900">Added lately</h2>
                <ul class="mt-3 space-y-1.5">
                    <li v-for="p in recent" :key="p.id"><Link :href="route('people.show', p.id)" class="text-sm text-sage-900 hover:text-sage-700">{{ p.name }}</Link></li>
                </ul>
            </aside>
        </div>
    </AppLayout>
</template>

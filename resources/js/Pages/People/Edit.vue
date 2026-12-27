<script setup>
import { Link, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import Avatar from '@/Components/Avatar.vue'

// Editing a person's page: their picture, names, birthday, how to reach them
// and a few lines about them.
const props = defineProps({
    person: { type: Object, required: true },
    households: { type: [Array, null], default: null },
})

const form = useForm({
    first_name: props.person.first_name || '',
    middle_name: props.person.middle_name || '',
    last_name: props.person.last_name || '',
    nickname: props.person.nickname || '',
    name_note: props.person.name_note || '',
    maiden_name: props.person.maiden_name || '',
    birth_date: props.person.birth_date || '',
    email: props.person.email || '',
    phone: props.person.phone || '',
    bio: props.person.bio || '',
    avatar: null,
    ...(props.households ? { household_id: props.person.household_id ?? '', deceased: !!props.person.deceased, death_year: props.person.death_year ?? '' } : {}),
})
const save = () => form.post(route('people.update', props.person.id), { forceFormData: true })
const field = 'mt-1 w-full rounded-lg border-gray-300 text-sm'
</script>

<template>
    <AppLayout :title="`Edit ${person.first_name}`">
        <div class="mx-auto max-w-2xl">
            <Link :href="route('people.show', person.id)" class="text-sm text-sage-900 hover:text-sage-700">← Back to the page</Link>
            <h1 class="mt-2 text-3xl font-bold tracking-tight text-gray-900">Edit {{ person.first_name }}’s page</h1>

            <form class="mt-6 space-y-5 rounded-2xl bg-white p-6 ring-1 ring-gray-200" @submit.prevent="save">
                <div class="flex items-center gap-4">
                    <Avatar :name="person.first_name" :src="person.avatar" size="h-20 w-20 text-2xl" />
                    <label class="text-sm">Picture
                        <input type="file" accept="image/*" class="mt-1 block text-sm" @change="form.avatar = $event.target.files[0]" />
                    </label>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="text-sm">First name <input v-model="form.first_name" required :class="field" /></label>
                    <label class="text-sm">Middle name <input v-model="form.middle_name" :class="field" placeholder="Optional" /></label>
                    <label class="text-sm">Last name <input v-model="form.last_name" :class="field" /></label>
                    <label class="text-sm">Goes by <input v-model="form.nickname" :class="field" placeholder="Optional" /></label>
                    <label class="text-sm">Maiden name <input v-model="form.maiden_name" :class="field" placeholder="Optional" /></label>
                    <label class="text-sm">Tell apart by <input v-model="form.name_note" maxlength="40" :class="field" placeholder="Jeff’s son, the elder…" />
                        <span v-if="person.shares_name && !form.name_note" class="mt-1 block text-xs text-clay-700">Someone else here goes by this name too. Add a few words and they’ll show beside it.</span>
                        <span v-else class="mt-1 block text-xs text-gray-500">Shown beside the name only when two people share it.</span>
                    </label>
                    <label class="text-sm">Birthday <input v-model="form.birth_date" type="date" :class="field" /></label>
                    <label class="text-sm">Phone <input v-model="form.phone" :class="field" /></label>
                    <label class="text-sm sm:col-span-2">Email <input v-model="form.email" type="email" :class="field" /></label>
                    <template v-if="households">
                        <label class="text-sm">Household
                            <select v-model="form.household_id" :class="field">
                                <option value="">None</option>
                                <option v-for="h in households" :key="h.id" :value="h.id">{{ h.name }}</option>
                            </select>
                        </label>
                        <label class="flex items-end gap-2 pb-2 text-sm"><input v-model="form.deceased" type="checkbox" /> Remembered (has passed away)</label>
                        <label v-if="form.deceased" class="text-sm">Year they died <input v-model="form.death_year" type="number" min="1500" :max="new Date().getFullYear()" :class="field" placeholder="If known" /></label>
                    </template>
                    <label class="text-sm sm:col-span-2">About
                        <textarea v-model="form.bio" rows="4" :class="field" placeholder="Where you live, what you're up to, what the family should know."></textarea>
                    </label>
                </div>
                <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-red-600">{{ e }}</p>
                <div class="flex justify-end gap-3">
                    <Link :href="route('people.show', person.id)" class="rounded-lg px-4 py-2 text-sm text-gray-600 hover:bg-gray-100">Cancel</Link>
                    <button :disabled="form.processing" class="rounded-lg bg-clay-600 px-4 py-2 text-sm font-medium text-white hover:bg-clay-700">Save</button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>

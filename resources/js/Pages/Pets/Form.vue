<script setup>
import { Link, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import Card from '@/Components/Card.vue'

// Add or edit a household's pet.
const props = defineProps({
    pet: { type: [Object, null], default: null },
    household: { type: Object, required: true },
})

const p = props.pet
const form = useForm({
    name: p?.name ?? '', species: p?.species ?? 'dog', breed: p?.breed ?? '', bio: p?.bio ?? '',
    born_on: p?.born_on ?? '', joined_on: p?.joined_on ?? '', died_on: p?.died_on ?? '', avatar: null,
})
const submit = () => form
    .transform((d) => ({ ...d, born_on: d.born_on || null, joined_on: d.joined_on || null, died_on: d.died_on || null }))
    .post(p ? route('pets.update', p.id) : route('pets.store', { household: props.household.id }), { forceFormData: true })
const label = 'block text-sm font-medium text-gray-700'
const field = 'mt-1 w-full rounded-md border border-gray-300 px-3 py-2 text-sm'
</script>

<template>
    <AppLayout :title="p ? `Edit ${p.name}` : 'Add a pet'">
        <p class="text-sm"><Link v-if="p" :href="route('pets.show', p.id)" class="text-blue-900 hover:text-blue-700">{{ p.name }}</Link><span v-else class="text-gray-500">{{ household.name }}</span> › {{ p ? 'edit' : 'add a pet' }}</p>
        <h1 class="text-3xl font-bold tracking-tight text-gray-900">{{ p ? `Edit ${p.name}’s page` : `A new pet for ${household.name}` }}</h1>
        <p class="mt-1 text-gray-500">Pets get their own page and story. They stay off the family tree.</p>

        <Card class="mt-6 max-w-2xl">
            <form class="space-y-4" @submit.prevent="submit">
                <div class="grid gap-4 sm:grid-cols-3">
                    <label :class="[label, 'sm:col-span-1']">Name
                        <input v-model="form.name" type="text" maxlength="80" :class="field" />
                    </label>
                    <label :class="label">Kind of animal
                        <input v-model="form.species" type="text" maxlength="40" placeholder="dog, cat, horse" :class="field" />
                    </label>
                    <label :class="label">Breed
                        <input v-model="form.breed" type="text" maxlength="80" :class="field" />
                    </label>
                </div>
                <p v-if="form.errors.name" class="text-xs text-red-600">{{ form.errors.name }}</p>
                <div class="grid gap-4 sm:grid-cols-3">
                    <label :class="label">Born
                        <input v-model="form.born_on" type="date" :class="field" />
                    </label>
                    <label :class="label">Came home
                        <input v-model="form.joined_on" type="date" :class="field" />
                    </label>
                    <label v-if="p" :class="label">Passed
                        <input v-model="form.died_on" type="date" :class="field" />
                    </label>
                </div>
                <label :class="label">About them
                    <textarea v-model="form.bio" rows="3" maxlength="2000" :class="field"></textarea>
                </label>
                <label :class="label">Picture
                    <input type="file" accept="image/*" class="mt-1 block text-sm" @change="form.avatar = $event.target.files[0]" />
                </label>
                <p v-if="form.errors.avatar" class="text-xs text-red-600">{{ form.errors.avatar }}</p>
                <div class="flex justify-end">
                    <button type="submit" :disabled="form.processing" class="cursor-pointer rounded-lg bg-blue-900 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800 disabled:opacity-50">{{ p ? 'Save' : 'Add' }}</button>
                </div>
            </form>
        </Card>
    </AppLayout>
</template>

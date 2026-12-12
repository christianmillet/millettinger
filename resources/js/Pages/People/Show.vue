<script setup>
import { Link, router, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'

const props = defineProps({
    person: { type: Object, required: true },
    relatives: { type: Array, required: true },
    canEditFamily: { type: Boolean, default: false },
    relations: { type: Array, default: () => [] },
    everyone: { type: Array, default: () => [] },
})

const word = (r) => r.replace('_', '/').replace('aunt/uncle', 'aunt or uncle').replace('niece/nephew', 'niece or nephew')
const form = useForm({ relative_id: '', relation: 'parent' })
const add = () => form.post(route('people.relatives.store', props.person.id), { preserveScroll: true, onSuccess: () => form.reset('relative_id') })
const remove = (r) => router.delete(route('people.relatives.destroy', props.person.id), { data: { relative_id: r.id, relation: r.relation }, preserveScroll: true })
</script>

<template>
    <AppLayout :title="person.name">
        <h1 class="text-3xl font-semibold">{{ person.name }}</h1>
        <p class="text-gray-600">
            <span v-if="person.maiden_name">née {{ person.maiden_name }} · </span>
            <span v-if="person.birth_year">born {{ person.birth_year }}</span>
            <span v-if="person.deceased" class="italic text-sand-600"> · in memoriam</span>
        </p>
        <Link :href="route('people.tree', person.id)" class="mt-3 inline-block rounded-lg bg-blue-900 px-4 py-2 text-sm font-medium text-white">See family tree</Link>

        <section v-if="person.household" class="mt-8">
            <h2 class="text-lg font-semibold">{{ person.household.name }}</h2>
            <ul class="mt-2 flex flex-wrap gap-2">
                <li v-for="m in person.household.members" :key="m.id">
                    <Link :href="route('people.show', m.id)" class="rounded-full border border-sand-300 bg-white px-3 py-1 text-sm hover:border-blue-200">{{ m.name }}</Link>
                </li>
            </ul>
        </section>

        <section class="mt-8">
            <h2 class="text-lg font-semibold">Family</h2>
            <p v-if="!relatives.length" class="mt-2 text-gray-600">No family links yet.</p>
            <ul class="mt-2 divide-y divide-sand-200 rounded-2xl border border-sand-200 bg-white">
                <li v-for="r in relatives" :key="`${r.id}-${r.relation}`" class="flex items-center justify-between px-4 py-2">
                    <span><Link :href="route('people.show', r.id)" class="font-medium hover:text-blue-900">{{ r.name }}</Link> <span class="text-gray-500">· {{ word(r.relation) }}</span></span>
                    <button v-if="canEditFamily" type="button" class="text-xs text-gray-400 hover:text-red-700" @click="remove(r)">Remove</button>
                </li>
            </ul>

            <form v-if="canEditFamily" class="mt-4 flex flex-wrap items-end gap-2" @submit.prevent="add">
                <select v-model="form.relative_id" required class="rounded-lg border border-gray-300 px-3 py-2 text-sm">
                    <option value="" disabled>Choose someone</option>
                    <option v-for="p in everyone" :key="p.id" :value="p.id">{{ p.name }}</option>
                </select>
                <span class="pb-2 text-sm text-gray-600">is {{ person.name }}’s</span>
                <select v-model="form.relation" class="rounded-lg border border-gray-300 px-3 py-2 text-sm">
                    <option v-for="r in relations" :key="r" :value="r">{{ word(r) }}</option>
                </select>
                <button type="submit" :disabled="form.processing" class="rounded-lg border border-blue-900 px-3 py-2 text-sm text-blue-900">Add</button>
                <p v-if="form.errors.relative_id || form.errors.relation" class="w-full text-sm text-red-700">{{ form.errors.relative_id || form.errors.relation }}</p>
            </form>
        </section>
    </AppLayout>
</template>

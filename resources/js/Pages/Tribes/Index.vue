<script setup>
import { ref } from 'vue'
import { useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import TribeBranch from './TribeBranch.vue'

// Every tribe, the big ones with the smaller ones inside them.
defineProps({
    tribes: { type: Array, default: () => [] },
    canCreate: { type: Boolean, default: false },
})

const adding = ref(false)
const form = useForm({ name: '', description: '' })
const save = () => form.post(route('tribes.store'))
</script>

<template>
    <AppLayout title="Tribes">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-3xl font-bold tracking-tight text-gray-900">Tribes</h1>
                <p class="mt-1 max-w-2xl text-gray-500">Family branches and circles of friends. A tribe can hold smaller tribes, and tribes can be related to each other. Everyone in a smaller tribe counts as part of the bigger one.</p>
            </div>
            <button v-if="canCreate" type="button" class="rounded-lg bg-blue-900 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800" @click="adding = !adding">Start a tribe</button>
        </div>

        <form v-if="adding" class="mt-6 grid gap-3 rounded-xl bg-white p-5 ring-1 ring-gray-200 sm:grid-cols-[1fr_2fr_auto]" @submit.prevent="save">
            <input v-model="form.name" required placeholder="The Ettinger tribe" class="rounded-lg border-gray-300 text-sm" />
            <input v-model="form.description" placeholder="Who's in it, in a line" class="rounded-lg border-gray-300 text-sm" />
            <button :disabled="form.processing" class="rounded-lg bg-blue-900 px-4 py-2 text-sm font-medium text-white">Start it</button>
            <p v-if="form.errors.name" class="text-sm text-red-600 sm:col-span-3">{{ form.errors.name }}</p>
        </form>

        <ul v-if="tribes.length" class="mt-8 grid gap-4 lg:grid-cols-2">
            <TribeBranch v-for="t in tribes" :key="t.id" :tribe="t" />
        </ul>
        <p v-else class="mt-8 rounded-xl bg-white p-8 text-center text-gray-500 ring-1 ring-gray-200">No tribes yet.</p>
    </AppLayout>
</template>

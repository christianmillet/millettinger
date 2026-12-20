<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import Avatar from '@/Components/Avatar.vue'
import MomentTimeline from '@/Components/MomentTimeline.vue'

// A pet's small page: who they are, their household, and their story.
const props = defineProps({
    pet: { type: Object, required: true },
    story: { type: Array, default: () => [] },
    canEdit: { type: Boolean, default: false },
})

const facts = computed(() => [
    [props.pet.species, props.pet.breed].filter(Boolean).join(' · '),
    props.pet.born && `Born ${props.pet.born}`,
    props.pet.joined && `Came home ${props.pet.joined}`,
    props.pet.died && `Remembered, ${props.pet.died}`,
].filter(Boolean))
</script>

<template>
    <AppLayout :title="pet.name">
        <section class="flex flex-wrap items-center gap-6 rounded-2xl border border-gray-200 bg-white px-7 py-6">
            <Avatar :name="pet.name" :src="pet.avatar" size="h-24 w-24 text-3xl shadow ring-4 ring-white" />
            <div class="min-w-0 flex-1 basis-[280px]">
                <h1 class="text-[28px] font-bold leading-tight text-blue-900">{{ pet.name }}</h1>
                <p class="text-sm text-gray-500">{{ facts.join(' · ') }}</p>
                <p class="mt-1 text-sm text-gray-600">Lives with {{ pet.household.name }}</p>
            </div>
            <div class="ml-auto flex flex-wrap gap-3">
                <Link :href="route('memories.create', { pet: pet.id })" class="rounded-lg bg-blue-900 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800">Add a moment</Link>
                <Link v-if="canEdit" :href="route('pets.edit', pet.id)" class="rounded-lg border border-gray-200 px-4 py-2 text-sm font-medium text-blue-900 hover:bg-blue-50">Edit</Link>
            </div>
        </section>

        <p v-if="pet.bio" class="mt-6 max-w-prose whitespace-pre-line text-[15px] text-gray-700">{{ pet.bio }}</p>

        <div v-if="pet.household.members.length" class="mt-6 flex flex-wrap gap-2">
            <Link v-for="m in pet.household.members" :key="m.id" :href="route('people.show', m.id)"
                  class="flex items-center gap-2 rounded-full border border-gray-200 bg-white py-1 pl-1 pr-3 text-sm hover:border-blue-200">
                <Avatar :name="m.name" :src="m.avatar" size="h-7 w-7 text-xs" />{{ m.name }}
            </Link>
        </div>

        <section class="mt-10">
            <h2 class="text-2xl font-bold tracking-tight text-gray-900">{{ pet.name }}’s story</h2>
            <MomentTimeline v-if="story.length" :items="story" class="mt-4 bg-gray-50" />
            <p v-else class="mt-4 rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-500">No moments yet. Add the first one.</p>
        </section>
    </AppLayout>
</template>

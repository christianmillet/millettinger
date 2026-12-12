<script setup>
import { Link } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import TreeChart from '@/Components/Tree/TreeChart.vue'

defineProps({
    person: { type: Object, required: true },
    graph: { type: Object, required: true },
})
</script>

<template>
    <AppLayout :title="`${person.name}’s family`">
        <div class="flex items-baseline justify-between">
            <h1 class="text-2xl font-semibold">{{ person.name }}’s family</h1>
            <Link :href="route('people.show', person.id)" class="text-sm text-blue-900 hover:underline">Add or fix family links</Link>
        </div>
        <p class="mt-1 text-sm text-gray-600">Hover anyone to see how you’re related. Tap a person to centre the tree on them.</p>
        <div class="mt-6 overflow-x-auto rounded-2xl border border-sand-200 bg-white p-4">
            <TreeChart :graph="graph" />
        </div>
        <p v-if="!graph.total" class="mt-4 text-gray-600">No family recorded yet. Add parents, a spouse or children from {{ person.name }}’s page.</p>
    </AppLayout>
</template>

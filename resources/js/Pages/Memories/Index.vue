<script setup>
import { ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import MomentTimeline from '@/Components/MomentTimeline.vue'

// Memories, the family scrapbook: every moment and every past gathering this
// viewer may see, in one stream, newest first.
const props = defineProps({
    items: { type: Array, default: () => [] },
    next: { type: [String, null], default: null },
    show: { type: [String, null], default: null },
    held: { type: Number, default: 0 },
})

const items = ref([...props.items])
const nextUrl = ref(props.next)
const more = () => router.get(nextUrl.value, {}, {
    preserveState: true, preserveScroll: true, only: ['items', 'next'],
    onSuccess: (page) => { items.value.push(...page.props.items); nextUrl.value = page.props.next },
})
const chip = (active) => ['shrink-0 rounded-full px-3 py-1.5 text-sm font-medium transition', active ? 'bg-blue-900 text-white' : 'bg-white text-gray-700 ring-1 ring-gray-200 hover:ring-blue-300']
</script>

<template>
    <AppLayout title="Memories">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-3xl font-bold tracking-tight text-gray-900">Memories</h1>
                <p class="mt-1 max-w-2xl text-gray-500">The new puppy, the play, the engagement, the reunion. The small things and the big ones, in one place, so none of them get lost.</p>
            </div>
            <Link :href="route('memories.create')" class="rounded-lg bg-blue-900 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800">Add a moment</Link>
        </div>

        <p v-if="held" class="mt-5 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
            {{ held === 1 ? 'One of your photos is' : `${held} of your photos are` }} waiting for a host to check {{ held === 1 ? 'it' : 'them' }}. Nobody else can see {{ held === 1 ? 'it' : 'them' }} until then.
        </p>

        <div class="mt-6 flex gap-2 overflow-x-auto">
            <Link :href="route('memories')" :class="chip(!show)">Everything</Link>
            <Link :href="route('memories', { show: 'milestones' })" :class="chip(show === 'milestones')">Milestones</Link>
            <Link :href="route('photos')" :class="chip(false)">Event albums</Link>
        </div>

        <div class="mt-8">
            <MomentTimeline v-if="items.length" :items="items" class="bg-gray-50" />
            <div v-else class="rounded-xl border border-dashed border-gray-300 bg-white p-10 text-center">
                <p class="font-semibold text-gray-900">Nothing here yet.</p>
                <p class="mt-1 text-sm text-gray-500">Post the first one: a few photos and a line about what happened.</p>
                <Link :href="route('memories.create')" class="mt-4 inline-block rounded-lg bg-blue-900 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800">Add a moment</Link>
            </div>
            <div v-if="nextUrl" class="mt-8 text-center">
                <button type="button" class="cursor-pointer rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm font-medium text-blue-900 hover:border-blue-200" @click="more">Older</button>
            </div>
        </div>
    </AppLayout>
</template>

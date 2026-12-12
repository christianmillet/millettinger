<script setup>
import { Link } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import { answerLabel, when } from '@/format.js'

defineProps({
    upcoming: { type: Array, required: true },
    past: { type: Array, required: true },
    canCreate: { type: Boolean, default: false },
})
</script>

<template>
    <AppLayout title="Calendar">
        <div class="flex items-center justify-between">
            <h1 class="text-2xl font-semibold">Coming up</h1>
            <Link v-if="canCreate" :href="route('events.create')" class="rounded-lg bg-blue-900 px-4 py-2 text-sm font-medium text-white">New event</Link>
        </div>

        <p v-if="!upcoming.length" class="mt-6 text-gray-600">Nothing on the calendar yet.</p>
        <ul class="mt-6 grid gap-4 sm:grid-cols-2">
            <li v-for="event in upcoming" :key="event.id">
                <Link :href="route('events.show', event.id)" class="block overflow-hidden rounded-2xl border border-sand-200 bg-white hover:border-blue-200">
                    <img v-if="event.cover_url" :src="event.cover_url" alt="" class="h-40 w-full object-cover" />
                    <div v-else class="h-3 bg-sand-200" />
                    <div class="p-4">
                        <p class="text-sm text-sand-800">{{ when(event.starts_at, event.all_day) }}</p>
                        <p class="mt-1 text-lg font-semibold">{{ event.title }}</p>
                        <p v-if="event.location" class="text-sm text-gray-600">{{ event.location }}</p>
                        <p class="mt-2 flex gap-2 text-xs">
                            <span v-if="event.status !== 'published'" class="rounded bg-gray-100 px-2 py-0.5 uppercase text-gray-600">{{ event.status }}</span>
                            <span v-if="event.my_status" :class="['rounded px-2 py-0.5', event.my_status === 'pending' ? 'bg-amber-100 text-amber-800' : 'bg-blue-50 text-blue-900']">{{ answerLabel[event.my_status] }}</span>
                        </p>
                    </div>
                </Link>
            </li>
        </ul>

        <template v-if="past.length">
            <h2 class="mt-12 text-lg font-semibold text-gray-700">Recent</h2>
            <ul class="mt-3 divide-y divide-sand-200 rounded-2xl border border-sand-200 bg-white">
                <li v-for="event in past" :key="event.id">
                    <Link :href="route('events.show', event.id)" class="flex justify-between px-4 py-3 hover:bg-sand-50">
                        <span>{{ event.title }}</span>
                        <span class="text-sm text-gray-500">{{ when(event.starts_at, true) }}</span>
                    </Link>
                </li>
            </ul>
        </template>
    </AppLayout>
</template>

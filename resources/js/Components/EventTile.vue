<script setup>
import { Link } from '@inertiajs/vue3'
import { answerLabel, when } from '@/format.js'

defineProps({ event: { type: Object, required: true } })

const statusClass = { pending: 'bg-gold-100 text-gold-800', yes: 'bg-sage-100 text-sage-900', maybe: 'bg-sand-50 text-sand-800', no: 'bg-gray-100 text-gray-500' }
</script>

<template>
    <Link :href="route('events.show', event.id)" class="group block overflow-hidden rounded-xl border border-gray-200 bg-white transition hover:border-sage-300">
        <div class="aspect-[16/9] overflow-hidden bg-gradient-to-br from-sage-900 to-sage-700">
            <img v-if="event.cover_url" :src="event.cover_url" alt="" loading="lazy" class="h-full w-full object-cover transition duration-200 group-hover:scale-[1.02]" />
            <div v-else class="flex h-full items-center justify-center px-4 text-center font-serif text-xl font-semibold text-white">{{ event.title }}</div>
        </div>
        <div class="p-4">
            <p class="text-xs font-semibold uppercase tracking-wide text-sand-600">{{ when(event.starts_at, event.all_day) }}</p>
            <p class="mt-1 font-semibold text-gray-900 group-hover:text-sage-900">{{ event.title }}</p>
            <p v-if="event.location" class="text-sm text-gray-500">{{ event.location }}</p>
            <p class="mt-2 flex flex-wrap gap-1.5 text-[11px] font-medium">
                <span v-if="event.status && event.status !== 'published'" class="rounded-full bg-gray-100 px-2 py-0.5 uppercase tracking-wide text-gray-600">{{ event.status }}</span>
                <span v-if="event.my_status" :class="['rounded-full px-2 py-0.5', statusClass[event.my_status]]">{{ answerLabel[event.my_status] }}</span>
            </p>
        </div>
    </Link>
</template>

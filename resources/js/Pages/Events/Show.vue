<script setup>
import { Link, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import { answerLabel, when } from '@/format.js'

const props = defineProps({
    event: { type: Object, required: true },
    household: { type: Array, required: true },
    counts: { type: Object, required: true },
    canRsvp: { type: Boolean, default: false },
    canManage: { type: Boolean, default: false },
    guests: { type: Array, default: () => [] },
})

// One person answers for everyone invited from their household.
const form = useForm({
    answers: props.household.map((p) => ({ person_id: p.person_id, name: p.name, status: p.status === 'pending' ? 'yes' : p.status })),
    note: '',
})
const setAll = (status) => form.answers.forEach((a) => { a.status = status })
const submit = () => form
    .transform((data) => ({ ...data, answers: data.answers.map(({ person_id, status }) => ({ person_id, status })) }))
    .put(route('events.rsvp', props.event.id), { preserveScroll: true })
</script>

<template>
    <AppLayout :title="event.title">
        <img v-if="event.cover_url" :src="event.cover_url" alt="" class="mb-6 max-h-96 w-full rounded-2xl object-cover" />

        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-sand-800">{{ when(event.starts_at, event.all_day) }}</p>
                <h1 class="mt-1 text-3xl font-semibold">{{ event.title }}</h1>
                <p v-if="event.location" class="mt-1 text-gray-700">{{ event.location }}<span v-if="event.address" class="text-gray-500"> · {{ event.address }}</span></p>
                <p class="mt-1 text-sm text-gray-500">Hosted by {{ event.host }}</p>
            </div>
            <Link v-if="canManage" :href="route('events.edit', event.id)" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm">Edit</Link>
        </div>

        <p v-if="event.description" class="mt-6 whitespace-pre-line text-gray-800">{{ event.description }}</p>

        <section v-if="household.length" class="mt-8 rounded-2xl border border-sand-200 bg-white p-5">
            <div class="flex items-baseline justify-between">
                <h2 class="text-lg font-semibold">Your RSVP</h2>
                <div v-if="canRsvp && household.length > 1" class="flex gap-2 text-xs">
                    <span class="text-gray-500">Everyone:</span>
                    <button v-for="s in ['yes', 'maybe', 'no']" :key="s" type="button" class="text-blue-900 hover:underline" @click="setAll(s)">{{ answerLabel[s] }}</button>
                </div>
            </div>
            <form class="mt-4 space-y-3" @submit.prevent="submit">
                <div v-for="answer in form.answers" :key="answer.person_id" class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-medium">{{ answer.name }}</span>
                    <div class="flex overflow-hidden rounded-lg border border-gray-300 text-sm">
                        <label v-for="s in ['yes', 'maybe', 'no']" :key="s"
                               :class="['cursor-pointer px-3 py-1.5', answer.status === s ? 'bg-blue-900 text-white' : 'bg-white text-gray-700', !canRsvp && 'cursor-not-allowed opacity-60']">
                            <input v-model="answer.status" type="radio" :value="s" class="sr-only" :disabled="!canRsvp" />{{ answerLabel[s] }}
                        </label>
                    </div>
                </div>
                <template v-if="canRsvp">
                    <input v-model="form.note" type="text" maxlength="255" placeholder="A note for the host (optional)"
                           class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" />
                    <button type="submit" :disabled="form.processing" class="rounded-lg bg-blue-900 px-4 py-2 text-sm font-medium text-white">Save RSVP</button>
                </template>
                <p v-else class="text-sm text-gray-500">RSVPs are closed for this event.</p>
            </form>
        </section>

        <section class="mt-8">
            <h2 class="text-lg font-semibold">Guests</h2>
            <p class="mt-1 text-sm text-gray-600">
                {{ counts.yes }} going · {{ counts.maybe }} maybe · {{ counts.no }} can’t make it · {{ counts.pending }} not answered
            </p>
            <ul v-if="canManage && guests.length" class="mt-3 divide-y divide-sand-200 rounded-2xl border border-sand-200 bg-white text-sm">
                <li v-for="(guest, i) in guests" :key="i" class="flex justify-between px-4 py-2">
                    <span>{{ guest.name }}<span v-if="guest.answered_by" class="text-gray-400"> · answered by {{ guest.answered_by }}</span></span>
                    <span class="text-gray-600">{{ answerLabel[guest.status] }}</span>
                </li>
            </ul>
        </section>
    </AppLayout>
</template>

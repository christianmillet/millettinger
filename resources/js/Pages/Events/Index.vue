<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import EventTile from '@/Components/EventTile.vue'

// The family calendar: a month at a glance with every gathering you can see,
// and the next ones as tiles underneath. Each event opens its own page.
const props = defineProps({
    month: { type: String, required: true },
    monthLabel: { type: String, required: true },
    prev: { type: String, required: true },
    next: { type: String, required: true },
    gridStart: { type: String, required: true },
    gridEnd: { type: String, required: true },
    inMonth: { type: Array, default: () => [] },
    upcoming: { type: Array, default: () => [] },
    canCreate: { type: Boolean, default: false },
})

const pad = (n) => String(n).padStart(2, '0')
const iso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
const today = iso(new Date())

// Every day from the Sunday before the 1st to the Saturday after the last.
const days = computed(() => {
    const [y, m, d] = props.gridStart.split('-').map(Number)
    const out = []
    const cursor = new Date(y, m - 1, d)
    const byDay = {}
    for (const e of props.inMonth) (byDay[e.day] ||= []).push(e)
    while (iso(cursor) <= props.gridEnd) {
        const key = iso(cursor)
        out.push({ key, n: cursor.getDate(), inMonth: key.slice(0, 7) === props.month, today: key === today, events: byDay[key] || [] })
        cursor.setDate(cursor.getDate() + 1)
    }
    return out
})

const thisMonth = `${new Date().getFullYear()}-${pad(new Date().getMonth() + 1)}`
const dot = { pending: 'bg-amber-400', yes: 'bg-emerald-500', maybe: 'bg-blue-400', no: 'bg-gray-300' }
</script>

<template>
    <AppLayout title="Calendar">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-3xl font-bold tracking-tight text-gray-900">Calendar</h1>
                <p class="mt-1 text-gray-500">Every gathering you're invited to, in person or online.</p>
            </div>
            <Link v-if="canCreate" :href="route('events.create')" class="rounded-lg bg-blue-900 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800">New event</Link>
        </div>

        <section class="mt-6 overflow-hidden rounded-2xl border border-gray-200 bg-white">
            <header class="flex items-center justify-between border-b border-gray-200 px-4 py-3">
                <Link :href="route('calendar', { month: prev })" preserve-scroll class="rounded-lg px-3 py-1.5 text-sm font-medium text-gray-600 hover:bg-gray-100" aria-label="Previous month">‹</Link>
                <div class="flex items-center gap-3">
                    <h2 class="text-lg font-semibold text-gray-900">{{ monthLabel }}</h2>
                    <Link v-if="month !== thisMonth" :href="route('calendar')" class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-600 hover:bg-gray-200">Today</Link>
                </div>
                <Link :href="route('calendar', { month: next })" preserve-scroll class="rounded-lg px-3 py-1.5 text-sm font-medium text-gray-600 hover:bg-gray-100" aria-label="Next month">›</Link>
            </header>
            <div class="grid grid-cols-7 border-b border-gray-200 bg-gray-50 text-center text-xs font-semibold uppercase tracking-wide text-gray-500">
                <div v-for="d in ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']" :key="d" class="py-2">{{ d }}</div>
            </div>
            <div class="grid grid-cols-7">
                <div v-for="day in days" :key="day.key"
                     :class="['min-h-24 border-b border-r border-gray-100 p-1.5 sm:min-h-28', day.inMonth ? 'bg-white' : 'bg-gray-50/70']">
                    <p :class="['mb-1 flex h-6 w-6 items-center justify-center rounded-full text-xs',
                                day.today ? 'bg-blue-900 font-semibold text-white' : day.inMonth ? 'text-gray-700' : 'text-gray-400']">{{ day.n }}</p>
                    <Link v-for="e in day.events" :key="e.id" :href="route('events.show', e.id)"
                          class="mb-1 flex items-center gap-1.5 truncate rounded-md bg-blue-50 px-1.5 py-1 text-[11px] font-medium text-blue-900 hover:bg-blue-100 sm:text-xs">
                        <span v-if="e.my_status" :class="['h-1.5 w-1.5 shrink-0 rounded-full', dot[e.my_status]]"></span>
                        <span class="hidden shrink-0 text-blue-700 sm:inline" v-if="e.time">{{ e.time.replace(':00', '') }}</span>
                        <span class="truncate">{{ e.title }}</span>
                    </Link>
                </div>
            </div>
        </section>
        <p class="mt-3 flex flex-wrap gap-4 text-xs text-gray-500">
            <span class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-amber-400"></span> Needs your answer</span>
            <span class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-emerald-500"></span> Going</span>
            <span class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-blue-400"></span> Maybe</span>
        </p>

        <section v-if="upcoming.length" class="mt-12">
            <h2 class="text-2xl font-bold tracking-tight text-gray-900">Coming up</h2>
            <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <EventTile v-for="e in upcoming" :key="e.id" :event="e" />
            </div>
        </section>
        <p v-else class="mt-12 rounded-xl bg-white p-8 text-center text-gray-500 ring-1 ring-gray-200">Nothing coming up yet.</p>
    </AppLayout>
</template>

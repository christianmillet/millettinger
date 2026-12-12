<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import EventTile from '@/Components/EventTile.vue'
import { answerLabel, when } from '@/format.js'

// The family calendar: the next gathering large at the top, the other
// coming-up events as smaller cards, then the month grid. Each event opens its own page.
const props = defineProps({
    month: { type: String, required: true },
    monthLabel: { type: String, required: true },
    prev: { type: String, required: true },
    next: { type: String, required: true },
    gridStart: { type: String, required: true },
    gridEnd: { type: String, required: true },
    inMonth: { type: Array, default: () => [] },
    featured: { type: [Object, null], default: null },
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
            <h1 class="text-3xl font-bold tracking-tight text-gray-900">Coming up</h1>
            <Link v-if="canCreate" :href="route('events.create')" class="rounded-lg bg-blue-900 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800">New event</Link>
        </div>

        <!-- The next gathering, big. -->
        <Link v-if="featured" :href="route('events.show', featured.id)"
              class="group mt-6 grid overflow-hidden rounded-2xl border border-gray-200 bg-white transition hover:border-blue-300 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
            <div class="aspect-[16/9] overflow-hidden bg-gradient-to-br from-blue-950 to-blue-700 lg:aspect-auto lg:min-h-80">
                <img v-if="featured.cover_url" :src="featured.cover_url" alt="" class="h-full w-full object-cover transition duration-300 group-hover:scale-[1.02]" />
                <div v-else class="flex h-full items-center justify-center p-8 text-center font-serif text-4xl font-semibold text-white">{{ featured.title }}</div>
            </div>
            <div class="flex flex-col justify-center gap-3 p-6 sm:p-8">
                <p class="text-xs font-semibold uppercase tracking-widest text-sand-600">Next up</p>
                <h2 class="font-serif text-3xl font-semibold leading-tight text-gray-900 group-hover:text-blue-900">{{ featured.title }}</h2>
                <p class="text-gray-700">{{ when(featured.starts_at, featured.all_day) }}</p>
                <p v-if="featured.location || featured.is_virtual" class="text-gray-500">{{ featured.is_virtual ? 'Online' : featured.location }}</p>
                <p v-if="featured.description" class="line-clamp-4 text-sm text-gray-600">{{ featured.description }}</p>
                <p class="mt-2 flex flex-wrap items-center gap-3 text-sm">
                    <span v-if="featured.host" class="text-gray-500">Hosted by {{ featured.host }}</span>
                    <span v-if="featured.going" class="text-gray-500">· {{ featured.going }} going</span>
                </p>
                <span :class="['mt-2 inline-flex w-fit rounded-lg px-4 py-2 text-sm font-semibold',
                               featured.my_status === 'pending' ? 'bg-amber-400 text-amber-950' : 'bg-blue-900 text-white']">
                    {{ featured.my_status === 'pending' ? 'Answer the invitation' : featured.my_status ? `${answerLabel[featured.my_status]} · see the event` : 'See the event' }}
                </span>
            </div>
        </Link>
        <p v-else class="mt-6 rounded-xl bg-white p-6 text-center text-gray-500 ring-1 ring-gray-200">Nothing coming up yet.</p>

        <!-- Then the rest, smaller. -->
        <section v-if="upcoming.length" class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <EventTile v-for="e in upcoming" :key="e.id" :event="e" />
        </section>

        <section class="mt-10 overflow-hidden rounded-2xl border border-gray-200 bg-white">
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

    </AppLayout>
</template>

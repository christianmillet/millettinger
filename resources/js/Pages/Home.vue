<script setup>
import { ref } from 'vue'
import { Link } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import Band from '@/Components/Band.vue'
import ChapterHead from '@/Components/ChapterHead.vue'
import Avatar from '@/Components/Avatar.vue'
import EventTile from '@/Components/EventTile.vue'
import MomentCard from '@/Components/MomentCard.vue'
import PhotoMosaic from '@/Components/PhotoMosaic.vue'
import PhotoViewer from '@/Components/PhotoViewer.vue'
import { when, shortDate } from '@/format.js'

// The front door is the experience, after TrojanConnect's home and Social
// page: what's live, what's next, the newest pictures, the people and how
// they're connected, birthdays and the tribes. Every band is a way down into
// its own page: the event, the album, a person, a tribe, My page.
const props = defineProps({
    firstName: { type: [String, null], default: null },
    waiting: { type: Number, default: 0 },
    live: { type: Array, default: () => [] },
    featured: { type: [Object, null], default: null },
    upcoming: { type: Array, default: () => [] },
    thisWeek: { type: Array, default: () => [] },
    photos: { type: Array, default: () => [] },
    people: { type: Array, default: () => [] },
    peopleCount: { type: Number, default: 0 },
    peopleAreCircle: { type: Boolean, default: false },
    connections: { type: Array, default: () => [] },
    birthdays: { type: Array, default: () => [] },
    tribes: { type: Array, default: () => [] },
    memories: { type: Array, default: () => [] },
    counts: { type: Object, default: () => ({}) },
    myPerson: { type: [Number, null], default: null },
})

const viewing = ref(null)
const whenBirthday = (b) => (b.in_days === 0 ? 'Today!' : b.in_days === 1 ? 'Tomorrow' : `${b.date} · in ${b.in_days} days`)
</script>

<template>
    <AppLayout title="Home" :framed="false">
        <!-- Happening now: the event page is where it's all going on. -->
        <section v-if="live.length" class="bg-red-700 text-white">
            <div class="page-frame flex flex-wrap items-center gap-x-6 gap-y-2 py-3">
                <span class="flex items-center gap-2 text-xs font-bold uppercase tracking-widest">
                    <span class="h-2 w-2 animate-pulse rounded-full bg-white"></span> Happening now
                </span>
                <Link v-for="e in live" :key="e.id" :href="route('events.show', e.id)" class="text-sm font-semibold underline-offset-4 hover:underline">
                    {{ e.title }} <span class="font-normal text-white/80">· {{ e.stream ? 'watch live, ' : '' }}see the snapshots →</span>
                </Link>
            </div>
        </section>

        <!-- The welcome, with the next gathering as the picture. -->
        <section class="relative isolate overflow-hidden bg-blue-950 text-white">
            <img v-if="featured?.cover_url" :src="featured.cover_url" alt="" class="absolute inset-0 h-full w-full object-cover" />
            <div class="absolute inset-0 bg-gradient-to-b from-blue-950/50 via-blue-950/60 to-blue-950/90" aria-hidden="true"></div>
            <div class="page-frame relative grid gap-8 py-14 sm:py-20 lg:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)] lg:items-end">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-widest text-white/70">Welcome home{{ firstName ? `, ${firstName}` : '' }}</p>
                    <h1 class="mt-3 font-serif text-4xl font-semibold leading-tight sm:text-5xl">
                        Where the family<br class="hidden sm:block" /> comes together.
                    </h1>
                    <p class="mt-4 max-w-xl text-white/80">
                        {{ counts.people }} people · {{ counts.households }} households · {{ counts.tribes }} tribes.
                        Every gathering, every picture and every connection in one place.
                    </p>
                    <div class="mt-6 flex flex-wrap gap-3">
                        <Link :href="route('me')" class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-blue-950 hover:bg-blue-50">My page</Link>
                        <Link :href="route('calendar')" class="rounded-lg border border-white/40 px-4 py-2 text-sm font-medium hover:bg-white/10">Calendar</Link>
                        <Link :href="route('tribes')" class="rounded-lg border border-white/40 px-4 py-2 text-sm font-medium hover:bg-white/10">Tribes</Link>
                        <Link v-if="waiting" :href="route('me')" class="rounded-lg bg-amber-400 px-4 py-2 text-sm font-semibold text-amber-950 hover:bg-amber-300">
                            {{ waiting }} {{ waiting === 1 ? 'invitation needs' : 'invitations need' }} your answer
                        </Link>
                    </div>
                </div>

                <Link v-if="featured" :href="route('events.show', featured.id)" class="block rounded-2xl bg-white/10 p-5 ring-1 ring-white/20 backdrop-blur transition hover:bg-white/15">
                    <p class="text-xs font-semibold uppercase tracking-widest text-amber-300">Next up</p>
                    <p class="mt-2 text-2xl font-semibold">{{ featured.title }}</p>
                    <p class="mt-1 text-sm text-white/80">{{ when(featured.starts_at, featured.all_day) }}</p>
                    <p v-if="featured.location || featured.is_virtual" class="text-sm text-white/70">{{ featured.is_virtual ? 'Online' : featured.location }}</p>
                    <p v-if="featured.description" class="mt-3 line-clamp-3 text-sm text-white/75">{{ featured.description }}</p>
                    <p class="mt-4 text-sm font-medium">
                        <span v-if="featured.going">{{ featured.going }} going · </span>
                        <span v-if="featured.my_status === 'pending'" class="text-amber-300">Answer the invitation →</span>
                        <span v-else>See the event →</span>
                    </p>
                </Link>
            </div>
        </section>

        <!-- This week in the family: the small things that used to get lost in group texts. -->
        <Band tone="sand" title="This week in the family">
            <ChapterHead title="This week in the family" :count="thisWeek.length"
                         :line="thisWeek.length ? 'The newest moments from the people around you.' : 'Nothing posted this week yet. A new puppy, a play, a good dinner: add it.'"
                         :href="route('memories')" cta="All memories →">
                <template #aside>
                    <Link :href="route('memories.create')" class="rounded-lg bg-blue-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-blue-800">Add a moment</Link>
                </template>
            </ChapterHead>
            <div v-if="thisWeek.length" class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <MomentCard v-for="m in thisWeek" :key="m.id" :item="m" />
            </div>
        </Band>

        <!-- Coming up -->
        <Band v-if="upcoming.length" tone="white" title="Coming up">
            <ChapterHead title="Coming up" :count="upcoming.length" line="The gatherings you're invited to. Each one has its own page: the invitation, then the live album, then the memories." :href="route('calendar')" cta="Calendar →" />
            <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <EventTile v-for="e in upcoming" :key="e.id" :event="e" />
            </div>
        </Band>

        <!-- The newest pictures and clips, on navy like TC's photo wall. -->
        <Band v-if="photos.length" tone="navy" title="Photos">
            <ChapterHead title="Newest photos & clips" line="From every event you were invited to, whether you made it or not." :href="route('photos')" cta="All photos →" dark />
            <PhotoMosaic :photos="photos" class="mt-6" @open="viewing = $event" />
        </Band>

        <!-- People and how they're connected -->
        <Band tone="sand" title="People">
            <div class="grid gap-10 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
                <div>
                    <ChapterHead :title="peopleAreCircle ? 'Your people' : 'The family'" :count="peopleCount"
                                 :line="peopleAreCircle ? 'Your household, your relatives and your tribes.' : 'Everyone on the site.'"
                                 :href="route('family')" cta="Family →" />
                    <div class="mt-6 grid grid-cols-3 gap-4 sm:grid-cols-6">
                        <Link v-for="p in people" :key="p.id" :href="route('people.show', p.id)" class="group flex flex-col items-center text-center">
                            <Avatar :name="p.name" :src="p.avatar" size="h-16 w-16 text-xl" />
                            <span class="mt-2 line-clamp-2 text-xs font-medium text-gray-800 group-hover:text-blue-900">{{ p.name }}</span>
                        </Link>
                    </div>
                    <Link v-if="myPerson" :href="route('people.tree', myPerson)" class="mt-6 inline-block text-sm font-medium text-blue-900 hover:text-blue-700">See your family tree →</Link>
                </div>
                <div v-if="connections.length">
                    <h3 class="text-sm font-semibold uppercase tracking-wide text-sand-800">Family connections</h3>
                    <p class="mt-1 text-sm text-sand-600">The newest links on the tree.</p>
                    <ul class="mt-4 space-y-3">
                        <li v-for="(c, i) in connections" :key="i" class="flex items-center gap-3 rounded-xl bg-white p-3 ring-1 ring-sand-200">
                            <div class="flex -space-x-2">
                                <Avatar :name="c.relative.name" :src="c.relative.avatar" size="h-9 w-9 text-sm ring-2 ring-white" />
                                <Avatar :name="c.person.name" :src="c.person.avatar" size="h-9 w-9 text-sm ring-2 ring-white" />
                            </div>
                            <p class="text-sm text-gray-700">
                                <Link :href="route('people.show', c.relative.id)" class="font-semibold text-gray-900 hover:text-blue-900">{{ c.relative.name }}</Link>
                                is
                                <Link :href="route('people.show', c.person.id)" class="font-semibold text-gray-900 hover:text-blue-900">{{ c.person.name }}</Link>’s {{ c.words }}
                            </p>
                        </li>
                    </ul>
                </div>
            </div>
        </Band>

        <!-- Tribes -->
        <Band v-if="tribes.length" tone="white" title="Tribes">
            <ChapterHead title="Tribes" :count="counts.tribes" line="Family branches and circles of friends. Tribes can hold smaller tribes, and each one has its own page." :href="route('tribes')" cta="All tribes →" />
            <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Link v-for="t in tribes" :key="t.id" :href="route('tribes.show', t.slug)"
                      class="group overflow-hidden rounded-xl border border-gray-200 bg-white transition hover:border-blue-300">
                    <div class="relative flex aspect-[16/7] items-end bg-gradient-to-br from-sand-300 to-sand-600 p-3">
                        <img v-if="t.cover" :src="t.cover" alt="" class="absolute inset-0 h-full w-full object-cover" />
                        <span v-if="t.mine" class="relative rounded-full bg-white/90 px-2 py-0.5 text-[11px] font-semibold text-blue-900">Your tribe</span>
                    </div>
                    <div class="p-4">
                        <p v-if="t.parent" class="text-[11px] font-semibold uppercase tracking-wide text-sand-600">{{ t.parent }}</p>
                        <p class="font-semibold text-gray-900 group-hover:text-blue-900">{{ t.name }}</p>
                        <p class="text-sm text-gray-500">{{ t.count }} {{ t.count === 1 ? 'person' : 'people' }}</p>
                    </div>
                </Link>
            </div>
        </Band>

        <!-- Birthdays and the latest words, side by side. -->
        <Band v-if="birthdays.length || memories.length" tone="gray" title="Birthdays and memories">
            <div class="grid gap-10 lg:grid-cols-2">
                <div v-if="birthdays.length">
                    <ChapterHead title="Birthdays coming up" line="The next 30 days." />
                    <ul class="mt-5 divide-y divide-gray-200 rounded-xl bg-white ring-1 ring-gray-200">
                        <li v-for="b in birthdays" :key="b.id">
                            <Link :href="route('people.show', b.id)" class="flex items-center gap-3 px-4 py-3 hover:bg-gray-50">
                                <Avatar :name="b.name" :src="b.avatar" size="h-10 w-10 text-sm" />
                                <span class="flex-1">
                                    <span class="block font-medium text-gray-900">{{ b.name }}</span>
                                    <span class="text-sm text-gray-500">Turns {{ b.turns }}</span>
                                </span>
                                <span :class="['text-sm', b.in_days <= 1 ? 'font-semibold text-red-700' : 'text-gray-500']">{{ whenBirthday(b) }}</span>
                            </Link>
                        </li>
                    </ul>
                </div>
                <div v-if="memories.length">
                    <ChapterHead title="Memories & messages" line="What people are saying on the event pages." />
                    <ul class="mt-5 space-y-3">
                        <li v-for="m in memories" :key="m.id" class="rounded-xl bg-white p-4 ring-1 ring-gray-200">
                            <p class="text-sm text-gray-800">“{{ m.body }}”</p>
                            <p class="mt-2 text-xs text-gray-500">
                                {{ m.author }} · {{ shortDate(m.at) }} ·
                                <Link :href="route('events.show', m.event.id)" class="font-medium text-blue-900 hover:text-blue-700">{{ m.event.title }}</Link>
                            </p>
                        </li>
                    </ul>
                </div>
            </div>
        </Band>

        <PhotoViewer v-model:current="viewing" :photos="photos" />
    </AppLayout>
</template>

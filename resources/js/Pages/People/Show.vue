<script setup>
import { computed, ref } from 'vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import AlsoFamily from '@/Components/AlsoFamily.vue'
import Avatar from '@/Components/Avatar.vue'
import Band from '@/Components/Band.vue'
import ChapterHead from '@/Components/ChapterHead.vue'
import EventTile from '@/Components/EventTile.vue'
import MomentTimeline from '@/Components/MomentTimeline.vue'
import PhotoMosaic from '@/Components/PhotoMosaic.vue'
import PhotoUploader from '@/Components/PhotoUploader.vue'
import PhotoViewer from '@/Components/PhotoViewer.vue'
import { answerLabel, shortDate, when } from '@/format.js'

// A person's page, after TrojanConnect's member page. On your own page the
// top is yours alone: what needs you and what's new in your circles.
const props = defineProps({
    mine: { type: [Object, null], default: null },
    person: { type: Object, required: true },
    family: { type: Array, default: () => [] },
    hints: { type: Array, default: () => [] },
    story: { type: Array, default: () => [] },
    pets: { type: Array, default: () => [] },
    canAddPet: { type: Boolean, default: false },
    familyCount: { type: Number, default: 0 },
    tribes: { type: Array, default: () => [] },
    photos: { type: Array, default: () => [] },
    upcoming: { type: Array, default: () => [] },
    past: { type: Array, default: () => [] },
    isOwner: { type: Boolean, default: false },
    canEditFamily: { type: Boolean, default: false },
    canEditProfile: { type: Boolean, default: false },
    relations: { type: Array, default: () => [] },
    everyone: { type: Array, default: () => [] },
})

const first = computed(() => props.person.first)
const viewing = ref(null)
const showUpload = ref(false)
const showFamilyAdd = ref(false)
const newPerson = ref(false)

const form = useForm({ relative_id: '', new_first_name: '', new_last_name: '', relation: 'parent', also: [] })
const hintsUrl = computed(() => (!newPerson.value && form.relative_id ? route('people.hints', { person: props.person.id, relative_id: form.relative_id, relation: form.relation }) : null))
const addFamily = () => form
    .transform((d) => (newPerson.value ? { ...d, relative_id: null } : { ...d, new_first_name: null, new_last_name: null }))
    .post(route('people.relatives.store', props.person.id), { preserveScroll: true, onSuccess: () => { form.reset(); showFamilyAdd.value = false } })
const acceptHint = (h) => router.post(route('people.relatives.store', props.person.id), { relative_id: h.id, relation: h.relation }, { preserveScroll: true })
const dismissHint = (h) => router.delete(route('people.hints.dismiss', props.person.id), { data: { relative_id: h.id, relation: h.relation }, preserveScroll: true })
const removeFamily = (p, relation) => router.delete(route('people.relatives.destroy', props.person.id), { data: { relative_id: p.id, relation }, preserveScroll: true })

const years = computed(() => {
    const { born, died } = props.person

    return born && died ? `${born}–${died}` : born ? `Born ${born}` : died ? `Died ${died}` : null
})
const subline = computed(() => [
    !props.person.name.startsWith(props.person.full_name) && props.person.full_name,
    props.person.maiden_name && `née ${props.person.maiden_name}`,
    props.person.place,
    props.person.deceased ? years.value : props.person.birthday && `Birthday ${props.person.birthday}`,
].filter(Boolean).join(' · '))

const whenBirthday = (b) => (b.in_days === 0 ? 'Today!' : b.in_days === 1 ? 'Tomorrow' : `${b.date} · in ${b.in_days} days`)
</script>

<template>
    <AppLayout :title="person.name" :framed="false">
        <!-- Owner bar, as on TrojanConnect: only you see it. -->
        <div v-if="isOwner" class="border-b border-sage-100 bg-sage-50">
            <div class="page-frame flex flex-wrap items-center justify-between gap-x-6 gap-y-1 py-2.5">
                <p class="text-[13px] text-sage-900"><strong class="font-semibold">This is your page.</strong> The top part is just for you; family sees your profile below.</p>
                <div class="flex items-center gap-5 text-[13px] font-medium">
                    <Link :href="route('people.tree', person.id)" class="text-sage-900 hover:text-sage-600">Family tree</Link>
                    <Link :href="route('people.edit', person.id)" class="text-gray-500 hover:text-sage-900">Edit</Link>
                </div>
            </div>
        </div>

        <div class="page-frame space-y-8 py-8">
            <!-- The hero -->
            <section class="flex flex-wrap items-center gap-6 rounded-2xl border border-gray-200 bg-white px-7 py-6">
                <Avatar :name="person.name" :src="person.avatar" size="h-24 w-24 text-3xl shadow ring-4 ring-white" />
                <div class="min-w-0 flex-1 basis-[320px]">
                    <h1 class="text-[28px] font-bold leading-tight text-sage-900">{{ person.name }}</h1>
                    <p v-if="subline" class="text-sm text-gray-500">{{ subline }}</p>
                    <p v-if="person.deceased" class="mt-1 text-sm italic text-sand-600">In memoriam</p>
                </div>
                <div class="ml-auto flex flex-wrap gap-3">
                    <Link :href="route('people.tree', person.id)" class="rounded-lg bg-clay-600 px-4 py-2 text-sm font-medium text-white hover:bg-clay-700">Family tree</Link>
                    <Link v-if="canEditProfile && !isOwner" :href="route('people.edit', person.id)" class="rounded-lg border border-gray-200 px-4 py-2 text-sm font-medium text-sage-900 hover:bg-sage-50">Edit</Link>
                </div>
            </section>

            <!-- Yours alone: what needs you, and what's new in your circles. -->
            <template v-if="mine">
                <section v-if="mine.waiting.length" class="rounded-2xl border border-gold-200 bg-gold-50 p-5">
                    <h2 class="text-lg font-semibold text-gold-950">Waiting for your answer</h2>
                    <ul class="mt-3 grid gap-3 sm:grid-cols-2">
                        <li v-for="e in mine.waiting" :key="e.id">
                            <Link :href="route('events.show', e.id)" class="flex items-center gap-3 rounded-xl bg-white p-3 ring-1 ring-gold-200 hover:ring-gold-400">
                                <img v-if="e.cover_url" :src="e.cover_url" alt="" class="h-14 w-20 rounded-md object-cover" />
                                <span class="min-w-0">
                                    <span class="block truncate font-semibold text-gray-900">{{ e.title }}</span>
                                    <span class="block text-xs text-gray-500">{{ when(e.starts_at) }}</span>
                                </span>
                                <span class="ml-auto shrink-0 rounded-lg bg-clay-600 px-3 py-1.5 text-xs font-medium text-white">RSVP</span>
                            </Link>
                        </li>
                    </ul>
                </section>

                <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                    <section class="space-y-4">
                        <ChapterHead title="New in your circles" :line="`Photos and comments from your household, family and tribes (${mine.circleSize} people).`" />
                        <PhotoMosaic v-if="mine.photos.length" :photos="mine.photos.filter((p) => p.kind === 'photo')" mode="grid" @open="viewing = $event" />
                        <ul v-if="mine.comments.length" class="divide-y divide-gray-100 rounded-xl border border-gray-200 bg-white">
                            <li v-for="c in mine.comments" :key="c.id" class="px-4 py-3 text-sm">
                                <span class="font-semibold">{{ c.author }}</span>
                                <span class="text-gray-500"> on </span>
                                <Link :href="route('events.show', c.event.id)" class="font-medium text-sage-900 hover:underline">{{ c.event.title }}</Link>
                                <span class="ml-2 text-xs text-gray-400">{{ shortDate(c.at) }}</span>
                                <p class="mt-0.5 line-clamp-2 text-gray-700">{{ c.body }}</p>
                            </li>
                        </ul>
                        <p v-if="!mine.photos.length && !mine.comments.length" class="rounded-xl border border-dashed border-gray-300 bg-white px-5 py-6 text-center text-sm text-gray-500">
                            Nothing new yet. Photos and comments from your family’s events will show up here.
                        </p>
                        <div v-if="mine.loved?.length" class="space-y-4 pt-6">
                            <ChapterHead title="Photos I loved" :count="mine.loved.length" line="Every photo you gave a heart, across every event, newest first." />
                            <PhotoMosaic :photos="mine.loved" mode="grid" @open="viewing = $event" />
                        </div>
                    </section>
                    <aside class="space-y-4">
                        <section class="rounded-2xl border border-gray-200 bg-white p-5">
                            <h2 class="font-semibold">Birthdays coming up</h2>
                            <ul v-if="mine.birthdays.length" class="mt-3 space-y-2.5">
                                <li v-for="b in mine.birthdays" :key="b.id">
                                    <Link :href="route('people.show', b.id)" class="flex items-center gap-2.5 text-sm hover:text-sage-900">
                                        <Avatar :name="b.name" :src="b.avatar" size="h-8 w-8 text-xs" />
                                        <span class="min-w-0 flex-1"><span class="block truncate font-medium">{{ b.name }}</span>
                                            <span class="block text-xs text-gray-500">{{ whenBirthday(b) }} · turns {{ b.turns }}</span></span>
                                    </Link>
                                </li>
                            </ul>
                            <p v-else class="mt-2 text-sm text-gray-500">None in the next few weeks.</p>
                        </section>
                    </aside>
                </div>
            </template>

            <!-- About -->
            <section v-if="person.bio || person.email || person.phone || (isOwner && !person.bio)" class="space-y-3">
                <p v-if="person.bio" class="max-w-prose whitespace-pre-line text-[15px] text-gray-700">{{ person.bio }}</p>
                <div v-else-if="isOwner" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-dashed border-gray-300 px-4 py-3">
                    <p class="text-sm text-gray-500">A line about you and what you’re up to goes here.</p>
                    <Link :href="route('people.edit', person.id)" class="text-sm font-medium text-sage-900 hover:text-sage-600">Write it</Link>
                </div>
                <div v-if="person.email || person.phone" class="flex flex-wrap gap-x-6 gap-y-1 text-sm">
                    <a v-if="person.email" :href="`mailto:${person.email}`" class="text-sage-700 hover:text-sage-900">✉︎ {{ person.email }}</a>
                    <a v-if="person.phone" :href="`tel:${person.phone}`" class="text-sage-700 hover:text-sage-900">☏ {{ person.phone }}</a>
                </div>
            </section>
        </div>

        <!-- Their story: moments they're in and gatherings they went to, year by year. -->
        <Band tone="white" title="Story">
            <ChapterHead :title="isOwner ? 'Your story' : `${first}’s story`" :count="story.length"
                         :line="isOwner ? 'Your moments and milestones, and the gatherings you went to.' : `${first}’s moments and milestones, and the gatherings they went to.`">
                <template #aside>
                    <Link :href="route('memories.create', { person: person.id })" class="rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-sm font-medium text-sage-900 hover:border-sage-200 hover:bg-sage-50">+ Add a moment</Link>
                </template>
            </ChapterHead>
            <MomentTimeline v-if="story.length" :items="story" cols="sm:grid-cols-2 lg:grid-cols-4" class="mt-6 bg-white" />
            <p v-else class="mt-6 rounded-xl border border-dashed border-gray-300 bg-white px-5 py-7 text-center text-sm text-gray-500">
                Nothing yet. Moments {{ isOwner ? 'you’re' : `${first} is` }} in will build {{ isOwner ? 'your' : 'their' }} story here, year by year.
            </p>
        </Band>

        <!-- Family: the strip, closest first, with "+ Add family". -->
        <Band tone="sand" title="Family">
            <ChapterHead title="Family" :count="familyCount" :line="person.household ? `Lives with ${person.household.name}.` : null" :href="route('people.tree', person.id)" cta="See the tree →">
                <template v-if="canEditFamily" #aside>
                    <button type="button" class="cursor-pointer rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-sm font-medium text-sage-900 hover:border-sage-200 hover:bg-sage-50"
                            @click="showFamilyAdd = !showFamilyAdd">{{ showFamilyAdd ? 'Cancel' : '+ Add family' }}</button>
                </template>
            </ChapterHead>

            <form v-if="showFamilyAdd" class="mt-5 flex flex-wrap items-end gap-2 rounded-xl border border-gray-200 bg-white p-4" @submit.prevent="addFamily">
                <template v-if="!newPerson">
                    <select v-model="form.relative_id" class="rounded-lg border border-gray-300 px-3 py-2 text-sm">
                        <option value="" disabled>Choose someone</option>
                        <option v-for="p in everyone" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                </template>
                <template v-else>
                    <input v-model="form.new_first_name" placeholder="First name" class="w-32 rounded-lg border border-gray-300 px-3 py-2 text-sm" />
                    <input v-model="form.new_last_name" placeholder="Last name" class="w-32 rounded-lg border border-gray-300 px-3 py-2 text-sm" />
                </template>
                <span class="pb-2 text-sm text-gray-600">is {{ isOwner ? 'my' : `${first}’s` }}</span>
                <select v-model="form.relation" class="rounded-lg border border-gray-300 px-3 py-2 text-sm">
                    <option v-for="r in relations" :key="r.value" :value="r.value">{{ r.label.toLowerCase() }}</option>
                </select>
                <button type="submit" :disabled="form.processing" class="cursor-pointer rounded-lg bg-clay-600 px-4 py-2 text-sm font-medium text-white">Add</button>
                <button type="button" class="cursor-pointer pb-2 text-xs text-sage-900 hover:underline" @click="newPerson = !newPerson">
                    {{ newPerson ? 'Pick someone already here' : 'Someone not on the site yet?' }}
                </button>
                <AlsoFamily v-model="form.also" :url="hintsUrl" :who="isOwner ? 'You' : first" class="w-full" />
                <p v-for="(e, k) in form.errors" :key="k" class="w-full text-sm text-red-700">{{ e }}</p>
            </form>

            <!-- Links the tree points to but nobody has recorded; only people who can edit see them. -->
            <section v-if="hints.length" class="mt-5 rounded-xl border border-gold-200 bg-gold-50 p-4">
                <h3 class="text-sm font-semibold text-gold-950">Is this family too?</h3>
                <ul class="mt-2 divide-y divide-gold-200">
                    <li v-for="h in hints" :key="h.id" class="flex flex-wrap items-center gap-x-3 gap-y-2 py-2 text-sm">
                        <Avatar :name="h.name" :src="h.avatar" size="h-9 w-9 text-xs" />
                        <p class="min-w-0 flex-1 basis-48">
                            <Link :href="route('people.show', h.id)" class="font-semibold text-gray-900 hover:underline">{{ h.name }}</Link>
                            as {{ isOwner ? 'your' : `${first}’s` }} {{ h.role }}
                            <span class="block text-xs text-gray-600">{{ h.because }}{{ h.born ? ` · born ${h.born}` : '' }}</span>
                        </p>
                        <button type="button" class="cursor-pointer rounded-lg bg-clay-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-clay-700" @click="acceptHint(h)">Add</button>
                        <button type="button" class="cursor-pointer rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50" @click="dismissHint(h)">Not right</button>
                    </li>
                </ul>
            </section>

            <div v-if="family.length" class="mt-6 space-y-5">
                <div v-for="group in family" :key="group.relation">
                    <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-sand-600">{{ group.label }}</p>
                    <div class="flex flex-wrap gap-3">
                        <div v-for="p in group.people" :key="p.id" class="group relative">
                            <Link :href="route('people.show', p.id)" class="flex w-28 flex-col items-center rounded-xl border border-sand-300 bg-white px-2 pb-2 pt-3 text-center hover:border-sage-200">
                                <Avatar :name="p.name" :src="p.avatar" size="h-14 w-14 text-lg" />
                                <span class="mt-1.5 line-clamp-2 text-[13px] font-semibold leading-4 text-gray-900">{{ p.name }}</span>
                                <span v-if="p.deceased" class="text-[10px] italic text-sand-600">In memoriam</span>
                            </Link>
                            <button v-if="canEditFamily" type="button" title="Remove this link"
                                    class="absolute right-1 top-1 hidden h-5 w-5 cursor-pointer items-center justify-center rounded-full bg-white text-xs text-gray-400 ring-1 ring-gray-200 hover:text-red-600 group-hover:flex"
                                    @click="removeFamily(p, group.relation)">×</button>
                        </div>
                    </div>
                </div>
            </div>
            <p v-else class="mt-6 rounded-xl border border-dashed border-sand-300 bg-white px-5 py-6 text-center text-sm text-gray-500">
                No family linked yet.<template v-if="canEditFamily"> Start with parents, a spouse or children; the tree builds itself from there.</template>
            </p>

            <div v-if="person.household?.members.length" class="mt-6">
                <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-sand-600">{{ person.household.name }}</p>
                <div class="flex flex-wrap gap-2">
                    <Link v-for="m in person.household.members" :key="m.id" :href="route('people.show', m.id)"
                          class="flex items-center gap-2 rounded-full border border-sand-300 bg-white py-1 pl-1 pr-3 text-sm hover:border-sage-200">
                        <Avatar :name="m.name" :src="m.avatar" size="h-7 w-7 text-xs" />{{ m.name }}
                    </Link>
                </div>
            </div>

            <div v-if="pets.length || canAddPet" class="mt-6">
                <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-sand-600">Pets</p>
                <div class="flex flex-wrap gap-2">
                    <Link v-for="p in pets" :key="p.id" :href="route('pets.show', p.id)"
                          class="flex items-center gap-2 rounded-full border border-sand-300 bg-white py-1 pl-1 pr-3 text-sm hover:border-sage-200">
                        <Avatar :name="p.name" :src="p.avatar" size="h-7 w-7 text-xs" />{{ p.name }}<span v-if="p.gone" class="text-xs italic text-sand-600">remembered</span>
                    </Link>
                    <Link v-if="canAddPet" :href="route('pets.create', $page.props.auth.user.can_host ? { household: person.household_id } : {})"
                          class="rounded-full border border-dashed border-sand-400 px-3 py-1 text-sm text-sage-900 hover:border-sage-300">+ Add a pet</Link>
                </div>
            </div>

            <div v-if="tribes.length" class="mt-6">
                <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-sand-600">Tribes</p>
                <div class="flex flex-wrap gap-2">
                    <Link v-for="t in tribes" :key="t.id" :href="route('tribes.show', t.slug)"
                          class="rounded-full border border-sand-300 bg-white px-3 py-1 text-sm hover:border-sage-200">
                        <span v-if="t.parent" class="text-sand-600">{{ t.parent }} › </span>{{ t.name }}
                    </Link>
                </div>
            </div>
        </Band>

        <!-- Events: coming up, and the ones they were at. -->
        <Band v-if="upcoming.length || past.length" tone="white" title="Events">
            <ChapterHead title="Events" :count="upcoming.length + past.length" :line="isOwner ? 'What you’re invited to, and the ones you were at.' : `What ${first} is going to, and has been to.`" />
            <div v-if="upcoming.length" class="mt-6">
                <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-400">Coming up</p>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <EventTile v-for="e in upcoming" :key="e.id" :event="{ ...e, my_status: e.status }" />
                </div>
            </div>
            <div v-if="past.length" class="mt-8">
                <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-400">Been there</p>
                <ul class="divide-y divide-gray-100 rounded-xl border border-gray-200">
                    <li v-for="e in past" :key="e.id">
                        <Link :href="route('events.show', e.id)" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                            <span class="font-medium text-gray-900">{{ e.title }}</span>
                            <span class="text-sm text-gray-500">{{ shortDate(e.starts_at) }}<template v-if="e.photos"> · {{ e.photos }} photos</template></span>
                        </Link>
                    </li>
                </ul>
            </div>
        </Band>

        <!-- Photos they're in. -->
        <Band tone="gray" title="Photos">
            <ChapterHead title="Photos" :count="photos.length" :line="photos.length ? `Photos ${isOwner ? 'you’re' : first + ' is'} tagged in.` : null">
                <template #aside>
                    <button type="button" class="cursor-pointer rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-sm font-medium text-sage-900 hover:border-sage-200 hover:bg-sage-50"
                            @click="showUpload = !showUpload">{{ showUpload ? 'Cancel' : '+ Add a photo' }}</button>
                </template>
            </ChapterHead>
            <div class="mt-6 space-y-5">
                <PhotoUploader v-if="showUpload" :tag="person.id" @done="showUpload = false" />
                <PhotoMosaic v-if="photos.length" :photos="photos.filter((p) => p.kind === 'photo')" @open="viewing = $event" />
                <p v-else class="rounded-xl border border-dashed border-gray-300 bg-white px-5 py-7 text-center text-sm text-gray-500">
                    No photos of {{ isOwner ? 'you' : first }} yet. Add one, or tag {{ isOwner ? 'yourself' : 'them' }} in an event’s album.
                </p>
            </div>
        </Band>

        <PhotoViewer v-model:current="viewing" :photos="[...(mine?.photos || []), ...(mine?.loved || []), ...photos].filter((p) => p.kind === 'photo')" />
    </AppLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import Band from '@/Components/Band.vue'
import ChapterHead from '@/Components/ChapterHead.vue'
import Avatar from '@/Components/Avatar.vue'
import EventTile from '@/Components/EventTile.vue'
import PhotoMosaic from '@/Components/PhotoMosaic.vue'
import PhotoViewer from '@/Components/PhotoViewer.vue'
import { shortDate } from '@/format.js'

// A tribe's own page, in the spirit of TrojanConnect's class page: who's in
// it (smaller tribes included), where it sits among the other tribes, what
// they're going to, their pictures and their birthdays. Stewards shape it.
const props = defineProps({
    tribe: { type: Object, required: true },
    people: { type: Array, default: () => [] },
    upcoming: { type: Array, default: () => [] },
    past: { type: Array, default: () => [] },
    photos: { type: Array, default: () => [] },
    birthdays: { type: Array, default: () => [] },
    isMember: { type: Boolean, default: false },
    canManage: { type: Boolean, default: false },
    everyone: { type: Array, default: () => [] },
    otherTribes: { type: Array, default: () => [] },
})

const viewing = ref(null)
const panel = ref(null) // 'people' | 'sub' | 'related' | 'edit'
const toggle = (name) => { panel.value = panel.value === name ? null : name }

const living = computed(() => props.people.filter((p) => !p.deceased))
const remembered = computed(() => props.people.filter((p) => p.deceased))
const notYetIn = computed(() => props.everyone.filter((p) => !props.tribe.own_members.includes(p.id)))

const addPeople = useForm({ people: [], steward: false })
const subTribe = useForm({ name: '', description: '', parent_id: props.tribe.id })
const relate = useForm({ related_id: '', note: '' })
const edit = useForm({ name: props.tribe.name, description: props.tribe.description || '', parent_id: props.tribe.ancestors.at(-1)?.id ?? null, cover: null })

const done = () => { panel.value = null }
const saveAdd = () => addPeople.post(route('tribes.members.store', props.tribe.slug), { preserveScroll: true, onSuccess: () => { addPeople.reset(); done() } })
const saveSub = () => subTribe.post(route('tribes.store'))
const saveRelate = () => relate.post(route('tribes.related.store', props.tribe.slug), { preserveScroll: true, onSuccess: () => { relate.reset(); done() } })
const saveEdit = () => edit.post(route('tribes.update', props.tribe.slug), { forceFormData: true, preserveScroll: true, onSuccess: done })
const removePerson = (p) => router.delete(route('tribes.members.destroy', [props.tribe.slug, p.id]), { preserveScroll: true })
const unrelate = (t) => router.delete(route('tribes.related.destroy', [props.tribe.slug, t.slug]), { preserveScroll: true })

const whenBirthday = (b) => (b.in_days === 0 ? 'Today!' : b.in_days === 1 ? 'Tomorrow' : `${b.date} · in ${b.in_days} days`)
const tool = 'rounded-lg border border-white/30 px-3 py-1.5 text-sm font-medium text-white hover:bg-white/10'
</script>

<template>
    <AppLayout :title="tribe.name" :framed="false">
        <!-- Hero: the tribe's picture, where it sits, how many. -->
        <section class="relative isolate overflow-hidden bg-blue-950 text-white">
            <img v-if="tribe.cover" :src="tribe.cover" alt="" class="absolute inset-0 h-full w-full object-cover" />
            <div class="absolute inset-0 bg-gradient-to-b from-blue-950/40 to-blue-950/90" aria-hidden="true"></div>
            <div class="page-frame relative py-12 sm:py-16">
                <nav class="flex flex-wrap items-center gap-1.5 text-sm text-white/70" aria-label="Tribe">
                    <Link :href="route('tribes')" class="hover:text-white">Tribes</Link>
                    <template v-for="a in tribe.ancestors" :key="a.id">
                        <span aria-hidden="true">›</span>
                        <Link :href="route('tribes.show', a.slug)" class="hover:text-white">{{ a.name }}</Link>
                    </template>
                </nav>
                <h1 class="mt-3 font-serif text-4xl font-semibold sm:text-5xl">{{ tribe.name }}</h1>
                <p v-if="tribe.description" class="mt-3 max-w-2xl text-lg text-white/80">{{ tribe.description }}</p>
                <p class="mt-4 text-sm text-white/70">
                    {{ living.length }} {{ living.length === 1 ? 'person' : 'people' }}
                    <template v-if="tribe.children.length"> · {{ tribe.children.length }} smaller {{ tribe.children.length === 1 ? 'tribe' : 'tribes' }}</template>
                    <template v-if="isMember"> · You're in this tribe</template>
                </p>
                <div v-if="canManage" class="mt-6 flex flex-wrap gap-2">
                    <button type="button" :class="tool" @click="toggle('people')">Add people</button>
                    <button type="button" :class="tool" @click="toggle('sub')">Add a smaller tribe</button>
                    <button type="button" :class="tool" @click="toggle('related')">Link a related tribe</button>
                    <button type="button" :class="tool" @click="toggle('edit')">Edit</button>
                </div>
            </div>
        </section>

        <!-- Steward tools -->
        <div v-if="canManage && panel" class="page-frame pt-6">
            <form v-if="panel === 'people'" class="space-y-3 rounded-xl bg-white p-5 ring-1 ring-gray-200" @submit.prevent="saveAdd">
                <p class="font-semibold text-gray-900">Add people to {{ tribe.name }}</p>
                <select v-model="addPeople.people" multiple size="8" class="w-full rounded-lg border-gray-300 text-sm">
                    <option v-for="p in notYetIn" :key="p.id" :value="p.id">{{ p.name }}</option>
                </select>
                <p class="text-xs text-gray-500">Hold Ctrl or ⌘ to pick several. People in a smaller tribe already count here.</p>
                <label class="flex items-center gap-2 text-sm"><input v-model="addPeople.steward" type="checkbox" /> Make them stewards (they can shape this tribe)</label>
                <button :disabled="addPeople.processing || !addPeople.people.length" class="rounded-lg bg-blue-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-50">Add</button>
            </form>
            <form v-else-if="panel === 'sub'" class="grid gap-3 rounded-xl bg-white p-5 ring-1 ring-gray-200 sm:grid-cols-[1fr_2fr_auto]" @submit.prevent="saveSub">
                <p class="font-semibold text-gray-900 sm:col-span-3">A smaller tribe inside {{ tribe.name }}</p>
                <input v-model="subTribe.name" required placeholder="Name" class="rounded-lg border-gray-300 text-sm" />
                <input v-model="subTribe.description" placeholder="Who's in it, in a line" class="rounded-lg border-gray-300 text-sm" />
                <button :disabled="subTribe.processing" class="rounded-lg bg-blue-900 px-4 py-2 text-sm font-medium text-white">Start it</button>
            </form>
            <form v-else-if="panel === 'related'" class="grid gap-3 rounded-xl bg-white p-5 ring-1 ring-gray-200 sm:grid-cols-[1fr_2fr_auto]" @submit.prevent="saveRelate">
                <p class="font-semibold text-gray-900 sm:col-span-3">Related, not inside: like in-laws, or friends who are family</p>
                <select v-model="relate.related_id" required class="rounded-lg border-gray-300 text-sm">
                    <option value="" disabled>Pick a tribe</option>
                    <option v-for="t in otherTribes" :key="t.id" :value="t.id">{{ t.name }}</option>
                </select>
                <input v-model="relate.note" placeholder="How they're related (optional)" class="rounded-lg border-gray-300 text-sm" />
                <button :disabled="relate.processing" class="rounded-lg bg-blue-900 px-4 py-2 text-sm font-medium text-white">Link</button>
            </form>
            <form v-else-if="panel === 'edit'" class="grid gap-3 rounded-xl bg-white p-5 ring-1 ring-gray-200 sm:grid-cols-2" @submit.prevent="saveEdit">
                <label class="text-sm">Name <input v-model="edit.name" required class="mt-1 w-full rounded-lg border-gray-300 text-sm" /></label>
                <label class="text-sm">Inside
                    <select v-model="edit.parent_id" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                        <option :value="null">Nothing (a top tribe)</option>
                        <option v-for="t in otherTribes" :key="t.id" :value="t.id">{{ t.name }}</option>
                    </select>
                </label>
                <label class="text-sm sm:col-span-2">About <textarea v-model="edit.description" rows="2" class="mt-1 w-full rounded-lg border-gray-300 text-sm"></textarea></label>
                <label class="text-sm">Cover picture <input type="file" accept="image/*" class="mt-1 block text-sm" @change="edit.cover = $event.target.files[0]" /></label>
                <div class="flex items-end justify-end"><button :disabled="edit.processing" class="rounded-lg bg-blue-900 px-4 py-2 text-sm font-medium text-white">Save</button></div>
                <p v-for="(e, k) in edit.errors" :key="k" class="text-sm text-red-600 sm:col-span-2">{{ e }}</p>
            </form>
        </div>

        <!-- Where this tribe sits: the smaller tribes inside, and related tribes. -->
        <Band v-if="tribe.children.length || tribe.related.length" tone="white" title="Tribes around this one">
            <div class="grid gap-8 lg:grid-cols-2">
                <div v-if="tribe.children.length">
                    <ChapterHead :title="`Inside ${tribe.name}`" :count="tribe.children.length" line="Smaller tribes. Their people count here too." />
                    <div class="mt-5 grid gap-3 sm:grid-cols-2">
                        <Link v-for="c in tribe.children" :key="c.id" :href="route('tribes.show', c.slug)" class="rounded-xl border border-gray-200 bg-white p-4 hover:border-blue-300">
                            <p class="font-semibold text-gray-900">{{ c.name }}</p>
                            <p class="text-sm text-gray-500">{{ c.count }} {{ c.count === 1 ? 'person' : 'people' }}</p>
                        </Link>
                    </div>
                </div>
                <div v-if="tribe.related.length">
                    <ChapterHead title="Related tribes" :count="tribe.related.length" line="Connected, without one being inside the other." />
                    <ul class="mt-5 space-y-2">
                        <li v-for="r in tribe.related" :key="r.id" class="flex items-center gap-3 rounded-xl border border-gray-200 bg-white p-4">
                            <Link :href="route('tribes.show', r.slug)" class="flex-1">
                                <span class="block font-semibold text-gray-900 hover:text-blue-900">{{ r.name }}</span>
                                <span v-if="r.note" class="text-sm text-gray-500">{{ r.note }}</span>
                            </Link>
                            <button v-if="canManage" type="button" class="text-xs text-gray-400 hover:text-red-600" @click="unrelate(r)">Unlink</button>
                        </li>
                    </ul>
                </div>
            </div>
        </Band>

        <!-- People -->
        <Band tone="sand" title="People">
            <ChapterHead title="People" :count="living.length" :line="tribe.children.length ? 'Everyone in the tribe, the smaller tribes included.' : 'Everyone in the tribe.'" />
            <div class="mt-6 grid grid-cols-3 gap-5 sm:grid-cols-5 lg:grid-cols-8">
                <div v-for="p in living" :key="p.id" class="group relative flex flex-col items-center text-center">
                    <Link :href="route('people.show', p.id)" class="flex flex-col items-center">
                        <Avatar :name="p.name" :src="p.avatar" size="h-16 w-16 text-xl" />
                        <span class="mt-2 line-clamp-2 text-xs font-medium text-gray-900 group-hover:text-blue-900">{{ p.name }}</span>
                    </Link>
                    <span v-if="p.sub.length" class="text-[11px] text-sand-600">{{ p.sub[0] }}</span>
                    <span v-if="p.steward" class="text-[11px] font-semibold text-blue-900">Steward</span>
                    <button v-if="canManage && tribe.own_members.includes(p.id)" type="button" title="Remove from this tribe"
                            class="absolute right-2 top-0 hidden h-5 w-5 items-center justify-center rounded-full bg-white text-xs text-gray-400 ring-1 ring-gray-200 hover:text-red-600 group-hover:flex"
                            @click="removePerson(p)">×</button>
                </div>
            </div>
            <div v-if="remembered.length" class="mt-8">
                <p class="text-xs font-semibold uppercase tracking-wide text-sand-600">Remembered</p>
                <p class="mt-2 text-sm text-gray-600">
                    <template v-for="(p, i) in remembered" :key="p.id"><Link :href="route('people.show', p.id)" class="hover:text-blue-900">{{ p.name }}</Link><span v-if="i < remembered.length - 1">, </span></template>
                </p>
            </div>
        </Band>

        <!-- Events -->
        <Band v-if="upcoming.length || past.length" tone="white" title="Events">
            <ChapterHead title="Coming up" :count="upcoming.length" line="What this tribe is invited to that you can see." :href="route('calendar')" cta="Calendar →" />
            <div v-if="upcoming.length" class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <EventTile v-for="e in upcoming" :key="e.id" :event="e" />
            </div>
            <p v-else class="mt-4 text-sm text-gray-500">Nothing on the calendar yet.</p>
            <div v-if="past.length" class="mt-10">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-900">Been there</h3>
                <ul class="mt-3 divide-y divide-gray-100">
                    <li v-for="e in past" :key="e.id">
                        <Link :href="route('events.show', e.id)" class="flex items-center justify-between gap-4 py-2.5 text-sm hover:text-blue-900">
                            <span class="font-medium text-gray-900">{{ e.title }}</span>
                            <span class="text-gray-500">{{ shortDate(e.starts_at) }}</span>
                        </Link>
                    </li>
                </ul>
            </div>
        </Band>

        <!-- Photos -->
        <Band v-if="photos.length" tone="navy" title="Photos">
            <ChapterHead title="Photos" :count="photos.length" line="Pictures of this tribe's people, and the ones they've shared." :href="route('photos')" cta="All photos →" dark />
            <PhotoMosaic :photos="photos" class="mt-6" @open="viewing = $event" />
        </Band>

        <!-- Birthdays -->
        <Band v-if="birthdays.length" tone="gray" title="Birthdays">
            <ChapterHead title="Birthdays coming up" line="The next 60 days." />
            <ul class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <li v-for="b in birthdays" :key="b.id">
                    <Link :href="route('people.show', b.id)" class="flex items-center gap-3 rounded-xl bg-white px-4 py-3 ring-1 ring-gray-200 hover:ring-blue-300">
                        <Avatar :name="b.name" :src="b.avatar" size="h-10 w-10 text-sm" />
                        <span class="flex-1">
                            <span class="block font-medium text-gray-900">{{ b.name }}</span>
                            <span class="text-sm text-gray-500">Turns {{ b.turns }}</span>
                        </span>
                        <span :class="['text-sm', b.in_days <= 1 ? 'font-semibold text-red-700' : 'text-gray-500']">{{ whenBirthday(b) }}</span>
                    </Link>
                </li>
            </ul>
        </Band>

        <PhotoViewer v-model:current="viewing" :photos="photos" />
    </AppLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import Avatar from '@/Components/Avatar.vue'
import Band from '@/Components/Band.vue'
import ChapterHead from '@/Components/ChapterHead.vue'
import CommentThread from '@/Components/CommentThread.vue'
import JustifiedGrid from '@/Components/JustifiedGrid.vue'
import PhotoMosaic from '@/Components/PhotoMosaic.vue'
import PhotoUploader from '@/Components/PhotoUploader.vue'
import PhotoViewer from '@/Components/PhotoViewer.vue'
import { answerLabel, when } from '@/format.js'

// The event page: the one place for everything about an event. Before, it is
// the invitation; during, the live page; after, the place to relive it.
const props = defineProps({
    event: { type: Object, required: true },
    household: { type: Array, required: true },
    counts: { type: Object, required: true },
    going: { type: Array, default: () => [] },
    maybe: { type: Array, default: () => [] },
    album: { type: Object, required: true },
    moments: { type: Array, default: () => [] },
    latest: { type: Array, default: () => [] },
    clips: { type: Array, default: () => [] },
    comments: { type: Array, default: () => [] },
    tagPeople: { type: Array, default: () => [] },
    canRsvp: { type: Boolean, default: false },
    canManage: { type: Boolean, default: false },
    invitations: { type: Object, default: null },
    guests: { type: Array, default: () => [] },
})

const phase = computed(() => props.event.phase)
const phaseBadge = { before: 'You’re invited', during: 'Happening now', after: 'Look back' }
const isMine = computed(() => props.household.length > 0)
const myStatus = computed(() => props.household[0]?.status)
const answered = computed(() => props.household.some((p) => p.status !== 'pending'))
const editingRsvp = ref(false)
const showRsvpForm = computed(() => props.canRsvp && (!answered.value || editingRsvp.value))

const form = useForm({
    answers: props.household.map((p) => ({ person_id: p.person_id, name: p.name, status: p.status === 'pending' ? 'yes' : p.status })),
    note: '',
})
const setAll = (status) => form.answers.forEach((a) => { a.status = status })
const submit = () => form
    .transform((data) => ({ ...data, answers: data.answers.map(({ person_id, status }) => ({ person_id, status })) }))
    .put(route('events.rsvp', props.event.id), { preserveScroll: true, onSuccess: () => { editingRsvp.value = false } })

const showUpload = ref(false)
const viewing = ref(null)
const onPage = computed(() => [...props.latest, ...props.moments.flatMap((m) => m.photos)])
const total = computed(() => props.album.photos + props.album.clips)
const mediaLine = computed(() => {
    const { photos: p, clips: v } = props.album
    const parts = [p && `${p} photo${p === 1 ? '' : 's'}`, v && `${v} video${v === 1 ? '' : 's'}`].filter(Boolean)
    if (!parts.length) return phase.value === 'after' ? 'Nobody has added photos yet. Were you there? Add yours.' : 'Photos and clips from the day will show up here.'
    return `${parts.join(' and ')} from everyone who was there.`
})

const sendInvites = (resend = false) => router.post(route('events.invitations', props.event.id), { resend }, { preserveScroll: true })
const endTime = computed(() => (props.event.ends_at && !props.event.all_day
    ? new Date(props.event.ends_at).toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' }) : null))
const mapsUrl = computed(() => (props.event.address ? `https://maps.google.com/?q=${encodeURIComponent(props.event.address)}` : null))
</script>

<template>
    <AppLayout :title="event.title" :framed="false">
        <!-- The cover, full width, with the name over it: the invitation's face. -->
        <section class="relative isolate overflow-hidden bg-sage-950 text-white">
            <img v-if="event.cover_url" :src="event.cover_url" alt="" class="absolute inset-0 h-full w-full object-cover" />
            <div class="absolute inset-0 bg-gradient-to-b from-sage-950/30 via-sage-950/50 to-sage-950/85" aria-hidden="true" />
            <div class="page-frame relative py-14 sm:py-20">
                <Link :href="route('calendar')" class="text-sm text-white/70 hover:text-white">← Calendar</Link>
                <p class="mt-6 flex flex-wrap items-center gap-2 text-xs font-semibold uppercase tracking-[0.12em]">
                    <span :class="['rounded-full px-2.5 py-1', phase === 'during' ? 'bg-red-600 text-white' : 'bg-white/15 text-white']">
                        <span v-if="phase === 'during'" class="mr-1 inline-block h-2 w-2 animate-pulse rounded-full bg-white align-middle" />{{ phaseBadge[phase] }}
                    </span>
                    <span v-if="event.is_virtual" class="rounded-full bg-white/15 px-2.5 py-1">Online</span>
                    <span v-if="event.status !== 'published'" class="rounded-full bg-gold-400 px-2.5 py-1 text-gold-950">{{ event.status }}</span>
                </p>
                <h1 class="mt-3 max-w-3xl font-serif text-4xl font-semibold leading-tight [text-shadow:0_2px_24px_rgba(0,0,0,0.35)] sm:text-6xl">{{ event.title }}</h1>
                <p class="mt-4 text-lg text-white/90">{{ when(event.starts_at, event.all_day) }}<span v-if="endTime"> – {{ endTime }}</span></p>
                <p v-if="event.location" class="text-white/80">
                    {{ event.location }}<template v-if="event.address"> · <a :href="mapsUrl" target="_blank" rel="noopener" class="underline decoration-white/40 hover:decoration-white">{{ event.address }}</a></template>
                </p>
                <p class="mt-2 text-sm text-white/70">
                    Hosted by <Link v-if="event.host.person_id" :href="route('people.show', event.host.person_id)" class="font-medium text-white hover:underline">{{ event.host.name }}</Link><span v-else>{{ event.host.name }}</span>
                </p>
                <p v-if="event.honorees.length" class="mt-1 text-sm text-white/70">
                    In honor of <template v-for="(h, i) in event.honorees" :key="h.id"><template v-if="i">{{ i === event.honorees.length - 1 ? ' and ' : ', ' }}</template><Link :href="route('people.show', h.id)" class="font-medium text-white hover:underline">{{ h.name }}</Link></template>
                </p>
                <div class="mt-6 flex flex-wrap gap-3">
                    <a v-if="event.stream_url && phase !== 'after'" href="#live" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-500">● Watch live</a>
                    <Link v-if="phase === 'after'" :href="route('events.album', event.id)" class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-sage-950 hover:bg-white/90">Relive it</Link>
                    <a v-else href="#album" class="rounded-lg bg-white/15 px-4 py-2 text-sm font-medium text-white hover:bg-white/25">Photos &amp; clips</a>
                    <Link v-if="canManage" :href="route('events.edit', event.id)" class="rounded-lg bg-white/15 px-4 py-2 text-sm font-medium text-white hover:bg-white/25">Edit event</Link>
                </div>
            </div>
        </section>

        <div class="page-frame grid gap-8 py-10 lg:grid-cols-[minmax(0,1fr)_340px]">
            <div class="min-w-0 space-y-8">
                <!-- Live: the stream, while it's on. -->
                <section v-if="event.stream_url && phase !== 'after'" id="live" class="scroll-mt-4 overflow-hidden rounded-2xl border border-gray-200 bg-black">
                    <div v-if="event.stream_embed" class="aspect-video">
                        <iframe :src="event.stream_embed" title="Live stream" class="h-full w-full" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen />
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3 bg-gray-900 px-5 py-4 text-white">
                        <p class="text-sm">{{ phase === 'during' ? 'Live now. Join from wherever you are.' : 'The stream link will be live when the event starts.' }}</p>
                        <a :href="event.stream_url" target="_blank" rel="noopener" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold hover:bg-red-500">
                            {{ event.stream_embed ? 'Open in a new tab' : 'Join the stream' }}
                        </a>
                    </div>
                </section>

                <section v-if="event.description" class="rounded-2xl border border-gray-200 bg-white p-6">
                    <h2 class="text-sm font-semibold uppercase tracking-wide text-gray-400">About</h2>
                    <p class="mt-2 whitespace-pre-line text-[15px] leading-relaxed text-gray-800">{{ event.description }}</p>
                </section>

                <!-- The album: the live feed during, the memory after. -->
                <section id="album" class="scroll-mt-4 space-y-5">
                    <ChapterHead :title="phase === 'during' ? 'Live from the event' : 'Photos & clips'" :count="total" :line="mediaLine">
                        <template #aside>
                            <button type="button" class="cursor-pointer rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-sm font-medium text-sage-900 hover:border-sage-200 hover:bg-sage-50"
                                    @click="showUpload = !showUpload">{{ showUpload ? 'Cancel' : '+ Add photos or clips' }}</button>
                            <Link v-if="total" :href="route('events.album', event.id)" class="rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-sm font-medium text-sage-900 hover:border-sage-200 hover:bg-sage-50">Open the album →</Link>
                        </template>
                    </ChapterHead>
                    <PhotoUploader v-if="showUpload" :event-id="event.id" :people="tagPeople" @done="showUpload = false" />

                    <div v-if="clips.length" class="grid gap-3 sm:grid-cols-2">
                        <video v-for="v in clips" :key="v.id" :src="v.src" controls preload="metadata" playsinline class="aspect-video w-full rounded-lg bg-black" />
                    </div>
                    <div v-if="latest.length">
                        <h3 class="mb-2 text-sm font-semibold uppercase tracking-wide text-gray-400">Just in</h3>
                        <PhotoMosaic :photos="latest" @open="viewing = $event" />
                    </div>
                    <!-- Each moment by its highlights, with the rest a tap away. -->
                    <div v-for="m in moments" :key="m.id ?? 'more'" class="pt-2">
                        <div class="mb-3 flex items-end justify-between gap-4">
                            <div v-if="m.title || moments.length > 1" class="min-w-0">
                                <h3 class="font-serif text-2xl font-semibold text-gray-900">{{ m.title || 'More from the day' }}</h3>
                                <p v-if="m.story" class="mt-0.5 font-serif italic text-gray-600">{{ m.story }}</p>
                            </div>
                            <Link v-if="m.count > m.photos.length" :href="`${route('events.album', event.id)}#${m.id ? `chapter-${m.id}` : 'more'}`" class="ml-auto shrink-0 text-sm font-medium text-sage-900 hover:text-sage-700">See all {{ m.count.toLocaleString('en-US') }} →</Link>
                        </div>
                        <JustifiedGrid :photos="m.photos" @open="viewing = $event" />
                    </div>
                    <p v-if="!total" class="rounded-xl border border-dashed border-gray-300 bg-white px-5 py-8 text-center text-sm text-gray-500">{{ mediaLine }}</p>
                    <PhotoViewer v-model:current="viewing" :photos="onPage" />
                </section>

                <section class="rounded-2xl border border-gray-200 bg-white p-6">
                    <h2 class="text-lg font-semibold text-gray-900">{{ phase === 'after' ? 'Memories & messages' : 'Comments' }}</h2>
                    <div class="mt-4">
                        <CommentThread on="event" :id="event.id" :comments="comments" />
                    </div>
                </section>
            </div>

            <aside class="space-y-6">
                <!-- RSVP: one person answers for their household. -->
                <section v-if="isMine && phase !== 'after'" class="rounded-2xl border border-gray-200 bg-white p-5">
                    <h2 class="text-lg font-semibold">Your RSVP</h2>
                    <template v-if="!showRsvpForm">
                        <ul class="mt-3 space-y-1.5 text-sm">
                            <li v-for="p in household" :key="p.person_id" class="flex justify-between">
                                <span>{{ p.name }}</span><span class="font-medium text-sage-900">{{ answerLabel[p.status] }}</span>
                            </li>
                        </ul>
                        <button v-if="canRsvp" type="button" class="mt-3 cursor-pointer text-sm font-medium text-sage-900 hover:underline" @click="editingRsvp = true">Change RSVP</button>
                        <p v-else class="mt-3 text-xs text-gray-500">RSVPs are closed.</p>
                    </template>
                    <form v-else class="mt-3 space-y-3" @submit.prevent="submit">
                        <div v-if="form.answers.length > 1" class="flex gap-2 text-xs">
                            <span class="text-gray-500">Everyone:</span>
                            <button v-for="s in ['yes', 'maybe', 'no']" :key="s" type="button" class="cursor-pointer text-sage-900 hover:underline" @click="setAll(s)">{{ answerLabel[s] }}</button>
                        </div>
                        <div v-for="answer in form.answers" :key="answer.person_id" class="space-y-1">
                            <p class="text-sm font-medium">{{ answer.name }}</p>
                            <div class="grid grid-cols-3 overflow-hidden rounded-lg border border-gray-300 text-xs">
                                <label v-for="s in ['yes', 'maybe', 'no']" :key="s"
                                       :class="['cursor-pointer px-2 py-1.5 text-center', answer.status === s ? 'bg-sage-900 text-white' : 'bg-white text-gray-700 hover:bg-gray-50']">
                                    <input v-model="answer.status" type="radio" :value="s" class="sr-only" />{{ answerLabel[s] }}
                                </label>
                            </div>
                        </div>
                        <input v-model="form.note" type="text" maxlength="255" placeholder="A note for the host (optional)" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" />
                        <button type="submit" :disabled="form.processing" class="w-full cursor-pointer rounded-lg bg-clay-600 px-4 py-2 text-sm font-medium text-white hover:bg-clay-700">Send RSVP</button>
                    </form>
                </section>

                <!-- Who's coming (before/during) or who was there (after). -->
                <section class="rounded-2xl border border-gray-200 bg-white p-5">
                    <h2 class="text-lg font-semibold">{{ phase === 'after' ? 'Who was there' : 'Who’s coming' }}</h2>
                    <p class="mt-1 text-sm text-gray-500">
                        {{ counts.yes }} going<template v-if="counts.maybe"> · {{ counts.maybe }} maybe</template><template v-if="phase !== 'after' && counts.pending"> · {{ counts.pending }} haven’t answered</template>
                    </p>
                    <ul class="mt-4 space-y-2">
                        <li v-for="p in going" :key="p.id">
                            <Link :href="route('people.show', p.id)" class="flex items-center gap-2.5 text-sm hover:text-sage-900">
                                <Avatar :name="p.name" :src="p.avatar" size="h-8 w-8 text-xs" />{{ p.name }}
                            </Link>
                        </li>
                    </ul>
                    <template v-if="maybe.length && phase !== 'after'">
                        <p class="mt-4 text-xs font-semibold uppercase tracking-wide text-gray-400">Maybe</p>
                        <p class="mt-1 text-sm text-gray-600">{{ maybe.map((p) => p.name).join(', ') }}</p>
                    </template>
                </section>

                <!-- Host tools: send the invitations, see every answer. -->
                <section v-if="canManage" class="rounded-2xl border border-sage-200 bg-sage-50/50 p-5">
                    <h2 class="text-lg font-semibold">Host tools</h2>
                    <p class="mt-1 text-sm text-gray-600">{{ invitations.sent }} invited by email · {{ invitations.unsent }} not sent yet</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button v-if="invitations.unsent" type="button" :disabled="event.status !== 'published'" class="cursor-pointer rounded-lg bg-clay-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-clay-700 disabled:opacity-50" @click="sendInvites(false)">Send invitations</button>
                        <button v-if="invitations.sent" type="button" class="cursor-pointer rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm" @click="sendInvites(true)">Resend to all</button>
                    </div>
                    <p v-if="event.status !== 'published'" class="mt-2 text-xs text-gray-500">Publish the event first; guests can’t see drafts.</p>
                    <ul class="mt-4 divide-y divide-sage-100 text-sm">
                        <li v-for="g in guests" :key="g.id" class="py-1.5">
                            <div class="flex justify-between gap-2">
                                <span>{{ g.name }}<span v-if="!g.has_email && !g.invited" class="text-gray-400" title="No email on file"> ✉︎✕</span></span>
                                <span class="text-gray-600">{{ answerLabel[g.status] }}</span>
                            </div>
                            <p v-if="g.answered_by || g.note" class="text-xs text-gray-400">
                                <template v-if="g.answered_by">by {{ g.answered_by }}</template><template v-if="g.answered_by && g.note"> · </template><template v-if="g.note">“{{ g.note }}”</template>
                            </p>
                        </li>
                    </ul>
                </section>
            </aside>
        </div>
    </AppLayout>
</template>

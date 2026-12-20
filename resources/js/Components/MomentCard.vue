<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import Avatar from '@/Components/Avatar.vue'

// One card on a timeline: a moment (lead photos, title, people, place) or a
// past event (its cover and album), both opening their own page.
const props = defineProps({
    item: { type: Object, required: true },
    compact: { type: Boolean, default: false },
})

const href = computed(() => (props.item.type === 'event' ? route('events.show', props.item.id) : route('memories.show', props.item.id)))
const pictures = computed(() => (props.item.covers?.length ? props.item.covers : props.item.cover ? [props.item.cover] : []))
const faces = computed(() => [...(props.item.about || []), ...(props.item.there || [])].slice(0, 5))
const tag = computed(() => (props.item.type === 'event' ? 'Event' : props.item.milestone ? props.item.kind_label : props.item.kind === 'everyday' ? null : props.item.kind_label))
</script>

<template>
    <Link :href="href" class="group block overflow-hidden rounded-xl border border-gray-200 bg-white transition hover:border-blue-300 hover:shadow-sm">
        <div :class="['relative grid gap-0.5 overflow-hidden bg-gradient-to-br from-sand-200 to-sand-400', compact ? 'aspect-[4/3]' : 'aspect-[4/3]', pictures.length > 1 ? 'grid-cols-2' : '']">
            <img v-for="(src, i) in pictures.slice(0, pictures.length > 2 ? 3 : pictures.length)" :key="i" :src="src" alt="" loading="lazy"
                 :class="['h-full w-full object-cover', pictures.length > 2 && i === 0 ? 'row-span-2' : '']" />
            <span v-if="!pictures.length" class="flex items-center justify-center px-4 text-center font-serif text-lg text-sand-800">{{ item.title }}</span>
            <span v-if="tag" :class="['absolute left-2 top-2 rounded-full px-2 py-0.5 text-[11px] font-semibold',
                                      item.type === 'event' ? 'bg-blue-900 text-white' : item.milestone ? 'bg-amber-400 text-amber-950' : 'bg-white/90 text-gray-800']">{{ tag }}</span>
            <span v-if="item.count > 1" class="absolute bottom-2 right-2 rounded-full bg-black/60 px-2 py-0.5 text-[11px] font-medium text-white">{{ item.count }}</span>
        </div>
        <div class="p-3">
            <p class="line-clamp-2 font-semibold leading-snug text-gray-900 group-hover:text-blue-900">{{ item.title }}</p>
            <p class="mt-0.5 text-xs text-gray-500">{{ item.when }}<template v-if="item.place"> · {{ item.place }}</template></p>
            <div v-if="!compact && (faces.length || item.pets?.length)" class="mt-2 flex items-center gap-2">
                <div class="flex -space-x-1.5">
                    <Avatar v-for="p in faces" :key="p.id" :name="p.name" :src="p.avatar" size="h-6 w-6 text-[10px] ring-2 ring-white" />
                </div>
                <span v-if="item.pets?.length" class="truncate text-xs text-gray-500">🐾 {{ item.pets.map((p) => p.name).join(', ') }}</span>
            </div>
        </div>
    </Link>
</template>

<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { plainName } from './model.js'

// One tile on the family chart: a person who links to their own tree, or an
// unnamed dotted slot for a parent nobody has recorded yet (the root's own
// "Parents" among them, which offers `addHref`). Ported from TrojanConnect;
// the chart decides where it sits and whether it is on the lit path.
const props = defineProps({
    kind: { type: String, default: 'person' },
    data: { type: Object, required: true },
    onPath: { type: Boolean, default: false },
    describedBy: { type: String, default: null },
    addHref: { type: String, default: null },
})

const name = computed(() => plainName(props.data.name))
const familyOnly = computed(() => !!props.data.family_only)
const href = computed(() => (familyOnly.value ? props.data.tree_href : props.data.tree_href || props.data.href) || null)
const initial = computed(() => name.value.charAt(0).toUpperCase() || '?')

// "sibling", "sibling-in-law", "You"; a guess asks rather than states.
const relation = computed(() => {
    const label = String(props.data.relation_label || '').trim()
    if (!label) {
        return ''
    }
    const text = label === 'You' ? label : label.toLowerCase()

    return props.data.inferred ? `${text}?` : text
})

const cardClass = computed(() => {
    const base = 'group flex flex-1 flex-col items-center rounded-xl px-1.5 pb-1.5 pt-2 text-center transition focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-900 focus-visible:ring-offset-2'

    if (props.data.is_root) {
        return [base, familyOnly.value ? 'bg-sand-50' : 'bg-white', 'ring-2 ring-blue-900']
    }
    if (familyOnly.value) {
        return [base, 'border bg-sand-50', props.onPath ? 'border-blue-900' : 'border-sand-300', href.value ? 'hover:border-blue-200' : '']
    }
    if (props.data.inferred) {
        return [base, 'border-2 border-dashed', props.onPath ? 'border-blue-900 bg-blue-50' : 'border-blue-300 bg-white hover:border-blue-400']
    }

    return [base, 'border', props.onPath ? 'border-blue-900 bg-blue-50' : 'border-gray-200 bg-white hover:border-blue-200']
})
</script>

<template>
    <div v-if="kind === 'placeholder'"
         :class="['flex flex-1 flex-col items-center rounded-xl border border-dotted bg-white px-1.5 pb-1.5 pt-2 text-center',
                  onPath ? 'border-blue-900/60' : 'border-gray-300']">
        <span aria-hidden="true" class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full border border-dotted border-gray-300 text-gray-300">
            <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="8" r="3.5" />
                <path d="M5 20c0-3.6 3.1-6 7-6s7 2.4 7 6" />
            </svg>
        </span>
        <span class="mt-1 text-[11px] font-medium leading-[14px] text-gray-500">{{ data.label }}</span>
        <span class="text-[11px] leading-[14px] text-gray-400">{{ data.line }}</span>
        <Link v-if="addHref" :href="addHref"
              class="mt-1 text-[11px] font-medium leading-[14px] text-blue-900 hover:underline focus:outline-none focus-visible:underline">Add a parent →</Link>
    </div>

    <component :is="href ? Link : 'div'" v-else :href="href || undefined" :tabindex="href ? undefined : 0" :class="cardClass"
               :aria-current="data.is_root ? 'true' : undefined" :aria-describedby="describedBy || undefined">
        <img v-if="data.face" :src="data.face" alt="" loading="lazy"
             :class="['h-14 w-14 shrink-0 rounded-full object-cover object-top', data.inferred ? 'opacity-90' : 'ring-1 ring-gray-200']" />
        <span v-else aria-hidden="true"
              class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-sand-200 text-lg font-semibold text-sand-800">{{ initial }}</span>
        <span :class="['mt-1 line-clamp-2 text-[13px] font-semibold leading-[14px]',
                       data.is_root || onPath ? 'text-blue-900' : href ? 'text-gray-900 group-hover:text-blue-900' : 'text-gray-900']">{{ name }}</span>
        <span v-if="familyOnly" class="text-[11px] leading-[14px] text-gray-500">Not recorded</span>
        <span v-else-if="data.year_label" class="text-[11px] leading-[14px] text-gray-500">{{ data.year_label }}</span>
        <span v-if="relation" class="text-[10px] leading-3 text-blue-900/70">{{ relation }}</span>
        <span v-if="data.inferred" class="sr-only">A guess, not confirmed.</span>
        <span v-if="data.inferred && data.evidence" class="mt-0.5 line-clamp-2 text-[10px] leading-3 text-blue-900/70">{{ data.evidence }}</span>
        <span v-if="data.deceased" class="mt-0.5 text-[10px] italic leading-3 text-sand-600">In memoriam</span>
    </component>
</template>

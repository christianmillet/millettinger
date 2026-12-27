<script setup>
import { Link } from '@inertiajs/vue3'

// The head of one chapter (from TrojanConnect): the title with its count, a
// line saying what the chapter holds, and the way to the rest. Anything in the `aside` slot (a rail's arrows) sits before
// that link. On the dark sage band the type goes white.
defineProps({
    title: { type: String, required: true },
    count: { type: Number, default: 0 },
    line: { type: String, default: null },
    href: { type: String, default: null },
    dark: { type: Boolean, default: false },
    headingId: { type: String, default: null },
    // What the link says; "See all N →" unless the chapter has its own words.
    cta: { type: String, default: null },
})
</script>

<template>
    <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
        <div class="min-w-0">
            <h2 :id="headingId" :class="['flex items-center gap-2.5 text-2xl font-bold tracking-tight', dark ? 'text-white' : 'text-gray-900']">
                {{ title }}
                <span v-if="count" :class="['rounded-full px-2.5 py-0.5 text-sm font-medium tabular-nums', dark ? 'bg-white/15 text-white' : 'bg-gray-100 text-gray-600']">
                    {{ count.toLocaleString('en-US') }}
                </span>
            </h2>
            <p v-if="line" :class="['mt-1 text-sm', dark ? 'text-white/70' : 'text-gray-500']">{{ line }}</p>
        </div>
        <div class="flex shrink-0 items-center gap-2">
            <slot name="aside" />
            <Link v-if="href" :href="href"
                  :class="['rounded-lg border px-3 py-1.5 text-sm font-medium transition',
                           dark ? 'border-white/30 text-white hover:bg-white/10' : 'border-gray-200 bg-white text-sage-900 hover:border-sage-200 hover:bg-sage-50']">
                {{ cta || `See all${count ? ` ${count.toLocaleString('en-US')}` : ''} →` }}
            </Link>
        </div>
    </div>
</template>

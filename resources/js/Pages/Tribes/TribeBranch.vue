<script setup>
import { Link } from '@inertiajs/vue3'

// One tribe and the tribes inside it, indented underneath.
defineOptions({ name: 'TribeBranch' })
defineProps({ tribe: { type: Object, required: true }, depth: { type: Number, default: 0 } })
</script>

<template>
    <li>
        <Link :href="route('tribes.show', tribe.slug)"
              :class="['flex items-center gap-3 rounded-lg px-3 py-2.5 hover:bg-blue-50', depth === 0 ? 'bg-white ring-1 ring-gray-200' : '']">
            <span :class="['flex shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-sand-300 to-sand-600 font-serif font-semibold text-white', depth === 0 ? 'h-12 w-12 text-lg' : 'h-9 w-9 text-sm']">
                <img v-if="tribe.cover" :src="tribe.cover" alt="" class="h-full w-full rounded-lg object-cover" />
                <template v-else>{{ tribe.name.replace(/^The /, '').charAt(0) }}</template>
            </span>
            <span class="min-w-0 flex-1">
                <span :class="['block truncate text-gray-900', depth === 0 ? 'font-semibold' : 'font-medium']">{{ tribe.name }}</span>
                <span v-if="depth === 0 && tribe.description" class="block truncate text-sm text-gray-500">{{ tribe.description }}</span>
            </span>
            <span v-if="tribe.mine" class="rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-blue-900">Yours</span>
            <span class="text-sm tabular-nums text-gray-500">{{ tribe.count }}</span>
        </Link>
        <ul v-if="tribe.children.length" class="ml-6 mt-1 space-y-1 border-l border-sand-200 pl-3">
            <TribeBranch v-for="c in tribe.children" :key="c.id" :tribe="c" :depth="depth + 1" />
        </ul>
    </li>
</template>

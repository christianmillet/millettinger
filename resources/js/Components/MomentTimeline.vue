<script setup>
import { computed } from 'vue'
import MomentCard from '@/Components/MomentCard.vue'

// A stream of moments and past events, read like a photos app: by year, then
// by month. Rough dates ("about 1987", "1975") sit at the top of their year.
const props = defineProps({
    items: { type: Array, default: () => [] },
    cols: { type: String, default: 'sm:grid-cols-2 lg:grid-cols-4' },
})

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']

const years = computed(() => {
    const out = []
    for (const item of props.items) {
        const year = item.date.slice(0, 4)
        const rough = item.precision === 'year' || item.precision === 'about'
        const month = rough ? 'Sometime that year' : MONTHS[Number(item.date.slice(5, 7)) - 1]
        let y = out.at(-1)
        if (!y || y.year !== year) out.push((y = { year, months: [] }))
        let m = y.months.at(-1)
        if (!m || m.name !== month) y.months.push((m = { name: month, items: [] }))
        m.items.push(item)
    }

    return out
})
</script>

<template>
    <div class="space-y-10">
        <section v-for="y in years" :key="y.year">
            <h2 class="sticky top-0 z-10 -mx-1 bg-inherit px-1 py-1 font-serif text-3xl font-semibold text-gray-900">{{ y.year }}</h2>
            <div v-for="m in y.months" :key="m.name" class="mt-4">
                <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ m.name }}</h3>
                <div :class="['mt-2 grid gap-4', cols]">
                    <MomentCard v-for="item in m.items" :key="`${item.type}-${item.id}`" :item="item" />
                </div>
            </div>
        </section>
    </div>
</template>

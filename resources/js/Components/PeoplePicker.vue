<script setup>
import { computed, ref } from 'vue'

// Pick people (or pets) from a long list: the chosen ones as chips, a search
// box, and the poster's household first so the usual picks are a tap away.
const props = defineProps({
    options: { type: Array, default: () => [] },
    modelValue: { type: Array, default: () => [] },
    placeholder: { type: String, default: 'Search by name' },
    exclude: { type: Array, default: () => [] },
})
const emit = defineEmits(['update:modelValue'])

const q = ref('')
const chosen = computed(() => props.options.filter((o) => props.modelValue.includes(o.id)))
const shown = computed(() => {
    const term = q.value.trim().toLowerCase()
    const pool = props.options.filter((o) => !props.modelValue.includes(o.id) && !props.exclude.includes(o.id))
    const hits = term ? pool.filter((o) => o.name.toLowerCase().includes(term)) : pool.filter((o) => o.mine !== false)

    return hits.slice(0, term ? 30 : 12)
})
const toggle = (id) => emit('update:modelValue', props.modelValue.includes(id) ? props.modelValue.filter((x) => x !== id) : [...props.modelValue, id])
</script>

<template>
    <div class="space-y-2">
        <div v-if="chosen.length" class="flex flex-wrap gap-1.5">
            <button v-for="o in chosen" :key="o.id" type="button" class="cursor-pointer rounded-full border border-blue-900 bg-blue-50 px-2.5 py-0.5 text-xs text-blue-900 hover:bg-blue-100" @click="toggle(o.id)">
                {{ o.name }} ×
            </button>
        </div>
        <input v-model="q" type="search" :placeholder="placeholder" class="w-full rounded-md border border-gray-300 px-2.5 py-1.5 text-sm" />
        <div v-if="shown.length" class="flex flex-wrap gap-1.5">
            <button v-for="o in shown" :key="o.id" type="button" class="cursor-pointer rounded-full border border-gray-200 px-2.5 py-0.5 text-xs text-gray-600 hover:border-blue-300" @click="toggle(o.id)">
                + {{ o.name }}<span v-if="o.household" class="text-gray-400"> · {{ o.household }}</span>
            </button>
        </div>
    </div>
</template>

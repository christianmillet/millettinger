<script setup>
import { ref, watch } from 'vue'
import { api } from '@/api.js'

// While a family link is being filled in: the other links it points to
// ("Bill Millet, as Jeff's parent: he's Chris's parent"), ticked when they
// usually hold, so one save records them all. The model is what's ticked.
const props = defineProps({
    url: { type: [String, null], default: null },
    who: { type: String, required: true },
})
const chosen = defineModel({ type: Array, default: () => [] })
const hints = ref([])

watch(() => props.url, async (url) => {
    hints.value = []
    chosen.value = []
    if (!url) return
    const found = await api('GET', url).catch(() => [])
    // A slower answer for an earlier choice must not replace the current one.
    if (url !== props.url) return
    hints.value = found
    chosen.value = found.filter((h) => h.likely).map(pick)
}, { immediate: true })

const pick = (h) => ({ relative_id: h.id, relation: h.relation })
</script>

<template>
    <fieldset v-if="hints.length" class="rounded-lg border border-gold-200 bg-gold-50 p-4 text-sm">
        <legend class="sr-only">Also add these family links</legend>
        <p class="font-semibold text-gold-950">Add these too? Untick any that aren’t right.</p>
        <label v-for="h in hints" :key="h.id" class="mt-2 flex items-start gap-2">
            <input v-model="chosen" type="checkbox" :value="pick(h)" class="mt-0.5" />
            <span>
                <strong class="font-semibold">{{ h.name }}</strong> as {{ who === 'You' ? 'your' : `${who}’s` }} {{ h.role }}
                <span class="block text-xs text-gray-600">{{ h.because }}{{ h.born ? ` · born ${h.born}` : '' }}</span>
            </span>
        </label>
    </fieldset>
</template>

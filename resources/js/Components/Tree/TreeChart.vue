<script setup>
import { computed, nextTick, onMounted, ref, useId, watch } from 'vue'
import TreeNode from './TreeNode.vue'
import { layoutTree, rowLabel } from './layout.js'
import { buildModel } from './model.js'
import { relationPath, relationSentence } from './path.js'

// The family as a chart: couples joined by a bar, children hanging from it,
// faces on every row. Hovering (or focusing) anyone lights the lines back to
// the person the chart is centred on and says, above the face, how they are
// related. `graph` is `tree.graph`; layout.js decides where everything sits.
const props = defineProps({
    graph: { type: Object, required: true },
})

const MIN_HEIGHT = 320
// Keeps a tooltip from running off either side of the canvas.
const TIP_HALF_WIDTH = 120

const tipId = useId()

const model = computed(() => buildModel(props.graph))
const layout = computed(() => layoutTree(props.graph, { minHeight: MIN_HEIGHT }))
const rootPerson = computed(() => model.value.nodes.get(model.value.root)?.data || null)
// The owner adds parents from their own page ("+ Add family"); the unrecorded
// Parents box points them there.
const addParentHref = computed(() => (rootPerson.value?.relation_label === 'You' && model.value.trunk ? `/people/${model.value.root}` : null))
const rowLabels = computed(() => layout.value.rows
    .map((row) => ({ ...row, label: rowLabel(row.generation, rootPerson.value) }))
    .filter((row) => row.label))

// Tab order follows the rows, top to bottom and left to right.
const tiles = computed(() => [...layout.value.nodes].sort((a, b) => a.y - b.y || a.x - b.x))

const active = ref(null)
const path = computed(() => (active.value === null ? null : relationPath(props.graph, active.value, model.value)))
const litSteps = computed(() => new Set(path.value?.steps || []))
const litNodes = computed(() => new Set(path.value?.nodes || []))
const sentence = computed(() => (active.value === null ? '' : relationSentence(props.graph, active.value, model.value)))

// Lit lines are drawn last, over the shared runs they light.
const lines = computed(() => {
    const all = layout.value.links.map((link, index) => ({
        ...link,
        key: index,
        lit: link.steps.some((step) => litSteps.value.has(step)),
        d: `M${link.from.x} ${link.from.y}L${link.to.x} ${link.to.y}`,
    }))

    return [...all.filter((link) => !link.lit), ...all.filter((link) => link.lit)]
})

const strokeClass = (link) => (link.lit ? 'stroke-blue-900' : link.inferred ? 'stroke-blue-300' : 'stroke-gray-300')
const dashOf = (link) => (link.dotted ? '3 4' : link.inferred ? '6 4' : undefined)

const tip = computed(() => {
    const node = sentence.value ? layout.value.nodes.find((n) => n.id === active.value) : null
    if (!node) {
        return null
    }
    const centre = node.x + node.w / 2
    const top = `${node.y - 6}px`

    if (centre < TIP_HALF_WIDTH) {
        return { top, left: `${node.x}px`, transform: 'translateY(-100%)' }
    }
    if (centre > layout.value.width - TIP_HALF_WIDTH) {
        return { top, right: `${layout.value.width - node.x - node.w}px`, transform: 'translateY(-100%)' }
    }

    return { top, left: `${centre}px`, transform: 'translate(-50%, -100%)' }
})

function enter(node) {
    if (node.kind === 'person') {
        active.value = node.id
    }
}

function leave(node) {
    if (active.value === node.id) {
        active.value = null
    }
}

// Open with the person the chart is about in the middle of the card.
const scroller = ref(null)
function centreOnRoot() {
    const el = scroller.value
    const root = layout.value.nodes.find((node) => node.id === model.value.root)
    if (!el || !root || layout.value.width <= el.clientWidth) {
        return
    }
    el.scrollLeft = Math.max(0, root.x + root.w / 2 - el.clientWidth / 2)
}

onMounted(() => nextTick(centreOnRoot))
watch(() => props.graph, () => {
    active.value = null
    nextTick(centreOnRoot)
})
</script>

<template>
    <div ref="scroller" class="relative overflow-x-auto rounded-2xl border border-gray-200 bg-white">
        <div class="relative mx-auto" :style="{ width: `${layout.width}px`, height: `${layout.height}px` }">
            <svg class="absolute inset-0" :width="layout.width" :height="layout.height" :viewBox="`0 0 ${layout.width} ${layout.height}`"
                 fill="none" aria-hidden="true">
                <path v-for="line in lines" :key="line.key" :d="line.d" :class="strokeClass(line)"
                      :stroke-width="line.lit ? 2 : 1.5" :stroke-dasharray="dashOf(line)"
                      :stroke-linecap="dashOf(line) ? 'butt' : 'square'" />
            </svg>

            <span v-for="row in rowLabels" :key="row.generation" aria-hidden="true" :style="{ top: `${row.y + row.h / 2}px` }"
                  class="pointer-events-none absolute left-2 -translate-y-1/2 whitespace-nowrap text-[11px] uppercase tracking-wide text-gray-400">{{ row.label }}</span>

            <div v-for="node in tiles" :key="String(node.id)" class="absolute flex flex-col"
                 :style="{ left: `${node.x}px`, top: `${node.y}px`, width: `${node.w}px`, minHeight: `${node.h}px` }"
                 @mouseenter="enter(node)" @mouseleave="leave(node)" @focusin="enter(node)" @focusout="leave(node)">
                <TreeNode :kind="node.kind" :data="model.nodes.get(node.id).data"
                          :on-path="active !== null && litNodes.has(node.id)"
                          :described-by="active === node.id && sentence ? tipId : null"
                          :add-href="node.id === model.trunk ? addParentHref : null" />
            </div>

            <div v-if="tip" :id="tipId" role="tooltip" :style="tip"
                 class="pointer-events-none absolute z-10 whitespace-nowrap rounded-md bg-blue-900 px-2 py-1 text-[11px] font-medium text-white shadow-sm">
                {{ sentence }}
            </div>
        </div>
    </div>
</template>

<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'

// The dark overlay a photo opens in. It closes on a click on the backdrop,
// on its Close button and on Escape. While open the page behind holds still
// and focus sits on Close; on close focus goes back to where it was.
const props = defineProps({
    open: { type: Boolean, default: false },
    label: { type: String, default: 'Photo' },
})

const emit = defineEmits(['close'])

const frame = ref(null)
const closeButton = ref(null)

let active = false
let returnFocusTo = null
let previousOverflow = ''

const TEXT_INPUTS = ['text', 'search', 'email', 'url', 'tel', 'number', 'password']

function hasTypedText(element) {
    if (!(element instanceof HTMLElement)) {
        return false
    }
    if (element.isContentEditable) {
        return Boolean(element.textContent.trim())
    }
    const isTextField = element.tagName === 'TEXTAREA'
        || (element.tagName === 'INPUT' && TEXT_INPUTS.includes(element.type))

    return isTextField && Boolean(element.value.trim())
}

function onBackdropClick(event) {
    if (event.target === event.currentTarget || event.target === frame.value) {
        emit('close')
    }
}

/**
 * Escape closes, unless something inside already handled it, or it lands in
 * a field with something typed in it: then it only leaves the field, so a
 * half-written comment isn't lost with the photo.
 */
function onKeydown(event) {
    if (event.key !== 'Escape' || event.defaultPrevented || event.isComposing) {
        return
    }

    event.preventDefault()

    if (hasTypedText(event.target)) {
        event.target.blur()

        return
    }

    emit('close')
}

function activate() {
    if (active) {
        return
    }
    active = true
    returnFocusTo = document.activeElement
    previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    window.addEventListener('keydown', onKeydown)
    nextTick(() => closeButton.value?.focus())
}

function deactivate() {
    if (!active) {
        return
    }
    active = false
    window.removeEventListener('keydown', onKeydown)
    document.body.style.overflow = previousOverflow

    const target = returnFocusTo
    returnFocusTo = null
    if (target instanceof HTMLElement && target.isConnected && target !== document.body) {
        target.focus({ preventScroll: true })
    }
}

watch(() => props.open, (open) => (open ? activate() : deactivate()))
onMounted(() => {
    if (props.open) {
        activate()
    }
})
onBeforeUnmount(deactivate)
</script>

<template>
    <div v-if="open" role="dialog" aria-modal="true" :aria-label="label"
         class="fixed inset-0 z-50 overflow-y-auto bg-black/80 cursor-zoom-out" @click="onBackdropClick">
        <button ref="closeButton" type="button" aria-label="Close" @click="emit('close')"
                class="fixed right-2 top-2 z-10 inline-flex h-11 w-11 cursor-pointer items-center justify-center rounded-full bg-black/40 text-white/90 hover:bg-black/60 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-white sm:right-4 sm:top-4">
            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
            </svg>
        </button>
        <div ref="frame" class="flex min-h-full items-center justify-center p-4">
            <slot />
        </div>
    </div>
</template>

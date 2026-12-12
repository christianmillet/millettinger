<script setup>
import { computed } from 'vue'
import { Head, usePage } from '@inertiajs/vue3'
import CommunityHeader from '@/Components/CommunityHeader.vue'

// The community shell, as in TrojanConnect: the header, a status line when
// something was just saved, and the page. `framed` pages sit inside the
// page frame; band pages (Home, My page) run edge to edge and frame themselves.
defineProps({
    title: { type: String, default: '' },
    framed: { type: Boolean, default: true },
})

const page = usePage()
const status = computed(() => page.props.flash?.status)
</script>

<template>
    <Head :title="title" />
    <div class="min-h-screen bg-gray-50">
        <CommunityHeader />
        <div v-if="status" class="page-frame pt-4">
            <p role="status" class="rounded-lg bg-blue-50 px-4 py-3 text-sm text-blue-900">{{ status }}</p>
        </div>
        <main v-if="framed" class="page-frame py-8">
            <slot />
        </main>
        <main v-else class="pb-10">
            <slot />
        </main>
    </div>
</template>

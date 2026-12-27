<script setup>
import { computed } from 'vue'
import { Head, Link, usePage } from '@inertiajs/vue3'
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
// Signed in from an invitation or a link, but not yet able to come back without one.
const joining = computed(() => page.props.auth.user && !page.props.auth.user.has_password && !page.url.startsWith('/account/password'))
</script>

<template>
    <Head :title="title" />
    <div class="min-h-screen bg-gray-50">
        <CommunityHeader />
        <div v-if="joining" class="border-b border-gold-200 bg-gold-50">
            <p class="page-frame py-2.5 text-sm text-gold-900">
                Choose a password so you can come back anytime, without an email link.
                <Link :href="route('password.edit')" class="ml-1 font-semibold underline">Finish joining</Link>
            </p>
        </div>
        <div v-if="status" class="page-frame pt-4">
            <p role="status" class="rounded-lg bg-sage-50 px-4 py-3 text-sm text-sage-900">{{ status }}</p>
        </div>
        <main v-if="framed" class="page-frame py-8">
            <slot />
        </main>
        <main v-else class="pb-10">
            <slot />
        </main>
    </div>
</template>

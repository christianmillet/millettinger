<script setup>
import { computed } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'

defineProps({ title: { type: String, default: '' } })

const page = usePage()
const user = computed(() => page.props.auth.user)
const status = computed(() => page.props.flash?.status)
</script>

<template>
    <Head :title="title" />
    <div class="min-h-screen">
        <header class="border-b border-sand-200 bg-white">
            <nav class="mx-auto flex max-w-5xl items-center gap-6 px-4 py-3">
                <Link :href="route('calendar')" class="text-lg font-semibold text-blue-900">Millettinger</Link>
                <template v-if="user">
                    <Link :href="route('calendar')" class="text-sm text-gray-700 hover:text-blue-900">Calendar</Link>
                    <Link v-if="user.person_id" :href="route('people.tree', user.person_id)" class="text-sm text-gray-700 hover:text-blue-900">Family tree</Link>
                    <span class="ml-auto text-sm text-gray-500">{{ user.name }}</span>
                    <button type="button" class="text-sm text-gray-500 hover:text-blue-900" @click="router.post(route('logout'))">Sign out</button>
                </template>
            </nav>
        </header>
        <main class="mx-auto max-w-5xl px-4 py-8">
            <p v-if="status" class="mb-6 rounded-lg bg-blue-50 px-4 py-3 text-sm text-blue-900">{{ status }}</p>
            <slot />
        </main>
    </div>
</template>

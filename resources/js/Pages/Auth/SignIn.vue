<script setup>
import { useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'

const form = useForm({ email: '' })
const submit = () => form.post(route('login.send'), { preserveScroll: true })
</script>

<template>
    <AppLayout title="Sign in">
        <div class="mx-auto max-w-sm rounded-2xl border border-sand-200 bg-white p-6">
            <h1 class="text-xl font-semibold">Sign in</h1>
            <p class="mt-1 text-sm text-gray-600">Enter your email and we’ll send you a link. No password needed.</p>
            <form class="mt-5 space-y-3" @submit.prevent="submit">
                <input v-model="form.email" type="email" autocomplete="email" required placeholder="you@example.com"
                       class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:border-blue-900 focus:outline-none" />
                <p v-if="form.errors.email" class="text-sm text-red-700">{{ form.errors.email }}</p>
                <button type="submit" :disabled="form.processing"
                        class="w-full rounded-lg bg-blue-900 px-4 py-2 font-medium text-white disabled:opacity-60">Email me a link</button>
            </form>
        </div>
    </AppLayout>
</template>

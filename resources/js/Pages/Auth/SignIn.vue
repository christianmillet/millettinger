<script setup>
import { ref } from 'vue'
import { useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'

// Members sign in with a password and stay signed in. The emailed link is the
// other way in: the first time, or when the password is forgotten.
const mode = ref('password')
const form = useForm({ email: '', password: '', remember: true })
const link = useForm({ email: '', forgot: false })

const show = (next) => {
    if (next === 'password') form.email = link.email || form.email
    else link.email = form.email || link.email
    form.clearErrors()
    link.clearErrors()
    mode.value = next
}
const signIn = () => form.post(route('login.store'), { preserveScroll: true, onError: () => form.reset('password') })
const sendLink = () => link
    .transform((data) => ({ ...data, forgot: mode.value === 'forgot' }))
    .post(route('login.send'), { preserveScroll: true })

const field = 'mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 focus:border-sage-900 focus:outline-none'
const main = 'w-full cursor-pointer rounded-lg bg-clay-600 px-4 py-2 font-medium text-white hover:bg-clay-700 disabled:opacity-60'
const quiet = 'cursor-pointer text-sm font-medium text-sage-900 hover:underline'
</script>

<template>
    <AppLayout title="Sign in">
        <img src="/images/frambly-logo.svg" alt="Frambly" width="220" height="205" class="mx-auto mb-8 mt-4 w-55" />
        <div class="mx-auto max-w-sm rounded-2xl border border-sand-200 bg-white p-6">
            <template v-if="mode === 'password'">
                <h1 class="text-xl font-semibold">Sign in</h1>
                <form class="mt-5 space-y-4" @submit.prevent="signIn">
                    <label class="block text-sm">Email
                        <input v-model="form.email" type="email" name="email" autocomplete="username" required :class="field" />
                    </label>
                    <p v-if="form.errors.email" class="text-sm text-red-700">{{ form.errors.email }}</p>
                    <label class="block text-sm">Password
                        <input v-model="form.password" type="password" name="password" autocomplete="current-password" required :class="field" />
                    </label>
                    <p v-if="form.errors.password" class="text-sm text-red-700">{{ form.errors.password }}</p>
                    <div class="flex items-center justify-between gap-3">
                        <label class="flex items-center gap-2 text-sm"><input v-model="form.remember" type="checkbox" /> Keep me signed in</label>
                        <button type="button" :class="quiet" @click="show('forgot')">Forgot password?</button>
                    </div>
                    <button type="submit" :disabled="form.processing" :class="main">Sign in</button>
                </form>
                <p class="mt-5 border-t border-gray-100 pt-4 text-sm text-gray-600">
                    First time here, or no password yet?
                    <button type="button" :class="quiet" @click="show('link')">Email me a link</button>
                </p>
            </template>

            <template v-else>
                <h1 class="text-xl font-semibold">{{ mode === 'forgot' ? 'Forgot your password?' : 'Get a link by email' }}</h1>
                <p class="mt-1 text-sm text-gray-600">
                    {{ mode === 'forgot' ? 'We’ll email you a link to choose a new one.' : 'We’ll email you a link that signs you in. Then you can choose a password for next time.' }}
                </p>
                <form class="mt-5 space-y-4" @submit.prevent="sendLink">
                    <label class="block text-sm">Email
                        <input v-model="link.email" type="email" name="email" autocomplete="email" required :class="field" />
                    </label>
                    <p v-if="link.errors.email" class="text-sm text-red-700">{{ link.errors.email }}</p>
                    <button type="submit" :disabled="link.processing" :class="main">Email me a link</button>
                </form>
                <button type="button" :class="[quiet, 'mt-4']" @click="show('password')">← Back to sign in</button>
            </template>
        </div>
    </AppLayout>
</template>

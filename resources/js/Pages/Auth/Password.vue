<script setup>
import { ref } from 'vue'
import { Link, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'

// Choosing a password: the last step of joining, and where it is changed later.
const props = defineProps({
    email: { type: String, required: true },
    joining: { type: Boolean, default: false },
    needsCurrent: { type: Boolean, default: false },
    next: { type: String, required: true },
})

const visible = ref(false)
const form = useForm({ current_password: '', password: '' })
const save = () => form.put(route('password.update'), { preserveScroll: true, onError: () => form.reset('current_password') })
const forgot = useForm({ email: props.email, forgot: true })
const sendLink = () => forgot.post(route('login.send'), { preserveScroll: true })

const field = 'mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 focus:border-sage-900 focus:outline-none'
</script>

<template>
    <AppLayout :title="joining ? 'Choose a password' : 'Change password'">
        <div class="mx-auto mt-4 max-w-sm rounded-2xl border border-sand-200 bg-white p-6">
            <h1 class="text-xl font-semibold">{{ joining ? 'Choose a password' : 'Change your password' }}</h1>
            <p class="mt-1 text-sm text-gray-600">
                {{ joining ? 'That’s all it takes to join. You’ll stay signed in on this device, with no more email links.' : 'Your other devices will need to sign in again.' }}
            </p>
            <form class="mt-5 space-y-4" @submit.prevent="save">
                <!-- Tells the browser's password manager which account this is for. -->
                <label class="block text-sm">Email
                    <input :value="email" type="email" name="email" autocomplete="username" readonly :class="[field, 'bg-gray-50 text-gray-600']" />
                </label>
                <template v-if="needsCurrent">
                    <label class="block text-sm">Current password
                        <input v-model="form.current_password" type="password" autocomplete="current-password" required :class="field" />
                    </label>
                    <p v-if="form.errors.current_password" class="text-sm text-red-700">{{ form.errors.current_password }}</p>
                    <button type="button" :disabled="forgot.processing" class="cursor-pointer text-sm font-medium text-sage-900 hover:underline" @click="sendLink">Forgot it? Email me a link</button>
                </template>
                <label class="block text-sm">{{ joining ? 'Password' : 'New password' }}
                    <input v-model="form.password" :type="visible ? 'text' : 'password'" autocomplete="new-password" minlength="8" required :class="field" />
                </label>
                <p v-if="form.errors.password" class="text-sm text-red-700">{{ form.errors.password }}</p>
                <div class="flex items-center justify-between gap-3 text-sm">
                    <span class="text-gray-500">At least 8 characters</span>
                    <label class="flex items-center gap-2"><input v-model="visible" type="checkbox" /> Show it</label>
                </div>
                <button type="submit" :disabled="form.processing"
                        class="w-full cursor-pointer rounded-lg bg-clay-600 px-4 py-2 font-medium text-white hover:bg-clay-700 disabled:opacity-60">{{ joining ? 'Join' : 'Save password' }}</button>
            </form>
            <Link v-if="joining" :href="next" class="mt-4 block text-center text-sm text-gray-500 hover:underline">Not now</Link>
        </div>
    </AppLayout>
</template>

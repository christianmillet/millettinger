<script setup>
import { Link, router, useForm } from '@inertiajs/vue3'
import Avatar from '@/Components/Avatar.vue'

// Comments under an event or a photo, oldest first, with a box to add one.
const props = defineProps({
    on: { type: String, required: true },
    id: { type: Number, required: true },
    comments: { type: Array, default: () => [] },
    dark: { type: Boolean, default: false },
})

const form = useForm({ on: props.on, id: props.id, body: '' })
const post = () => form.post(route('comments.store'), { preserveScroll: true, onSuccess: () => form.reset('body') })
const remove = (c) => router.delete(route('comments.destroy', c.id), { preserveScroll: true })
const ago = (iso) => new Date(iso).toLocaleDateString(undefined, { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' })
</script>

<template>
    <div class="space-y-4">
        <p v-if="!comments.length" :class="['text-sm', dark ? 'text-white/60' : 'text-gray-500']">No comments yet. Say something nice.</p>
        <div v-for="c in comments" :key="c.id" class="flex gap-3">
            <Avatar :name="c.author" size="h-9 w-9 text-sm" />
            <div class="min-w-0 flex-1">
                <p class="text-sm">
                    <Link v-if="c.author_person_id" :href="route('people.show', c.author_person_id)" :class="['font-semibold', dark ? 'text-white' : 'text-gray-900 hover:text-blue-900']">{{ c.author }}</Link>
                    <span v-else class="font-semibold">{{ c.author }}</span>
                    <span :class="['ml-2 text-xs', dark ? 'text-white/50' : 'text-gray-400']">{{ ago(c.at) }}</span>
                    <button v-if="c.can_delete" type="button" class="ml-2 cursor-pointer text-xs text-gray-400 hover:text-red-600" @click="remove(c)">Delete</button>
                </p>
                <p :class="['mt-0.5 whitespace-pre-line text-sm', dark ? 'text-white/90' : 'text-gray-700']">{{ c.body }}</p>
            </div>
        </div>
        <form class="flex gap-2" @submit.prevent="post">
            <textarea v-model="form.body" rows="1" placeholder="Add a comment…" maxlength="2000"
                      class="min-h-10 flex-1 rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm text-gray-900" />
            <button type="submit" :disabled="form.processing || !form.body.trim()"
                    class="cursor-pointer self-end rounded-lg bg-blue-900 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800 disabled:opacity-50">Post</button>
        </form>
        <p v-if="form.errors.body" class="text-xs text-red-600">{{ form.errors.body }}</p>
    </div>
</template>

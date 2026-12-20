<script setup>
import { computed, ref, watch } from 'vue'
import { Link } from '@inertiajs/vue3'
import Avatar from '@/Components/Avatar.vue'
import { api } from '@/api.js'

// A conversation in the album, on a photo or a chapter: newest last, with
// replies one level deep. It saves without leaving the page, so the photo
// stays on screen while people talk about it.
const props = defineProps({
    on: { type: String, required: true },
    id: { type: Number, required: true },
    comments: { type: Array, default: () => [] },
    dark: { type: Boolean, default: false },
    placeholder: { type: String, default: 'Add a comment…' },
})
const emit = defineEmits(['changed'])

const list = ref(props.comments)
watch(() => props.comments, (c) => { list.value = c })
const total = computed(() => list.value.reduce((n, c) => n + 1 + (c.replies?.length || 0), 0))

const body = ref('')
const replyTo = ref(null)
const replyBody = ref('')
const busy = ref(false)
const error = ref('')

async function send(text, parentId = null) {
    if (!text.trim() || busy.value) return false
    busy.value = true
    error.value = ''
    try {
        const data = await api('POST', route('comments.store'), { on: props.on, id: props.id, body: text, parent_id: parentId })
        list.value = data.comments
        emit('changed', total.value)
        return true
    } catch {
        error.value = 'That didn’t send. Try again.'
        return false
    } finally {
        busy.value = false
    }
}
const post = async () => { if (await send(body.value)) body.value = '' }
const reply = async (c) => { if (await send(replyBody.value, c.id)) { replyBody.value = ''; replyTo.value = null } }
const remove = async (c) => {
    const data = await api('DELETE', route('comments.destroy', c.id))
    list.value = data.comments
    emit('changed', total.value)
}
const ago = (iso) => new Date(iso).toLocaleDateString(undefined, { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' })
const muted = computed(() => (props.dark ? 'text-white/50' : 'text-gray-400'))
const field = computed(() => (props.dark
    ? 'border-white/15 bg-white/10 text-white placeholder:text-white/40'
    : 'border-gray-200 bg-white text-gray-900'))
</script>

<template>
    <div class="space-y-4">
        <div v-for="c in list" :key="c.id" class="space-y-3">
            <div class="flex gap-2.5">
                <Avatar :name="c.author" :src="c.author_avatar" size="h-8 w-8 text-xs" />
                <div class="min-w-0 flex-1">
                    <p class="text-sm">
                        <Link v-if="c.author_person_id" :href="route('people.show', c.author_person_id)" :class="['font-semibold hover:underline', dark ? 'text-white' : 'text-gray-900']">{{ c.author }}</Link>
                        <span v-else class="font-semibold">{{ c.author }}</span>
                        <span :class="['ml-2 text-xs', muted]">{{ ago(c.at) }}</span>
                    </p>
                    <p :class="['mt-0.5 whitespace-pre-line text-sm', dark ? 'text-white/90' : 'text-gray-700']">{{ c.body }}</p>
                    <p class="mt-1 flex gap-3 text-xs">
                        <button type="button" :class="['cursor-pointer font-medium hover:underline', muted]" @click="replyTo = replyTo === c.id ? null : c.id">Reply</button>
                        <button v-if="c.can_delete" type="button" :class="['cursor-pointer hover:text-red-500', muted]" @click="remove(c)">Delete</button>
                    </p>
                </div>
            </div>
            <div v-if="c.replies?.length || replyTo === c.id" :class="['ml-10 space-y-3 border-l pl-3', dark ? 'border-white/15' : 'border-gray-200']">
                <div v-for="r in c.replies" :key="r.id" class="flex gap-2.5">
                    <Avatar :name="r.author" :src="r.author_avatar" size="h-6 w-6 text-[10px]" />
                    <div class="min-w-0 flex-1">
                        <p class="text-sm">
                            <span :class="['font-semibold', dark ? 'text-white' : 'text-gray-900']">{{ r.author }}</span>
                            <span :class="['ml-2 text-xs', muted]">{{ ago(r.at) }}</span>
                            <button v-if="r.can_delete" type="button" :class="['ml-2 cursor-pointer text-xs hover:text-red-500', muted]" @click="remove(r)">Delete</button>
                        </p>
                        <p :class="['mt-0.5 whitespace-pre-line text-sm', dark ? 'text-white/90' : 'text-gray-700']">{{ r.body }}</p>
                    </div>
                </div>
                <form v-if="replyTo === c.id" class="flex gap-2" @submit.prevent="reply(c)">
                    <input v-model="replyBody" type="text" maxlength="2000" :placeholder="`Reply to ${c.author.split(' ')[0]}…`" :class="['min-w-0 flex-1 rounded-lg border px-3 py-1.5 text-sm', field]" />
                    <button type="submit" :disabled="busy || !replyBody.trim()" class="cursor-pointer rounded-lg bg-blue-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-blue-800 disabled:opacity-50">Reply</button>
                </form>
            </div>
        </div>
        <form class="flex gap-2" @submit.prevent="post">
            <textarea v-model="body" rows="1" :placeholder="placeholder" maxlength="2000"
                      :class="['min-h-10 min-w-0 flex-1 resize-none rounded-lg border px-3 py-2 text-sm', field]"
                      @keydown.enter.exact.prevent="post" />
            <button type="submit" :disabled="busy || !body.trim()"
                    class="cursor-pointer self-end rounded-lg bg-blue-900 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800 disabled:opacity-50">Post</button>
        </form>
        <p v-if="error" class="text-xs text-red-500">{{ error }}</p>
    </div>
</template>

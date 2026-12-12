<script setup>
import { computed, ref, watch } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import Avatar from '@/Components/Avatar.vue'

// The Family section, in place of TrojanConnect's Social and People pages:
// find anyone, see the households and who lives where, and step into the
// tribes and the tree.
const props = defineProps({
    households: { type: Array, default: () => [] },
    people: { type: Array, default: () => [] },
    tribes: { type: Array, default: () => [] },
    q: { type: String, default: '' },
    me: { type: [Number, null], default: null },
    canAdd: { type: Boolean, default: false },
})

const search = ref(props.q)
let timer
watch(search, (value) => {
    clearTimeout(timer)
    timer = setTimeout(() => router.get(route('family'), value ? { q: value } : {}, { preserveState: true, preserveScroll: true, replace: true, only: ['people', 'q'] }), 250)
})

const topTribes = computed(() => props.tribes.filter((t) => !t.parent_id))
const living = computed(() => props.people.filter((p) => !p.deceased))
</script>

<template>
    <AppLayout title="Family">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-3xl font-bold tracking-tight text-gray-900">Family</h1>
                <p class="mt-1 text-gray-500">{{ people.length }} people across {{ households.length }} households, and the tribes that hold them.</p>
            </div>
            <div class="flex gap-2">
                <Link v-if="canAdd" :href="route('people.add')" class="rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm font-medium text-blue-900 hover:border-blue-200">Add people</Link>
                <Link v-if="me" :href="route('people.tree', me)" class="rounded-lg bg-blue-900 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800">My family tree</Link>
            </div>
        </div>

        <input v-model="search" type="search" placeholder="Find someone by name, nickname or maiden name"
               class="mt-6 w-full rounded-xl border-gray-300 px-4 py-3 text-base shadow-sm" />

        <!-- Search results / everyone -->
        <section class="mt-6">
            <div class="grid grid-cols-3 gap-5 sm:grid-cols-6 lg:grid-cols-10">
                <Link v-for="p in (search ? people : living)" :key="p.id" :href="route('people.show', p.id)" class="group flex flex-col items-center text-center">
                    <Avatar :name="p.name" :src="p.avatar" size="h-14 w-14 text-lg" />
                    <span class="mt-1.5 line-clamp-2 text-xs font-medium text-gray-900 group-hover:text-blue-900">{{ p.name }}</span>
                    <span v-if="p.deceased" class="text-[11px] text-gray-400">Remembered</span>
                </Link>
            </div>
            <p v-if="search && !people.length" class="text-sm text-gray-500">Nobody by that name yet.</p>
        </section>

        <!-- Tribes -->
        <section v-if="tribes.length && !search" class="mt-12">
            <div class="flex items-end justify-between">
                <h2 class="text-2xl font-bold tracking-tight text-gray-900">Tribes</h2>
                <Link :href="route('tribes')" class="text-sm font-medium text-blue-900 hover:text-blue-700">All tribes →</Link>
            </div>
            <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <Link v-for="t in topTribes" :key="t.id" :href="route('tribes.show', t.slug)" class="rounded-xl border border-gray-200 bg-white p-4 hover:border-blue-300">
                    <p class="font-semibold text-gray-900">{{ t.name }}</p>
                    <p class="text-sm text-gray-500">{{ t.count }} people · {{ tribes.filter((c) => c.parent_id === t.id).length }} inside</p>
                </Link>
            </div>
        </section>

        <!-- Households -->
        <section v-if="!search" class="mt-12">
            <h2 class="text-2xl font-bold tracking-tight text-gray-900">Households</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="h in households" :key="h.id" class="rounded-xl border border-gray-200 bg-white p-4">
                    <p class="font-semibold text-gray-900">{{ h.name }}</p>
                    <p v-if="h.place" class="text-sm text-gray-500">{{ h.place }}</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <Link v-for="m in h.members" :key="m.id" :href="route('people.show', m.id)"
                              class="flex items-center gap-2 rounded-full border border-gray-200 py-1 pl-1 pr-3 text-sm hover:border-blue-200">
                            <Avatar :name="m.name" :src="m.avatar" size="h-7 w-7 text-xs" />{{ m.name }}
                        </Link>
                    </div>
                </div>
            </div>
        </section>
    </AppLayout>
</template>

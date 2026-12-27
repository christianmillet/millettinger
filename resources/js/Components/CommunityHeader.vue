<script setup>
import { computed, ref } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import Dropdown from '@/Components/Dropdown.vue'
import DropdownLink from '@/Components/DropdownLink.vue'

// TrojanConnect's community header, for the family: the mark, the sections
// in a row (Calendar · Family · Tribes · Memories), My page in plain sight, and the
// account menu. On a phone the sections fold under a menu button.
const page = usePage()
const user = computed(() => page.props.auth.user)
const open = ref(false)
const starts = (...prefixes) => prefixes.some((p) => page.url.startsWith(p))

const sections = computed(() => [
    { name: 'Calendar', href: route('calendar'), active: starts('/calendar', '/events') },
    { name: 'Family', href: route('family'), active: starts('/family') || (starts('/people') && !onMyPage.value) },
    { name: 'Tribes', href: route('tribes'), active: starts('/tribes') },
    { name: 'Memories', href: route('memories'), active: starts('/memories', '/photos', '/pets') },
])
const myPage = computed(() => (user.value?.person_id ? route('people.show', user.value.person_id) : null))
const onMyPage = computed(() => !!user.value?.person_id && starts(`/people/${user.value.person_id}`))
const initial = computed(() => (user.value?.name || '?').charAt(0).toUpperCase())

const navClass = (active) => ['text-sm', active ? 'font-medium text-sage-900' : 'text-gray-500 hover:text-sage-900']
const stackedClass = (active) => [
    'block border-l-4 py-2.5 pl-3 pr-4 text-base',
    active ? 'border-sage-900 bg-sage-50 font-medium text-sage-900' : 'border-transparent text-gray-600 hover:bg-gray-50 hover:text-sage-900',
]
</script>

<template>
    <header class="border-b border-gray-200 bg-white">
        <div class="page-frame flex items-center gap-4 py-3">
            <Link :href="route('home')" class="flex shrink-0 items-center gap-2">
                <img src="/images/frambly-mark.svg" alt="Frambly" width="57" height="40" class="h-10 w-auto" />
                <img src="/images/frambly-wordmark.svg" alt="" width="128" height="22" class="mt-1 hidden h-[22px] w-auto sm:block" />
            </Link>

            <nav v-if="user" class="ml-auto flex items-center gap-5">
                <Link v-for="s in sections" :key="s.name" :href="s.href" :class="[...navClass(s.active), 'hidden md:inline']">{{ s.name }}</Link>
                <Link v-if="myPage" :href="myPage" :class="[...navClass(onMyPage), 'hidden md:inline']">My page</Link>
                <Link v-if="user.can_host" :href="route('events.create')"
                      class="hidden rounded-lg bg-clay-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-clay-700 md:inline">New event</Link>

                <Link v-if="user.to_review" :href="route('review')" title="Photos the image filter is holding for a host"
                      class="rounded-full bg-gold-100 px-2.5 py-1 text-xs font-semibold text-gold-900 hover:bg-gold-200">{{ user.to_review }} to review</Link>

                <span class="hidden h-4 w-px bg-gray-200 md:block" aria-hidden="true" />

                <Dropdown align="right" width="48">
                    <template #trigger>
                        <button type="button" aria-label="Account menu"
                                class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-full bg-sand-200 text-sm font-semibold text-sand-800 hover:ring-2 hover:ring-sage-200">
                            {{ initial }}
                        </button>
                    </template>
                    <template #content>
                        <div class="border-b border-gray-100 px-4 py-2 text-xs text-gray-500">{{ user.name }}</div>
                        <DropdownLink v-if="myPage" :href="myPage">My page</DropdownLink>
                        <DropdownLink v-if="user.person_id" :href="route('people.edit', user.person_id)">Edit my page</DropdownLink>
                        <DropdownLink v-if="user.person_id" :href="route('people.tree', user.person_id)">My family tree</DropdownLink>
                        <DropdownLink v-if="user.can_host" :href="route('events.create')">New event</DropdownLink>
                        <DropdownLink v-if="user.can_host" :href="route('people.add')">Add people</DropdownLink>
                        <DropdownLink v-if="user.can_host" :href="route('review')">Photos to review<template v-if="user.to_review"> ({{ user.to_review }})</template></DropdownLink>
                        <div class="border-t border-gray-100" />
                        <DropdownLink :href="route('password.edit')">{{ user.has_password ? 'Change password' : 'Choose a password' }}</DropdownLink>
                        <button type="button" class="block w-full cursor-pointer px-4 py-2 text-start text-sm text-gray-700 hover:bg-gray-100"
                                @click="router.post(route('logout'))">Sign out</button>
                    </template>
                </Dropdown>

                <button type="button" class="-mr-2 inline-flex cursor-pointer items-center justify-center rounded-md p-2 text-gray-500 hover:bg-gray-100 md:hidden"
                        :aria-expanded="open" aria-label="Menu" @click="open = !open">
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                        <path v-if="open" stroke-linecap="round" d="M6 18 18 6M6 6l12 12" />
                        <path v-else stroke-linecap="round" d="M3.75 6.75h16.5M3.75 12h16.5M3.75 17.25h16.5" />
                    </svg>
                </button>
            </nav>
        </div>

        <div v-if="user && open" class="border-t border-gray-100 md:hidden">
            <div class="page-frame flex flex-col py-2">
                <Link v-if="myPage" :href="myPage" :class="stackedClass(onMyPage)">My page</Link>
                <Link v-for="s in sections" :key="s.name" :href="s.href" :class="stackedClass(s.active)">{{ s.name }}</Link>
                <Link v-if="user.can_host" :href="route('events.create')" :class="stackedClass(false)">New event</Link>
            </div>
        </div>
    </header>
</template>

<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Button from 'primevue/button';
import OverlayBadge from 'primevue/overlaybadge';
import Toast from 'primevue/toast';
import { useToast } from 'primevue/usetoast';
import { computed, onMounted, ref, watch } from 'vue';

import AppLogo from '@/Components/AppLogo.vue';
import { useTheme } from '@/composables/useTheme';
import { onAlert } from '@/lib/realtime';

defineProps<{ title: string }>();

const page = usePage();
const toast = useToast();
const { mode: themeMode, toggle: toggleTheme } = useTheme();

// Menu lateral recolhível (desktop): fechado mostra só os ícones; a escolha fica no navegador.
const SIDEBAR_KEY = 'sidebar-collapsed';
const collapsed = ref(readCollapsed());

function readCollapsed(): boolean {
    try {
        return localStorage.getItem(SIDEBAR_KEY) === '1';
    } catch {
        return false;
    }
}

function toggleSidebar(): void {
    collapsed.value = !collapsed.value;
    try {
        localStorage.setItem(SIDEBAR_KEY, collapsed.value ? '1' : '0');
    } catch {
        // armazenamento indisponível — vale só nesta página
    }
}

const user = computed(() => page.props.auth.user);

interface NavItem {
    label: string;
    icon: string;
    route: string;
    match: string;
    adminOnly?: boolean;
    /** Aparece na barra inferior do celular (itens de admin ficam só na lateral e em Conta). */
    mobile?: boolean;
}

// Itens que ainda não existem (concursos, calendário...) entram nas próximas fases.
const nav: NavItem[] = [
    { label: 'Início', icon: 'pi pi-home', route: 'dashboard', match: 'dashboard', mobile: true },
    { label: 'Concursos', icon: 'pi pi-briefcase', route: 'concursos.index', match: 'concursos.*', mobile: true },
    {
        label: 'Filtros',
        icon: 'pi pi-sliders-h',
        route: 'filter-profiles.index',
        match: 'filter-profiles.*',
        mobile: true,
    },
    { label: 'Calendário', icon: 'pi pi-calendar', route: 'calendar.index', match: 'calendar.*', mobile: true },
    { label: 'Alertas', icon: 'pi pi-bell', route: 'notifications.index', match: 'notifications.*' },
    { label: 'Fontes', icon: 'pi pi-server', route: 'admin.sources.index', match: 'admin.sources.*', adminOnly: true },
    { label: 'Critérios', icon: 'pi pi-cog', route: 'admin.criteria.edit', match: 'admin.criteria.*', adminOnly: true },
    {
        label: 'Revisão',
        icon: 'pi pi-check-square',
        route: 'admin.review.index',
        match: 'admin.review.*',
        adminOnly: true,
    },
    {
        label: 'Duplicados',
        icon: 'pi pi-clone',
        route: 'admin.duplicates.index',
        match: 'admin.duplicates.*',
        adminOnly: true,
    },
    { label: 'Conta', icon: 'pi pi-user', route: 'settings.security', match: 'settings.*', mobile: true },
];

const visibleNav = computed(() => nav.filter((item) => !item.adminOnly || user.value?.is_admin));
const mobileNav = computed(() => visibleNav.value.filter((item) => item.mobile));

function isActive(item: NavItem): boolean {
    return route().current(item.match);
}

onMounted(() => {
    const id = user.value?.id;
    if (!id) return;
    onAlert(id, (alert) => {
        toast.add({
            severity: alert.prioritario ? 'success' : 'info',
            summary: alert.title,
            detail: alert.body,
            life: 8000,
        });
        router.reload({ only: ['unreadNotifications'] });
    });
});

function logout(): void {
    router.post('/logout');
}

watch(
    () => page.props.flash,
    (flash) => {
        if (flash.success) toast.add({ severity: 'success', summary: flash.success, life: 4000 });
        if (flash.error) toast.add({ severity: 'error', summary: flash.error, life: 6000 });
    },
    { deep: true, immediate: true },
);
</script>

<template>
    <Head :title="title" />
    <Toast position="top-center" />

    <div class="flex min-h-dvh">
        <!-- Sidebar (desktop), recolhível -->
        <aside
            class="sticky top-0 hidden h-dvh shrink-0 flex-col border-r border-surface-200 bg-surface-0 py-4 transition-[width] duration-200 md:flex dark:border-surface-800 dark:bg-surface-900"
            :class="collapsed ? 'w-[4.5rem] px-3' : 'w-64 px-4'"
        >
            <Link
                :href="route('dashboard')"
                class="mb-6 flex items-center gap-3"
                :class="collapsed ? 'justify-center' : 'px-1'"
                :aria-label="page.props.appName"
            >
                <AppLogo />
                <span v-if="!collapsed" class="truncate font-display text-lg font-semibold">
                    {{ page.props.appName }}
                </span>
            </Link>
            <nav class="flex flex-1 flex-col gap-1">
                <Link
                    v-for="item in visibleNav"
                    :key="item.route"
                    v-tooltip.right="collapsed ? item.label : undefined"
                    :href="route(item.route)"
                    :aria-label="collapsed ? item.label : undefined"
                    class="relative flex items-center gap-3 rounded-xl py-2.5 text-sm transition-colors"
                    :class="[
                        collapsed ? 'justify-center px-0' : 'px-3',
                        isActive(item)
                            ? 'bg-primary/12 font-semibold text-primary before:absolute before:inset-y-2 before:left-0 before:w-1 before:rounded-full before:bg-primary'
                            : 'text-surface-600 hover:bg-surface-100 hover:text-surface-900 dark:text-surface-300 dark:hover:bg-surface-800 dark:hover:text-surface-0',
                    ]"
                >
                    <i :class="item.icon" class="text-base" />
                    <span v-if="!collapsed">{{ item.label }}</span>
                </Link>
            </nav>
            <div class="border-t border-surface-200 pt-3 text-sm dark:border-surface-800">
                <template v-if="!collapsed">
                    <p class="truncate px-2 font-semibold">{{ user?.name }}</p>
                    <p class="truncate px-2 text-xs text-surface-500">{{ user?.email }}</p>
                </template>
                <Button
                    v-tooltip.right="collapsed ? 'Sair' : undefined"
                    :label="collapsed ? undefined : 'Sair'"
                    icon="pi pi-sign-out"
                    text
                    size="small"
                    aria-label="Sair"
                    class="mt-2 w-full"
                    :class="collapsed ? '!justify-center' : '!justify-start'"
                    @click="logout"
                />
            </div>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <!-- Top bar -->
            <header
                class="safe-top sticky top-0 z-20 border-b border-surface-200 bg-surface-0/85 backdrop-blur dark:border-surface-800 dark:bg-surface-950/80"
            >
                <div class="flex h-14 items-center gap-2 px-4">
                    <Button
                        :icon="collapsed ? 'pi pi-bars' : 'pi pi-align-left'"
                        text
                        rounded
                        severity="secondary"
                        class="hidden md:inline-flex"
                        :aria-label="collapsed ? 'Abrir menu' : 'Fechar menu'"
                        :aria-expanded="!collapsed"
                        @click="toggleSidebar"
                    />
                    <span class="md:hidden"><AppLogo /></span>
                    <h1 class="flex-1 truncate text-base font-semibold">{{ title }}</h1>
                    <slot name="actions" />
                    <Button
                        :icon="themeMode === 'dark' ? 'pi pi-sun' : 'pi pi-moon'"
                        text
                        rounded
                        severity="secondary"
                        :aria-label="themeMode === 'dark' ? 'Usar tema claro' : 'Usar tema escuro'"
                        @click="toggleTheme"
                    />
                    <Link :href="route('notifications.index')" aria-label="Notificações">
                        <OverlayBadge
                            v-if="page.props.unreadNotifications > 0"
                            :value="page.props.unreadNotifications > 99 ? '99+' : page.props.unreadNotifications"
                            severity="danger"
                            size="small"
                        >
                            <Button as="span" icon="pi pi-bell" text rounded severity="secondary" />
                        </OverlayBadge>
                        <Button v-else as="span" icon="pi pi-bell" text rounded severity="secondary" />
                    </Link>
                </div>
            </header>

            <main class="flex-1 px-4 pt-4 pb-24 md:px-8 md:pb-8">
                <slot />
            </main>
        </div>
    </div>

    <!-- Bottom nav (mobile / PWA) -->
    <nav
        class="safe-bottom fixed inset-x-0 bottom-0 z-20 border-t border-surface-200 bg-surface-0/95 backdrop-blur md:hidden dark:border-surface-800 dark:bg-surface-900/95"
        aria-label="Navegação principal"
    >
        <div class="grid" :style="{ gridTemplateColumns: `repeat(${mobileNav.length}, minmax(0, 1fr))` }">
            <Link
                v-for="item in mobileNav"
                :key="item.route"
                :href="route(item.route)"
                class="flex flex-col items-center gap-1 py-2 text-xs"
                :class="isActive(item) ? 'font-semibold text-primary' : 'text-surface-500'"
            >
                <i :class="item.icon" class="text-lg" />
                {{ item.label }}
            </Link>
        </div>
    </nav>
</template>

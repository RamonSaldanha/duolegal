<script setup lang="ts">
// Alterna, no admin de Material de estudo, entre as Aulas (resumo + questões do quadrado), os
// fichamentos (a bolinha de cada fase) e os sumários de livros, mantendo a lei escolhida.
import { Link } from '@inertiajs/vue3';

const props = defineProps<{ current: 'aulas' | 'fichamentos' | 'sumario'; legislation?: string | null }>();

const query = props.legislation ? { legislation: props.legislation } : {};

const tabs = [
    { key: 'aulas', label: 'Aulas e questões', href: route('admin.study-materials.index', query) },
    { key: 'fichamentos', label: 'Fichamentos', href: route('admin.fichamentos.index', query) },
    { key: 'sumario', label: 'Sumário', href: route('admin.outline.show') },
] as const;
</script>

<template>
    <nav class="inline-flex rounded-lg border border-input p-1 text-sm font-medium" aria-label="Tipo de material">
        <Link
            v-for="tab in tabs"
            :key="tab.key"
            :href="tab.href"
            class="rounded-md px-3 py-1.5"
            :class="current === tab.key ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'"
            :aria-current="current === tab.key ? 'page' : undefined"
        >
            {{ tab.label }}
        </Link>
    </nav>
</template>

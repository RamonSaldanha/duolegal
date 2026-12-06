<script setup lang="ts">
// Alterna, no admin de Material de estudo, entre as Aulas (resumo + questões do quadrado) e os
// fichamentos (a bolinha de cada fase), mantendo a lei escolhida.
import { Link } from '@inertiajs/vue3';

const props = defineProps<{ current: 'aulas' | 'fichamentos'; legislation?: string | null }>();

const query = props.legislation ? { legislation: props.legislation } : {};
</script>

<template>
    <nav class="inline-flex rounded-lg border border-input p-1 text-sm font-medium" aria-label="Tipo de material">
        <Link
            :href="route('admin.study-materials.index', query)"
            class="rounded-md px-3 py-1.5"
            :class="current === 'aulas' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'"
            :aria-current="current === 'aulas' ? 'page' : undefined"
        >
            Aulas e questões
        </Link>
        <Link
            :href="route('admin.fichamentos.index', query)"
            class="rounded-md px-3 py-1.5"
            :class="current === 'fichamentos' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'"
            :aria-current="current === 'fichamentos' ? 'page' : undefined"
        >
            Fichamentos
        </Link>
    </nav>
</template>

<script setup lang="ts">
// O ranking de incidência: os assuntos de cada disciplina ordenados pelo nível de incidência (as questões que o
// QConcursos tem neles; não as deste site). "Assuntos" são os numerados de primeiro nível ("4. Contratos em Geral");
// "Subassuntos", os mais específicos (os que não têm nada abaixo).
import { computed } from 'vue';
import type { OutlineNode } from './OutlineTree.vue';

const props = defineProps<{ nodes: OutlineNode[]; selected: number | null; level: 'topics' | 'subtopics' }>();
const emit = defineEmits<{ select: [node: OutlineNode] }>();

const number = new Intl.NumberFormat('pt-BR');

function leaves(node: OutlineNode): OutlineNode[] {
    return node.children.flatMap((child) => (child.children.length ? leaves(child) : [child]));
}

function label(node: OutlineNode) {
    return `${node.number ? (node.number.includes('.') ? `${node.number} ` : `${node.number}. `) : ''}${node.title}`;
}

const groups = computed(() =>
    props.nodes.map((discipline) => {
        const candidates = props.level === 'topics' ? discipline.children : leaves(discipline);
        const rows = candidates.filter((node) => node.incidence).sort((a, b) => (b.incidence ?? 0) - (a.incidence ?? 0));
        const total = discipline.incidence || rows.reduce((sum, node) => sum + (node.incidence ?? 0), 0);
        const max = rows[0]?.incidence ?? 1;

        return {
            discipline,
            missing: candidates.length - rows.length,
            rows: rows.map((node) => ({
                node,
                // Caminho sem a disciplina, para o subassunto mostrar de que assunto é
                parent: node.path.split(' › ').slice(1, -1).join(' › '),
                share: total ? ((node.incidence ?? 0) / total) * 100 : 0,
                width: ((node.incidence ?? 0) / max) * 100,
            })),
        };
    }),
);
</script>

<template>
    <div class="space-y-8">
        <section v-for="group in groups" :key="group.discipline.id" :aria-label="`Ranking de ${group.discipline.title}`">
            <div class="mb-2 flex items-baseline justify-between gap-3">
                <h3 class="font-semibold">{{ group.discipline.title }}</h3>
                <span v-if="group.discipline.incidence" class="text-xs text-muted-foreground"
                    >Incidência: {{ number.format(group.discipline.incidence) }}</span
                >
            </div>
            <p v-if="!group.rows.length" class="text-sm text-muted-foreground">Sem o nível de incidência dos assuntos.</p>
            <ol v-else class="space-y-1">
                <li v-for="(row, i) in group.rows" :key="row.node.id">
                    <button
                        type="button"
                        class="grid w-full grid-cols-[2rem_minmax(0,1fr)_auto] items-center gap-x-2 rounded px-2 py-1.5 text-left text-sm hover:bg-muted"
                        :class="{ 'bg-primary/15': selected === row.node.id }"
                        @click="emit('select', row.node)"
                    >
                        <span class="text-right text-xs tabular-nums text-muted-foreground">{{ i + 1 }}º</span>
                        <span class="min-w-0">
                            <span class="block font-medium">{{ label(row.node) }}</span>
                            <span v-if="level === 'subtopics' && row.parent" class="block truncate text-xs text-muted-foreground">{{
                                row.parent
                            }}</span>
                            <span class="mt-1 block h-1.5 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
                                <span class="block h-full rounded-full bg-brand" :style="{ width: `${row.width}%` }" />
                            </span>
                        </span>
                        <span class="text-right tabular-nums">
                            <span class="block font-medium">{{ number.format(row.node.incidence ?? 0) }}</span>
                            <span class="block text-xs text-muted-foreground"
                                >{{ row.share.toLocaleString('pt-BR', { maximumFractionDigits: 1 }) }}%</span
                            >
                        </span>
                    </button>
                </li>
            </ol>
            <p v-if="group.missing" class="mt-2 text-xs text-muted-foreground">
                {{ group.missing }} {{ group.missing === 1 ? 'assunto sem' : 'assuntos sem' }} o nível de incidência.
            </p>
        </section>
    </div>
</template>

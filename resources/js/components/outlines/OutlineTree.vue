<script setup lang="ts">
// Um nível da árvore do sumário (as disciplinas na raiz). Começa fechado (só as disciplinas aparecem); o número ao lado
// soma o que o agente classificou no assunto e nos subassuntos dele.
import { ChevronRight } from 'lucide-vue-next';
import { ref } from 'vue';

export interface OutlineNode {
    id: number;
    number: string | null;
    title: string;
    path: string;
    visible?: boolean;
    incidence?: number;
    counts?: Record<string, number>;
    children: OutlineNode[];
}

const props = defineProps<{ nodes: OutlineNode[]; selected: number | null; depth?: number }>();
const emit = defineEmits<{ select: [node: OutlineNode] }>();

function contains(node: OutlineNode, id: number | null): boolean {
    return id !== null && node.children.some((child) => child.id === id || contains(child, id));
}

// Aberto só o caminho até o assunto escolhido (o endereço traz ?assunto= ao recarregar)
const open = ref<Record<number, boolean>>(
    Object.fromEntries(props.nodes.filter((node) => contains(node, props.selected)).map((node) => [node.id, true])),
);

function total(node: OutlineNode): number {
    const own = Object.values(node.counts ?? {}).reduce((sum, n) => sum + n, 0);
    return own + node.children.reduce((sum, child) => sum + total(child), 0);
}
</script>

<template>
    <ul class="space-y-0.5" :class="{ 'ml-4 border-l border-border pl-2': (depth ?? 0) > 0 }">
        <li v-for="node in nodes" :key="node.id">
            <div class="flex items-center gap-1">
                <button
                    v-if="node.children.length"
                    type="button"
                    class="grid h-6 w-6 shrink-0 place-items-center rounded hover:bg-muted"
                    :aria-label="open[node.id] ? `Fechar ${node.title}` : `Abrir ${node.title}`"
                    :aria-expanded="!!open[node.id]"
                    @click="open[node.id] = !open[node.id]"
                >
                    <ChevronRight class="h-4 w-4 transition-transform" :class="{ 'rotate-90': open[node.id] }" />
                </button>
                <span v-else class="w-6 shrink-0" />
                <button
                    type="button"
                    class="flex min-w-0 flex-1 items-center justify-between gap-3 rounded px-2 py-1 text-left text-sm hover:bg-muted"
                    :class="{ 'bg-primary/15 font-semibold': selected === node.id, 'font-semibold': (depth ?? 0) === 0 }"
                    @click="emit('select', node)"
                >
                    <span class="min-w-0"
                        >{{ node.number ? (node.number.includes('.') ? `${node.number} ` : `${node.number}. `) : '' }}{{ node.title }}</span
                    >
                    <span class="flex shrink-0 items-center gap-2">
                        <span v-if="node.visible === false" class="shrink-0 rounded-full border px-2 text-xs font-normal text-muted-foreground"
                            >Oculta</span
                        >
                        <span v-if="total(node)" class="shrink-0 rounded-full bg-muted px-2 text-xs tabular-nums text-muted-foreground">{{
                            total(node)
                        }}</span>
                    </span>
                </button>
            </div>
            <OutlineTree
                v-if="node.children.length && open[node.id]"
                :nodes="node.children"
                :selected="selected"
                :depth="(depth ?? 0) + 1"
                @select="emit('select', $event)"
            />
        </li>
    </ul>
</template>

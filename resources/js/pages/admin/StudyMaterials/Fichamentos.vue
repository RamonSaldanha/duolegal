<script setup lang="ts">
import StudyAdminTabs from '@/components/StudyAdminTabs.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Download, Pencil, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface FichamentoRow {
    uuid: string;
    title: string | null;
    status: 'draft' | 'published' | 'skipped';
    skip_reason: string | null;
    is_stale: boolean;
    phase: number | null;
    square: number | null;
    first_label: string | null;
    last_label: string | null;
    words: number;
    done_count: number;
    skill_version: string | null;
}

const props = defineProps<{
    legislations: { uuid: string; title: string; fichamentos: number }[];
    selected: { uuid: string; title: string } | null;
    progress: { phases: number; missing: number } | null;
    fichamentos: FichamentoRow[];
    limits: { min_words: number; max_words: number; target_words: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Material de estudo', href: '/admin/study-materials' },
    { title: 'Fichamentos', href: '#' },
];

const flash = computed(() => (usePage().props as any).flash ?? {});

type Filter = 'all' | 'published' | 'draft' | 'skipped' | 'stale' | 'short';
const filter = ref<Filter>('all');

// "Modelo antigo": escrito antes de 06/12/2026, abaixo do mínimo de hoje
const isShort = (row: FichamentoRow) => row.status !== 'skipped' && row.words < props.limits.min_words;

const matches = (row: FichamentoRow, value: Filter) => {
    if (value === 'all') return true;
    if (value === 'stale') return row.is_stale;
    if (value === 'short') return isShort(row);
    return row.status === value;
};

const filters = computed(() =>
    (
        [
            ['all', 'Todos'],
            ['published', 'Publicado'],
            ['draft', 'Rascunho'],
            ['skipped', 'Pulado'],
            ['stale', 'Desatualizado'],
            ['short', 'Modelo antigo (curto)'],
        ] as [Filter, string][]
    ).map(([value, label]) => ({ value, label, count: props.fichamentos.filter((row) => matches(row, value)).length })),
);

const shown = computed(() => props.fichamentos.filter((row) => matches(row, filter.value)));

const donePercent = computed(() => {
    if (!props.progress || props.progress.phases === 0) return 0;
    return Math.round(((props.progress.phases - props.progress.missing) / props.progress.phases) * 100);
});

const STATUS_LABEL: Record<string, string> = { draft: 'Rascunho', published: 'Publicado', skipped: 'Pulado' };
const STATUS_CLASS: Record<string, string> = {
    draft: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
    published: 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300',
    skipped: 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
};

function changeLegislation(event: Event) {
    router.get(route('admin.fichamentos.index'), { legislation: (event.target as HTMLSelectElement).value }, { preserveState: false });
}

function rangeLabel(row: FichamentoRow) {
    if (!row.first_label || !row.last_label) return 'Fase incompleta';
    return row.first_label === row.last_label ? row.first_label : `${row.first_label} a ${row.last_label}`;
}

function destroy(row: FichamentoRow) {
    const who =
        row.done_count > 0
            ? `\n\n${row.done_count} ${row.done_count === 1 ? 'aluno já fez' : 'alunos já fizeram'} este fichamento e ${row.done_count === 1 ? 'perde' : 'perdem'} o registro. Se o agente gerar de novo, poderão ganhar o XP outra vez. Para trocar o texto, prefira editar.`
            : '';
    if (confirm(`Apagar este fichamento?\n\nA fase volta a ficar sem fichamento e o agente pode gerar de novo.${who}`)) {
        router.delete(route('admin.fichamentos.destroy', row.uuid), { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Fichamentos" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="container space-y-6 p-4 md:p-8">
            <div
                v-if="flash.success"
                class="rounded-lg bg-green-100 px-4 py-3 text-sm font-medium text-green-800 dark:bg-green-900/40 dark:text-green-300"
            >
                {{ flash.success }}
            </div>
            <div v-if="flash.error" class="rounded-lg bg-red-100 px-4 py-3 text-sm font-medium text-red-800 dark:bg-red-900/40 dark:text-red-300">
                {{ flash.error }}
            </div>

            <Card>
                <CardHeader class="flex flex-col gap-4 space-y-0 md:flex-row md:items-start md:justify-between">
                    <div class="space-y-3">
                        <StudyAdminTabs current="fichamentos" :legislation="selected?.uuid" />
                        <CardTitle class="text-2xl font-bold">Fichamentos</CardTitle>
                        <CardDescription>
                            A aula curta de cada fase, que o aluno lê na bolinha ao lado da etapa. O agente grava publicado; aqui você revisa, edita e
                            despublica. Editar não tira o fichamento de quem já o fez. O alvo é de {{ limits.target_words }} palavras.
                        </CardDescription>
                    </div>
                    <Link :href="route('admin.study-materials.install')">
                        <Button variant="outline">
                            <Download class="mr-2 h-4 w-4" />
                            Instalar a skill
                        </Button>
                    </Link>
                </CardHeader>

                <CardContent class="space-y-6">
                    <p v-if="legislations.length === 0" class="py-8 text-center text-muted-foreground">Nenhuma legislação cadastrada.</p>

                    <template v-else>
                        <div class="grid gap-4 md:grid-cols-2">
                            <label class="block text-sm font-medium">
                                Lei
                                <select
                                    class="mt-1 block w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                                    :value="selected?.uuid"
                                    @change="changeLegislation"
                                >
                                    <option v-for="legislation in legislations" :key="legislation.uuid" :value="legislation.uuid">
                                        {{ legislation.title }}{{ legislation.fichamentos ? ` (${legislation.fichamentos})` : '' }}
                                    </option>
                                </select>
                            </label>

                            <div v-if="progress" class="text-sm">
                                <p class="font-medium">Fases com fichamento</p>
                                <div class="mt-2 h-2 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
                                    <div class="h-full rounded-full bg-green-500" :style="{ width: `${donePercent}%` }" />
                                </div>
                                <p class="mt-1 text-muted-foreground">
                                    {{ progress.phases - progress.missing }} de {{ progress.phases }} fases ({{ donePercent }}%). Faltam
                                    {{ progress.missing }}.
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="item in filters"
                                :key="item.value"
                                type="button"
                                class="rounded-full border px-3 py-1 text-sm font-medium"
                                :class="
                                    filter === item.value
                                        ? 'border-blue-600 bg-blue-600 text-white'
                                        : 'border-gray-300 text-gray-700 hover:bg-gray-100 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-800'
                                "
                                @click="filter = item.value"
                            >
                                {{ item.label }} ({{ item.count }})
                            </button>
                        </div>

                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Fase</TableHead>
                                    <TableHead>Fichamento</TableHead>
                                    <TableHead>Situação</TableHead>
                                    <TableHead class="text-right">Feito por</TableHead>
                                    <TableHead class="text-right">Ações</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow v-for="row in shown" :key="row.uuid">
                                    <TableCell class="whitespace-nowrap align-top">
                                        <p class="font-medium">{{ rangeLabel(row) }}</p>
                                        <p class="text-xs text-muted-foreground">
                                            <template v-if="row.phase">Fase {{ row.phase }} · quadrado {{ row.square }}</template>
                                            <template v-else>Fora do lugar</template>
                                        </p>
                                    </TableCell>
                                    <TableCell class="align-top">
                                        <template v-if="row.status === 'skipped'">
                                            <p class="text-muted-foreground">Fase pulada</p>
                                            <p class="text-sm">{{ row.skip_reason }}</p>
                                        </template>
                                        <template v-else>
                                            <Link :href="route('admin.fichamentos.edit', row.uuid)" class="font-medium hover:underline">
                                                {{ row.title }}
                                            </Link>
                                            <p class="text-xs" :class="isShort(row) ? 'text-amber-700 dark:text-amber-400' : 'text-muted-foreground'">
                                                {{ row.words }} palavras<template v-if="isShort(row)"> · modelo antigo</template
                                                ><template v-if="row.skill_version"> · skill {{ row.skill_version }}</template>
                                            </p>
                                        </template>
                                    </TableCell>
                                    <TableCell class="align-top">
                                        <span class="inline-block rounded-full px-2 py-0.5 text-xs font-bold" :class="STATUS_CLASS[row.status]">
                                            {{ STATUS_LABEL[row.status] }}
                                        </span>
                                        <span
                                            v-if="row.is_stale"
                                            class="ml-1 inline-block rounded-full bg-red-100 px-2 py-0.5 text-xs font-bold text-red-800 dark:bg-red-900/40 dark:text-red-300"
                                        >
                                            Desatualizado
                                        </span>
                                    </TableCell>
                                    <TableCell class="text-right align-top tabular-nums text-muted-foreground">
                                        {{ row.status === 'skipped' ? '-' : row.done_count }}
                                    </TableCell>
                                    <TableCell class="text-right align-top">
                                        <div class="flex items-center justify-end gap-1">
                                            <Link v-if="row.status !== 'skipped'" :href="route('admin.fichamentos.edit', row.uuid)">
                                                <Button variant="ghost" size="icon">
                                                    <Pencil class="h-4 w-4" />
                                                    <span class="sr-only">Revisar</span>
                                                </Button>
                                            </Link>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                class="text-destructive hover:bg-destructive/10 hover:text-destructive"
                                                @click="destroy(row)"
                                            >
                                                <Trash2 class="h-4 w-4" />
                                                <span class="sr-only">Apagar</span>
                                            </Button>
                                        </div>
                                    </TableCell>
                                </TableRow>
                                <TableRow v-if="shown.length === 0">
                                    <TableCell colspan="5" class="py-8 text-center text-muted-foreground">
                                        {{
                                            fichamentos.length === 0
                                                ? 'Esta lei ainda não tem fichamento. Peça ao agente: "complete os fichamentos" desta lei.'
                                                : 'Nada neste filtro.'
                                        }}
                                    </TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                    </template>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>

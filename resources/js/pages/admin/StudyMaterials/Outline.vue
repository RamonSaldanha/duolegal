<script setup lang="ts">
import OutlineRanking from '@/components/outlines/OutlineRanking.vue';
import OutlineTree, { type OutlineNode } from '@/components/outlines/OutlineTree.vue';
import StudyAdminTabs from '@/components/StudyAdminTabs.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import SegmentedControl from '@/components/ui/SegmentedControl.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Download, Eye, EyeOff, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface Progress {
    title: string;
    squares: number;
    squares_done: number;
    complete: boolean;
    items: { total: number; reviewed: number };
}

interface TopicItems {
    id: number;
    label: string;
    discipline: { visible: boolean; source: string | null } | null;
    incidence: { level: number; total: number | null; discipline: string } | null;
    articles: { label: string; law: string | null; excerpt: string; url: string | null }[];
    questions: { statement: string; law: string | null; legal_basis: string; url: string | null }[];
    aulas: { title: string; law: string | null; url: string }[];
    fichamentos: { title: string; law: string | null; url: string }[];
}

const props = defineProps<{
    tree: OutlineNode[];
    progress: Progress[];
    topic: TopicItems | null;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Material de estudo', href: '/admin/study-materials' },
    { title: 'Sumário', href: '#' },
];

const flash = computed(() => (usePage().props as any).flash ?? {});

// A árvore ou o ranking de incidência (pelas questões que o QConcursos tem em cada assunto)
const view = ref<'tree' | 'topics' | 'subtopics'>('tree');
const views = [
    { value: 'tree' as const, label: 'Árvore' },
    { value: 'topics' as const, label: 'Ranking: assuntos' },
    { value: 'subtopics' as const, label: 'Ranking: subassuntos' },
];
const number = new Intl.NumberFormat('pt-BR');

function select(node: OutlineNode) {
    router.get(route('admin.outline.show'), { assunto: node.id }, { preserveState: true, preserveScroll: true, only: ['topic'] });
}

function toggleVisibility(id: number) {
    router.post(route('admin.outline.visibility', id), {}, { preserveScroll: true });
}

function destroy(topic: TopicItems) {
    if (
        confirm(
            `Apagar "${topic.label}" do sumário?\n\nOs assuntos dela e todas as classificações neles somem. Os artigos, questões e aulas continuam no site.`,
        )
    ) {
        router.delete(route('admin.outline.destroy', topic.id));
    }
}

const percent = (row: Progress) => (row.items.total ? Math.round((row.items.reviewed / row.items.total) * 100) : 0);
const empty = computed(
    () =>
        props.topic && !props.topic.articles.length && !props.topic.questions.length && !props.topic.aulas.length && !props.topic.fichamentos.length,
);
</script>

<template>
    <Head title="Sumário" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="container space-y-6 p-4 md:p-8">
            <div
                v-if="flash.success"
                class="rounded-lg bg-green-100 px-4 py-3 text-sm font-medium text-green-800 dark:bg-green-900/40 dark:text-green-300"
            >
                {{ flash.success }}
            </div>

            <Card>
                <CardHeader class="flex flex-col gap-4 space-y-0 md:flex-row md:items-start md:justify-between">
                    <div class="space-y-3">
                        <StudyAdminTabs current="sumario" />
                        <CardTitle class="text-2xl font-bold">Sumário</CardTitle>
                        <CardDescription class="max-w-3xl">
                            Um sumário só, com as disciplinas e os assuntos do QConcursos. O agente classifica nele os artigos, as questões, as aulas
                            e os fichamentos de cada lei. Para cadastrar uma disciplina, abra a página dela no QConcursos, copie o texto e peça ao
                            agente: "cadastre Direito Civil no sumário" (colando o texto). Depois: "classifique o Código Civil no sumário". Cada
                            disciplina nasce oculta para os alunos.
                        </CardDescription>
                    </div>
                    <Link :href="route('admin.study-materials.install')">
                        <Button variant="outline">
                            <Download class="mr-2 h-4 w-4" />
                            Instalar a skill
                        </Button>
                    </Link>
                </CardHeader>

                <CardContent class="space-y-8">
                    <section v-if="progress.length" aria-label="Andamento por lei" class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                        <div v-for="row in progress" :key="row.title" class="text-sm">
                            <p class="font-medium">{{ row.title }}</p>
                            <div class="mt-2 h-2 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
                                <div class="h-full rounded-full bg-green-500" :style="{ width: `${percent(row)}%` }" />
                            </div>
                            <p class="mt-1 text-muted-foreground">
                                {{ row.squares_done }} de {{ row.squares }} quadrados · {{ row.items.reviewed }} de {{ row.items.total }} itens
                            </p>
                        </div>
                    </section>

                    <p v-if="!tree.length" class="py-8 text-center text-muted-foreground">Nenhuma disciplina cadastrada ainda.</p>

                    <div v-else class="grid gap-8 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
                        <section aria-label="Assuntos">
                            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-muted-foreground">Disciplinas e assuntos</h2>
                            <SegmentedControl v-model="view" :options="views" label="Ver a árvore ou o ranking" class="mb-4" />
                            <OutlineTree v-if="view === 'tree'" :nodes="tree" :selected="topic?.id ?? null" @select="select" />
                            <OutlineRanking v-else :nodes="tree" :selected="topic?.id ?? null" :level="view" @select="select" />
                        </section>

                        <section aria-label="Itens do assunto" class="lg:sticky lg:top-4 lg:self-start">
                            <p v-if="!topic" class="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                                Escolha um assunto para ver os artigos, as questões, as aulas e os fichamentos classificados nele. Escolha uma
                                disciplina para mostrá-la ou ocultá-la.
                            </p>
                            <div v-else class="space-y-6">
                                <div class="space-y-3">
                                    <h2 class="text-lg font-semibold">{{ topic.label }}</h2>
                                    <p v-if="topic.incidence" class="text-sm text-muted-foreground">
                                        Incidência: {{ number.format(topic.incidence.level)
                                        }}<template v-if="topic.incidence.total && !topic.discipline">
                                            ·
                                            {{
                                                ((topic.incidence.level / topic.incidence.total) * 100).toLocaleString('pt-BR', {
                                                    maximumFractionDigits: 1,
                                                })
                                            }}% de {{ topic.incidence.discipline }}</template
                                        >
                                    </p>
                                    <div v-if="topic.discipline" class="flex flex-wrap items-center gap-2">
                                        <span class="rounded-full bg-muted px-2 py-0.5 text-xs font-medium">{{
                                            topic.discipline.visible ? 'Visível' : 'Oculta para os alunos'
                                        }}</span>
                                        <Button size="sm" variant="outline" @click="toggleVisibility(topic.id)">
                                            <component :is="topic.discipline.visible ? EyeOff : Eye" class="mr-2 h-4 w-4" />
                                            {{ topic.discipline.visible ? 'Ocultar' : 'Marcar como visível' }}
                                        </Button>
                                        <Button size="sm" variant="outline" class="text-red-600" @click="destroy(topic)">
                                            <Trash2 class="mr-2 h-4 w-4" />
                                            Apagar disciplina
                                        </Button>
                                    </div>
                                    <p v-if="topic.discipline?.source" class="text-xs text-muted-foreground">Fonte: {{ topic.discipline.source }}</p>
                                </div>
                                <p v-if="empty" class="text-sm text-muted-foreground">Nada classificado diretamente neste assunto.</p>

                                <div v-if="topic.articles.length">
                                    <h3 class="text-sm font-semibold">Artigos ({{ topic.articles.length }})</h3>
                                    <ul class="mt-2 space-y-2 text-sm">
                                        <li v-for="(item, i) in topic.articles" :key="i">
                                            <a v-if="item.url" :href="item.url" target="_blank" class="font-medium hover:underline">{{
                                                item.label
                                            }}</a>
                                            <span v-else class="font-medium">{{ item.label }}</span>
                                            <span class="text-muted-foreground"> · {{ item.law }}</span>
                                            <p class="text-muted-foreground">{{ item.excerpt }}</p>
                                        </li>
                                    </ul>
                                </div>

                                <div v-if="topic.questions.length">
                                    <h3 class="text-sm font-semibold">Questões ({{ topic.questions.length }})</h3>
                                    <ul class="mt-2 space-y-2 text-sm">
                                        <li v-for="(item, i) in topic.questions" :key="i">
                                            <a v-if="item.url" :href="item.url" target="_blank" class="hover:underline">{{ item.statement }}</a>
                                            <span v-else>{{ item.statement }}</span>
                                            <p class="text-xs text-muted-foreground">{{ item.law }} · {{ item.legal_basis }}</p>
                                        </li>
                                    </ul>
                                </div>

                                <div
                                    v-for="group in [
                                        { name: 'Aulas', list: topic.aulas },
                                        { name: 'Fichamentos', list: topic.fichamentos },
                                    ]"
                                    :key="group.name"
                                >
                                    <template v-if="group.list.length">
                                        <h3 class="text-sm font-semibold">{{ group.name }} ({{ group.list.length }})</h3>
                                        <ul class="mt-2 space-y-1 text-sm">
                                            <li v-for="(item, i) in group.list" :key="i">
                                                <a :href="item.url" class="hover:underline">{{ item.title }}</a>
                                                <span class="text-muted-foreground"> · {{ item.law }}</span>
                                            </li>
                                        </ul>
                                    </template>
                                </div>
                            </div>
                        </section>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>

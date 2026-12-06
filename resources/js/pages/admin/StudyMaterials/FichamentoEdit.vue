<script setup lang="ts">
import StudySummary from '@/components/StudySummary.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    legislation: { uuid: string; title: string };
    fichamento: {
        uuid: string;
        title: string;
        summary: string;
        status: 'draft' | 'published';
        is_stale: boolean;
        misplaced: boolean;
        phase: number | null;
        square: number | null;
        generated_by_model: string | null;
        skill_version: string | null;
        done_count: number;
    };
    summaryHtml: string;
    blocks: { id: number; text: string }[];
    aula: { uuid: string; title: string } | null;
    limits: { min_words: number; max_words: number; target_words: string };
}>();

const listUrl = `/admin/study-materials/fichamentos?legislation=${props.legislation.uuid}`;
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Material de estudo', href: `/admin/study-materials?legislation=${props.legislation.uuid}` },
    { title: 'Fichamentos', href: listUrl },
    { title: 'Revisar', href: '#' },
];

const flash = computed(() => (usePage().props as any).flash ?? {});

const form = useForm({ title: props.fichamento.title, summary: props.fichamento.summary });

// === Pré-visualização: a mesma conversão da tela do aluno ===
const previewHtml = ref(props.summaryHtml);
let previewTimer: ReturnType<typeof setTimeout> | undefined;
let previewRequest = 0;

watch(
    () => form.summary,
    (summary) => {
        clearTimeout(previewTimer);
        previewTimer = setTimeout(async () => {
            const request = ++previewRequest;
            try {
                const { data } = await axios.post<{ html: string }>(route('admin.study-materials.preview'), { summary });
                if (request === previewRequest) previewHtml.value = data.html;
            } catch {
                // A pré-visualização antiga continua na tela; o erro aparece ao salvar
            }
        }, 400);
    },
);

// Contagem aproximada (o servidor conta as palavras do texto já convertido)
const words = computed(() => (form.summary.replace(/[#*>_`|-]/g, ' ').match(/\p{L}+/gu) ?? []).length);
const wordsOut = computed(() => words.value < props.limits.min_words || words.value > props.limits.max_words);
const minutes = computed(() => Math.max(1, Math.round(words.value / 220)));

function save() {
    form.put(route('admin.fichamentos.update', props.fichamento.uuid), { preserveScroll: true });
}

function act(action: 'publish' | 'unpublish' | 'confirm') {
    if (form.isDirty) {
        alert('Há alterações sem salvar. Salve antes.');
        return;
    }
    router.post(route(`admin.fichamentos.${action}`, props.fichamento.uuid), {}, { preserveScroll: true });
}

function destroy() {
    const done = props.fichamento.done_count;
    const who =
        done > 0
            ? `\n\n${done} ${done === 1 ? 'aluno já fez' : 'alunos já fizeram'} este fichamento e ${done === 1 ? 'perde' : 'perdem'} o registro. Para trocar o texto, prefira editar e salvar.`
            : '';
    if (confirm(`Apagar este fichamento?\n\nA fase volta a ficar sem fichamento e o agente pode gerar de novo.${who}`)) {
        router.delete(route('admin.fichamentos.destroy', props.fichamento.uuid));
    }
}
</script>

<template>
    <Head :title="`Fichamento: ${fichamento.title}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="space-y-4 p-4 md:p-8">
            <div
                v-if="flash.success"
                class="rounded-lg bg-green-100 px-4 py-3 text-sm font-medium text-green-800 dark:bg-green-900/40 dark:text-green-300"
            >
                {{ flash.success }}
            </div>
            <div v-if="flash.error" class="rounded-lg bg-red-100 px-4 py-3 text-sm font-medium text-red-800 dark:bg-red-900/40 dark:text-red-300">
                {{ flash.error }}
            </div>

            <div
                v-if="fichamento.is_stale"
                class="flex flex-col gap-3 rounded-lg border-2 border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900 dark:border-red-800 dark:bg-red-950/40 dark:text-red-200 md:flex-row md:items-center md:justify-between"
            >
                <p v-if="fichamento.misplaced">
                    <strong>Fora do lugar.</strong> Um dispositivo entrou ou saiu antes desta fase, e ela não começa e termina mais nos mesmos blocos.
                    O fichamento não aparece no mapa. Apague-o para o agente gerar de novo.
                </p>
                <p v-else>
                    <strong>Desatualizado.</strong> O texto de algum dispositivo da fase mudou depois que este fichamento foi gerado. Ele não aparece
                    no mapa. Confira o resumo contra o texto ao lado e confirme.
                </p>
                <Button v-if="!fichamento.misplaced" type="button" variant="outline" class="shrink-0" @click="act('confirm')">
                    Revisei e confirmo
                </Button>
            </div>

            <!-- Cabeçalho com as ações -->
            <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                <div class="min-w-0">
                    <p class="text-sm text-muted-foreground">
                        {{ legislation.title
                        }}<template v-if="fichamento.phase"> · fase {{ fichamento.phase }}, quadrado {{ fichamento.square }}</template>
                    </p>
                    <p class="text-sm">
                        <span
                            class="inline-block rounded-full px-2 py-0.5 text-xs font-bold"
                            :class="
                                fichamento.status === 'published'
                                    ? 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300'
                                    : 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300'
                            "
                        >
                            {{ fichamento.status === 'published' ? 'Publicado' : 'Rascunho' }}
                        </span>
                        <span class="ml-2 text-muted-foreground">
                            Feito por {{ fichamento.done_count }} {{ fichamento.done_count === 1 ? 'aluno' : 'alunos' }} · Modelo:
                            {{ fichamento.generated_by_model || 'não informado' }} · Skill: {{ fichamento.skill_version || 'não informada' }}
                        </span>
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button type="button" :disabled="form.processing" @click="save">Salvar</Button>
                    <Button
                        v-if="fichamento.status === 'draft'"
                        type="button"
                        variant="outline"
                        :disabled="fichamento.is_stale"
                        @click="act('publish')"
                    >
                        Publicar
                    </Button>
                    <Button v-else type="button" variant="outline" @click="act('unpublish')">Despublicar</Button>
                    <Button type="button" variant="ghost" class="text-destructive hover:bg-destructive/10 hover:text-destructive" @click="destroy">
                        Apagar
                    </Button>
                </div>
            </div>

            <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_24rem]">
                <div class="min-w-0 space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle>Fichamento</CardTitle>
                        </CardHeader>
                        <CardContent class="space-y-4">
                            <div>
                                <Label for="title">Título</Label>
                                <Input id="title" v-model="form.title" class="mt-1" />
                                <p v-if="form.errors.title" class="mt-1 text-sm text-red-600">{{ form.errors.title }}</p>
                            </div>

                            <div class="grid gap-4 lg:grid-cols-2">
                                <div>
                                    <div class="flex items-baseline justify-between gap-2">
                                        <Label for="summary">Markdown</Label>
                                        <span class="text-xs" :class="wordsOut ? 'text-amber-700 dark:text-amber-400' : 'text-muted-foreground'">
                                            cerca de {{ words }} palavras, {{ minutes }} min de leitura (alvo: {{ limits.target_words }})
                                        </span>
                                    </div>
                                    <Textarea id="summary" v-model="form.summary" class="mt-1 min-h-[32rem] font-mono text-sm" />
                                    <p v-if="form.errors.summary" class="mt-1 text-sm text-red-600">{{ form.errors.summary }}</p>
                                    <p class="mt-2 text-xs text-muted-foreground">
                                        Modelo: abertura, um <code>##</code> por tema com o caso em citação (<code>&gt; **Caso.**</code>) e
                                        <code>**Na prova.**</code>, e no fim <code>## Para revisar</code>.
                                    </p>
                                </div>
                                <div>
                                    <p class="text-sm font-medium">Como o aluno vê</p>
                                    <div class="mt-1 min-h-[32rem] rounded-md border border-input p-4">
                                        <StudySummary :html="previewHtml" />
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <div class="flex flex-wrap items-center gap-3">
                        <Button type="button" :disabled="form.processing" @click="save">Salvar</Button>
                        <Link :href="listUrl" class="text-sm text-muted-foreground hover:underline">Voltar à lista</Link>
                        <Link
                            v-if="aula"
                            :href="route('admin.study-materials.edit', aula.uuid)"
                            class="text-sm text-muted-foreground hover:underline"
                        >
                            Ver a Aula do quadrado: {{ aula.title }}
                        </Link>
                    </div>
                </div>

                <!-- Dispositivos da fase, para conferir sem sair da tela -->
                <aside class="xl:sticky xl:top-4 xl:max-h-[calc(100vh-2rem)] xl:self-start xl:overflow-y-auto">
                    <Card>
                        <CardHeader>
                            <CardTitle class="text-base">Dispositivos da fase</CardTitle>
                        </CardHeader>
                        <CardContent class="space-y-3">
                            <p v-for="block in blocks" :key="block.id" class="whitespace-pre-line rounded-md border p-2 text-sm">{{ block.text }}</p>
                            <p v-if="blocks.length === 0" class="text-sm text-muted-foreground">Os dispositivos desta fase não existem mais.</p>
                        </CardContent>
                    </Card>
                </aside>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
code {
    @apply rounded bg-gray-100 px-1 text-xs dark:bg-gray-800;
}
</style>

<script setup lang="ts">
// CONCEITO (só administradores, /play/previa/fichamento): cópia do BetaPlay/Map.vue, com os dados
// de verdade da pessoa, mais o Fichamento: uma bolinha na paralela de cada etapa (ao lado do
// segundo quadrado; a do último é o Dia da prova), sem caminho, porque serve a todos os quadrados
// em volta. Cada fase de lei seca concluída na etapa libera ali um fichamento (resumo curto e 2
// anotações). Para ver o mapa mais adiante, a prévia conclui fases a mais de mentira. As fases
// abrem uma fase fictícia de lei seca e a bolinha abre o fichamento; tudo fica no navegador
// (fichamento-store.ts).
import {
    extraPhasesSaved,
    fichamentosDone,
    resetFichamentos,
    saveExtraPhases,
    saveFichamentosDone,
} from '@/components/summary-concept/fichamento-store';
import GameButton from '@/components/ui/GameButton.vue';
import WelcomeOfferBanner from '@/components/WelcomeOfferBanner.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BetaExam, BetaGroup, BetaSection } from '@/types/beta-play';
import { Head, Link, router } from '@inertiajs/vue3';
import { Book, BookOpenCheck, Check, Lock, Minus, NotebookPen, Plus, RotateCcw, Timer } from 'lucide-vue-next';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';

const props = defineProps<{
    sections: BetaSection[];
    hasMoreAbove: boolean;
    hasMoreBelow: boolean;
    window: { before: number; after: number };
}>();

// === Grade ===
// Tudo é medido em "U". A trilha tem 6 colunas de largura U; os quadrados ficam na
// esquerda, no centro ou na direita e descem uma linha por vez:
// centro → direita → centro → esquerda.
const COLUMNS = 6;
const MAX_UNIT = 60;
const COLUMN_PATTERN = [3, 5, 3, 1];
// Distância entre um quadrado e o seguinte, em U. Deixa espaço vazio ao lado do caminho,
// onde fica o Dia da prova.
const ROW_STEP = 2.6;

const windowWidth = ref(typeof window !== 'undefined' ? window.innerWidth : 1024);
const updateWindowWidth = () => {
    windowWidth.value = window.innerWidth;
};

const MIN_UNIT = 40;
const unit = computed(() => Math.max(MIN_UNIT, Math.min(MAX_UNIT, Math.floor((windowWidth.value - 32) / COLUMNS))));
const trailWidth = computed(() => unit.value * COLUMNS);
const nodeSize = computed(() => unit.value * 1.5);
// Quadrado atual: a face tem o tamanho dos outros e a moldura acompanha o mesmo contorno,
// com uma folga igual em toda a volta (a de baixo inclui a "borda de baixo" da face).
const FRAME_GAP = 10;
const FACE_DEPTH = 6;
const faceRadius = computed(() => nodeSize.value * 0.24);
const pathWidth = computed(() => unit.value * 0.2);

interface Point {
    x: number;
    y: number;
}

function positions(count: number): Point[] {
    return Array.from({ length: count }, (_, i) => ({
        x: COLUMN_PATTERN[i % COLUMN_PATTERN.length] * unit.value,
        y: unit.value * 1.5 + i * unit.value * ROW_STEP,
    }));
}

function trailHeight(count: number): number {
    return unit.value * 3 + (count - 1) * unit.value * ROW_STEP;
}

/**
 * Caminho em cotovelo entre dois quadrados: saindo do centro, anda de lado e depois
 * desce; saindo de uma lateral, desce e depois anda de lado.
 */
function connector(from: Point, to: Point, fromIndex: number): string {
    const r = unit.value * 0.5;
    const dir = to.x > from.x ? 1 : -1;

    if (fromIndex % 2 === 0) {
        return `M ${from.x} ${from.y} H ${to.x - dir * r} Q ${to.x} ${from.y} ${to.x} ${from.y + r} V ${to.y}`;
    }
    return `M ${from.x} ${from.y} V ${to.y - r} Q ${from.x} ${to.y} ${from.x + dir * r} ${to.y} H ${to.x}`;
}

// A trilha é uma só: os quadrados de todas as etapas seguem ligados, sem quebra entre
// uma etapa e outra. O que muda de etapa para etapa é só o título do cartão no topo.
// === Simulação (só a prévia) ===
// A prévia conclui fases a mais por cima do progresso de verdade, em ordem, dentro do trecho que o
// mapa recebeu. O quadrado que fica completo conta também a Aula como feita. Terminar a fase
// fictícia pelo passo atual soma mais uma.
const extraPhases = ref(0);

const allPhases = computed(() => props.sections.flatMap((section) => section.groups.flatMap((group) => group.phases)));
const realDone = computed(() => allPhases.value.filter((phase) => phase.is_complete).length);
const maxExtra = computed(() => Math.max(0, allPhases.value.length - realDone.value));

function simulate(raw: BetaSection[], extra: number): BetaSection[] {
    if (extra <= 0) return raw;
    const target = Math.min(allPhases.value.length, realDone.value + extra);
    let k = 0;
    return raw.map((section) => {
        const groups = section.groups.map((group) => {
            const phases = group.phases.map((phase) => {
                const index = k++;
                return { ...phase, is_complete: index < target, is_current: index === target };
            });
            const completedPhases = phases.filter((phase) => phase.is_complete).length;
            const complete = completedPhases === phases.length;
            const current = phases.find((phase) => phase.is_current) ?? null;
            const state: BetaGroup['state'] = complete ? 'complete' : current || completedPhases > 0 ? 'current' : 'locked';
            const challengeState = complete && group.challenge.state !== 'none' ? 'complete' : group.challenge.state;
            return {
                ...group,
                phases,
                state,
                completed_phases: completedPhases,
                completed_steps: complete ? group.total_steps : completedPhases,
                current_phase_id: current?.id ?? null,
                challenge: { ...group.challenge, state: challengeState, is_current: false },
            };
        });
        return {
            ...section,
            groups,
            is_current: groups.some((group) => group.state === 'current'),
            completed_phases: groups.reduce((sum, group) => sum + group.completed_phases, 0),
            completed_steps: groups.reduce((sum, group) => sum + group.completed_steps, 0),
        };
    });
}

const simSections = computed(() => simulate(props.sections, extraPhases.value));

function setExtra(value: number) {
    extraPhases.value = Math.min(maxExtra.value, Math.max(0, value));
    saveExtraPhases(extraPhases.value);
    nextTick(scrollToCurrent);
}

const flatGroups = computed(() => simSections.value.flatMap((section) => section.groups));
const sectionOfGroup = computed(() => simSections.value.flatMap((section, si) => section.groups.map(() => si)));

// === Dia da prova ===
// Fase paralela ao lado do último quadrado de cada etapa, ligada a ele por um caminho
// pontilhado: uma prova com tempo, só com as questões dos desafios dos quadrados da etapa.
// Fica fora da trilha e não trava o avanço.
const CENTER_COLUMN = 3;

/**
 * Quadrado da lateral: a fase fica na mesma linha, para dentro da volta do caminho, e o
 * pontilhado é reto. Quadrado do centro: a linha dele já tem caminho dos dois lados, então a
 * fase fica meia linha abaixo, na lateral livre (a oposta à do próximo quadrado), e o
 * pontilhado desce e vira.
 */
function examPlacement(from: Point, next: Point, index: number): { point: Point; d: string } {
    const u = unit.value;
    if (index % 2 === 1) {
        const dir = from.x > CENTER_COLUMN * u ? -1 : 1;
        const point = { x: from.x + dir * 2.5 * u, y: from.y };
        return { point, d: `M ${from.x} ${from.y} H ${point.x}` };
    }
    const point = { x: 2 * from.x - next.x, y: from.y + (u * ROW_STEP) / 2 };
    const r = u * 0.5;
    const dir = point.x > from.x ? 1 : -1;
    return { point, d: `M ${from.x} ${from.y} V ${point.y - r} Q ${from.x} ${point.y} ${from.x + dir * r} ${point.y} H ${point.x}` };
}

// Índice (na trilha inteira) do último quadrado de cada etapa
const examRows = computed(() => {
    let offset = 0;
    return simSections.value.flatMap((section) => {
        const index = offset + section.groups.length - 1;
        offset += section.groups.length;
        return section.groups.length > 0 ? [{ index, section }] : [];
    });
});

// === Fichamento ===
// Uma bolinha por etapa. Cada fase de lei seca concluída nos quadrados da etapa libera um
// fichamento; os feitos são contados por quadrado. Cinza sem nenhum liberado; amarela com um;
// com dois ou mais, o anel mostra os feitos entre os liberados; verde com todos os da etapa feitos.
type FichamentoState = 'locked' | 'open' | 'caught-up' | 'complete';

interface FichamentoTarget {
    groupId: number;
    groupNumber: number;
    phaseNumber: number;
}

interface Fichamento {
    released: number;
    total: number;
    done: number;
    state: FichamentoState;
    // O próximo a fazer: o mais antigo liberado, na ordem da trilha
    target: FichamentoTarget | null;
}

const doneByGroup = ref<Record<number, number>>({});

function fichamentoOf(groups: BetaGroup[]): Fichamento {
    let released = 0;
    let total = 0;
    let done = 0;
    let target: FichamentoTarget | null = null;
    groups.forEach((group, gi) => {
        const groupDone = Math.min(doneByGroup.value[group.id] ?? 0, group.completed_phases);
        released += group.completed_phases;
        total += group.total_phases;
        done += groupDone;
        if (target === null && groupDone < group.completed_phases) {
            target = { groupId: group.id, groupNumber: gi + 1, phaseNumber: groupDone + 1 };
        }
    });
    let state: FichamentoState = 'open';
    if (released === 0) state = 'locked';
    else if (total > 0 && done >= total) state = 'complete';
    else if (done >= released) state = 'caught-up';
    return { released, total, done, state, target };
}

// O segundo quadrado de cada etapa; numa etapa de 2 quadrados, o primeiro (o último é da prova)
const fichamentoRows = computed(() => {
    let offset = 0;
    return simSections.value.flatMap((section) => {
        const start = offset;
        offset += section.groups.length;
        if (section.groups.length < 2) return [];
        const index = section.groups.length >= 3 ? start + 1 : start;
        return [{ index, section }];
    });
});

// O anel aparece a partir de dois liberados
const showRing = (f: Fichamento) => f.state !== 'locked' && f.state !== 'complete' && f.released >= 2;
const fichamentoRingOffset = (f: Fichamento) => ringCircumference * (1 - f.done / Math.max(1, f.released));

function fichamentoText(f: Fichamento): string {
    switch (f.state) {
        case 'locked':
            return 'Cada fase de lei seca desta etapa libera aqui um fichamento: um resumo curto e duas anotações com as suas palavras. Conclua uma fase para começar.';
        case 'complete':
            return `Você fez os ${f.total} fichamentos desta etapa.`;
        case 'caught-up':
            return 'Você está em dia. O próximo fichamento abre quando você concluir outra fase de lei seca desta etapa.';
        default: {
            const pending = f.released - f.done;
            return `${plural(pending, 'fichamento liberado', 'fichamentos liberados')} pelas fases de lei seca desta etapa. Leia um resumo curto e escreva com as suas palavras o que aprendeu.`;
        }
    }
}

const fichamentoHref = (target: FichamentoTarget, section: BetaSection) =>
    route('beta.play.preview.fichamento.write', {
        quadrado: target.groupId,
        etapa: section.number,
        n: target.groupNumber,
        fase: target.phaseNumber,
    });

const openFichamento = ref<number | null>(null);
const toggleFichamento = (index: number) => {
    openGroupId.value = null;
    openExam.value = null;
    openFichamento.value = openFichamento.value === index ? null : index;
};

function resetPreview() {
    resetFichamentos();
    doneByGroup.value = {};
}

// Dá como feitos os fichamentos já liberados (pelas fases de verdade e pelas simuladas)
function doAllReleased() {
    const done: Record<number, number> = {};
    for (const group of flatGroups.value) done[group.id] = group.completed_phases;
    saveFichamentosDone(done);
    doneByGroup.value = done;
}

const trail = computed(() => {
    const count = flatGroups.value.length;
    // Um ponto a mais, só para saber para que lado vai o quadrado seguinte ao último
    const points = positions(count + 1);
    const last = count - 1;

    const exams = examRows.value.map(({ index, section }) => ({
        index,
        section,
        exam: section.exam,
        ...examPlacement(points[index], points[index + 1], index),
    }));

    const fichamentos = fichamentoRows.value.map(({ index, section }) => ({
        index,
        section,
        fichamento: fichamentoOf(section.groups),
        point: examPlacement(points[index], points[index + 1], index).point,
    }));

    // A fase de um quadrado do centro fica meia linha abaixo dele: no último, pede mais altura
    const lastBelow = count > 0 && last % 2 === 0 && exams.some((e) => e.index === last);

    const connectors = points.slice(0, count - 1).map((point, i) => ({
        d: connector(point, points[i + 1], i),
        done: flatGroups.value[i].state === 'complete',
    }));

    return {
        points: points.slice(0, count),
        exams,
        fichamentos,
        height: trailHeight(count) + (lastBelow ? unit.value * 0.9 : 0),
        connectors,
    };
});

// Etapa mostrada no cartão: a do quadrado mais próximo do meio da tela
const cardRef = ref<HTMLElement | null>(null);
const trailRef = ref<HTMLElement | null>(null);
const shownSectionIndex = ref(
    Math.max(
        0,
        props.sections.findIndex((section) => section.is_current),
    ),
);
const shownSection = computed(() => simSections.value[shownSectionIndex.value] ?? simSections.value[0] ?? null);

function updateShownSection() {
    if (!cardRef.value || !trailRef.value || flatGroups.value.length === 0) return;

    // Meio da área visível da trilha (entre o cartão e o fim da tela): é onde o quadrado
    // atual fica ao abrir, então o cartão já abre com a etapa em que a pessoa está.
    const middle = (cardRef.value.getBoundingClientRect().bottom + window.innerHeight) / 2;
    const y = middle - trailRef.value.getBoundingClientRect().top;
    const nearest = Math.round((y - unit.value * 1.5) / (unit.value * ROW_STEP));
    const row = Math.min(flatGroups.value.length - 1, Math.max(0, nearest));
    shownSectionIndex.value = sectionOfGroup.value[row];
}

// Ao pedir mais trechos, a lista muda e a etapa do topo pode ser outra
watch(
    () => simSections.value,
    () => nextTick(updateShownSection),
);

// Anel de progresso do quadrado atual
const RING_RADIUS = 30;
const ringCircumference = 2 * Math.PI * RING_RADIUS;
const ringOffset = (group: BetaGroup) => ringCircumference * (1 - group.completed_steps / Math.max(1, group.total_steps));

// O passo atual do quadrado: a próxima fase ou, com as fases feitas, o desafio
const currentStepHref = (group: BetaGroup) =>
    group.current_phase_id
        ? route('beta.play.preview.fichamento.play', { nova: 1 })
        : route('beta.play.checkpoint', { checkpoint: group.challenge.key });
const hasCurrentStep = (group: BetaGroup) => group.state === 'current' && (group.current_phase_id !== null || group.challenge.is_current);
const hasChallenge = (group: BetaGroup) => group.challenge.key !== null && ['available', 'complete'].includes(group.challenge.state);

// Quadrado concluído aberto (lista de passos para revisar)
const openGroupId = ref<number | null>(null);
const toggleGroup = (group: BetaGroup) => {
    openExam.value = null;
    openFichamento.value = null;
    openGroupId.value = openGroupId.value === group.id ? null : group.id;
};

// Dia da prova aberto (cartão com o que tem dentro e o botão)
const openExam = ref<number | null>(null);
const toggleExam = (index: number) => {
    openGroupId.value = null;
    openFichamento.value = null;
    openExam.value = openExam.value === index ? null : index;
};

function plural(count: number, one: string, many: string): string {
    return `${count} ${count === 1 ? one : many}`;
}

/** Tempo da prova por extenso: "9 min", "9 min 20 s" ou "45 s". */
function examTime(seconds: number): string {
    const minutes = Math.floor(seconds / 60);
    const rest = seconds % 60;
    return [minutes > 0 ? `${minutes} min` : '', rest > 0 ? `${rest} s` : ''].filter(Boolean).join(' ');
}

function examText(exam: BetaExam): string {
    switch (exam.state) {
        case 'locked':
            return 'Conclua todos os quadrados desta etapa, com os desafios, para liberar a prova.';
        case 'empty':
            return 'Ainda não há questões para os dispositivos desta etapa.';
        default:
            return `${plural(exam.questions, 'questão', 'questões')} que você já viu nos desafios desta etapa e ${examTime(exam.seconds)} para ir o mais longe que conseguir. Cada acerto vale ${exam.xp_per_correct} XP e errar não tira nada.`;
    }
}

function loadMore(direction: 'above' | 'below') {
    router.get(
        route('beta.play.preview.fichamento'),
        {
            before: props.window.before + (direction === 'above' ? 3 : 0),
            after: props.window.after + (direction === 'below' ? 5 : 0),
        },
        { preserveScroll: direction === 'below', replace: true },
    );
}

// O cartão da etapa gruda no topo ao rolar, abaixo do cabeçalho do app e, quando ela
// aparece, da oferta de boas-vindas (que também gruda). A altura da oferta é medida
// porque ela pode sumir: ao ser fechada ou quando o prazo acaba.
const pageRef = ref<HTMLElement | null>(null);
const offerHeight = ref(0);
let offerWatcher: MutationObserver | null = null;

function measureOffer() {
    const offer = pageRef.value?.querySelector<HTMLElement>('[data-welcome-offer]');
    offerHeight.value = offer ? offer.offsetHeight : 0;
}

const cardTop = computed(() => `calc(var(--app-header-h, 64px) + ${8 + offerHeight.value}px)`);

let stopNavigateListener: (() => void) | null = null;
let navigateTimer: ReturnType<typeof setTimeout> | undefined;

function scrollToCurrent() {
    const current = document.querySelector('[data-current-group]');
    // No meio da área visível da trilha, o mesmo ponto que escolhe a etapa do cartão.
    // Duas passadas: na primeira o cartão ainda pode não estar parado no topo.
    for (let pass = 0; current && cardRef.value && pass < 2; pass++) {
        const rect = current.getBoundingClientRect();
        const middle = (cardRef.value.getBoundingClientRect().bottom + window.innerHeight) / 2;
        window.scrollBy(0, rect.top + rect.height / 2 - middle);
    }
    updateShownSection();
}

function forgetNavigateListener() {
    clearTimeout(navigateTimer);
    stopNavigateListener?.();
    stopNavigateListener = null;
}

onMounted(async () => {
    doneByGroup.value = fichamentosDone();
    extraPhases.value = Math.min(maxExtra.value, extraPhasesSaved());
    window.addEventListener('resize', updateWindowWidth);
    window.addEventListener('resize', measureOffer);
    window.addEventListener('resize', updateShownSection);
    window.addEventListener('scroll', updateShownSection, { passive: true });

    if (pageRef.value) {
        offerWatcher = new MutationObserver(measureOffer);
        offerWatcher.observe(pageRef.value, { childList: true });
    }
    measureOffer();

    // Só na primeira abertura: ao pedir mais trechos, a tela fica onde estava
    if (props.window.before === 0 && props.window.after === 0) {
        await nextTick();
        scrollToCurrent();

        // O Inertia mexe na rolagem logo depois de montar a página (volta ao topo ou, ao
        // recarregar, à posição antiga). Repete quando ele avisa que terminou.
        stopNavigateListener = router.on('navigate', () => {
            scrollToCurrent();
            forgetNavigateListener();
        });
        navigateTimer = setTimeout(forgetNavigateListener, 1000);
    }
    updateShownSection();
});

onUnmounted(() => {
    window.removeEventListener('resize', updateWindowWidth);
    window.removeEventListener('resize', measureOffer);
    window.removeEventListener('resize', updateShownSection);
    window.removeEventListener('scroll', updateShownSection);
    offerWatcher?.disconnect();
    forgetNavigateListener();
});
</script>

<template>
    <Head title="Prévia: Fichamento na paralela" />

    <AppLayout>
        <div ref="pageRef">
            <!-- Oferta de boas-vindas (24h depois do onboarding): faixa de lado a lado, logo abaixo do cabeçalho -->
            <WelcomeOfferBanner variant="strip" />

            <div class="px-4 py-6">
                <div class="mx-auto" :style="{ width: `${trailWidth}px` }">
                    <!-- Estado vazio -->
                    <div v-if="simSections.length === 0" class="py-16 text-center">
                        <Book class="mx-auto mb-4 h-16 w-16 text-gray-300 dark:text-gray-600" />
                        <h2 class="mb-2 text-xl font-bold text-gray-500 dark:text-gray-400">Nenhuma fase disponível</h2>
                        <p class="text-gray-400 dark:text-gray-500">Selecione legislações para estudar.</p>
                    </div>

                    <button v-if="hasMoreAbove" type="button" class="mz-btn mz-sm mz-outline mb-6 flex w-full" @click="loadMore('above')">
                        Ver trechos anteriores
                    </button>

                    <div
                        class="mb-6 rounded-2xl border-2 border-dashed border-gray-300 px-4 py-3 text-sm text-gray-600 dark:border-gray-600 dark:text-gray-300"
                    >
                        <p class="font-bold text-gray-900 dark:text-white">Prévia: Fichamento na paralela</p>
                        <p class="mt-0.5">
                            O mapa é o seu, com fases a mais concluídas de mentira para ver adiante. A bolinha ao lado de cada etapa guarda os
                            fichamentos. Nada disso vai para o servidor.
                        </p>
                        <div class="mt-3 flex items-center gap-2">
                            <span class="flex-1 font-semibold text-gray-700 dark:text-gray-200"
                                >Fases a mais: <span class="tabular-nums">{{ extraPhases }}</span></span
                            >
                            <button
                                type="button"
                                class="mz-btn mz-xs mz-tonal mz-sq"
                                aria-label="Uma fase a menos"
                                :disabled="extraPhases === 0"
                                @click="setExtra(extraPhases - 1)"
                            >
                                <Minus class="h-4 w-4" />
                            </button>
                            <button
                                type="button"
                                class="mz-btn mz-xs mz-tonal mz-sq"
                                aria-label="Uma fase a mais"
                                :disabled="extraPhases >= maxExtra"
                                @click="setExtra(extraPhases + 1)"
                            >
                                <Plus class="h-4 w-4" />
                            </button>
                            <button
                                type="button"
                                class="mz-btn mz-xs mz-tonal"
                                :disabled="extraPhases >= maxExtra"
                                @click="setExtra(extraPhases + 4)"
                            >
                                +1 quadrado
                            </button>
                        </div>
                        <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1">
                            <button type="button" class="mz-mark text-sm font-bold" @click="doAllReleased">Fazer os fichamentos liberados</button>
                            <button type="button" class="mz-mark text-sm font-bold" @click="resetPreview">Zerar os fichamentos feitos</button>
                        </div>
                    </div>

                    <template v-if="shownSection">
                        <!-- Cartão da etapa: um só, parado no topo; o título muda conforme a etapa que passa por ele -->
                        <div
                            ref="cardRef"
                            class="section-card section-sticky sticky z-20 rounded-2xl border-2 border-gray-200 bg-white px-5 py-4 dark:border-gray-700 dark:bg-gray-800"
                            :style="{ top: cardTop }"
                        >
                            <p class="text-sm text-gray-500 dark:text-gray-400">Etapa {{ shownSection.number }}</p>
                            <h2 class="mt-0.5 truncate text-lg font-bold leading-snug text-gray-900 dark:text-white">
                                {{ shownSection.legislation_title }}
                            </h2>
                            <div class="mt-3 h-2 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
                                <div
                                    class="h-full rounded-full bg-green-500"
                                    :style="{ width: `${(shownSection.completed_steps / Math.max(1, shownSection.total_steps)) * 100}%` }"
                                />
                            </div>
                        </div>

                        <!-- Trilha -->
                        <div ref="trailRef" class="relative" :style="{ height: `${trail.height}px` }">
                            <svg
                                class="pointer-events-none absolute inset-0"
                                :width="trailWidth"
                                :height="trail.height"
                                :viewBox="`0 0 ${trailWidth} ${trail.height}`"
                            >
                                <path
                                    v-for="(line, li) in trail.connectors"
                                    :key="li"
                                    :d="line.d"
                                    fill="none"
                                    stroke-linecap="round"
                                    :stroke-width="pathWidth"
                                    :class="line.done ? 'stroke-green-300 dark:stroke-green-800' : 'stroke-gray-200 dark:stroke-gray-700'"
                                />
                                <!-- Pontilhado até o Dia da prova -->
                                <path
                                    v-for="ex in trail.exams"
                                    :key="`exam-line-${ex.index}`"
                                    :d="ex.d"
                                    fill="none"
                                    stroke-linecap="round"
                                    :stroke-width="pathWidth"
                                    :stroke-dasharray="`0 ${pathWidth * 1.9}`"
                                    :class="
                                        ex.exam.state === 'available'
                                            ? 'stroke-purple-300 dark:stroke-purple-800'
                                            : ex.exam.state === 'complete'
                                              ? 'stroke-green-300 dark:stroke-green-800'
                                              : 'stroke-gray-200 dark:stroke-gray-700'
                                    "
                                />
                            </svg>

                            <template v-for="(group, gi) in flatGroups" :key="group.id">
                                <!-- Quadrado atual: abre direto o próximo passo (a fase ou o desafio) -->
                                <Link
                                    v-if="hasCurrentStep(group)"
                                    :href="currentStepHref(group)"
                                    data-current-group
                                    class="node node-current absolute block"
                                    :style="{
                                        left: `${trail.points[gi].x}px`,
                                        top: `${trail.points[gi].y}px`,
                                        width: `${nodeSize + FRAME_GAP * 2}px`,
                                        height: `${nodeSize + FRAME_GAP * 2 + FACE_DEPTH}px`,
                                    }"
                                    :aria-label="
                                        group.current_phase_id
                                            ? `Começar passo ${group.completed_steps + 1} de ${group.total_steps}`
                                            : `Começar o desafio: passo ${group.total_steps} de ${group.total_steps}`
                                    "
                                >
                                    <span
                                        class="node-frame absolute inset-0 border-4 bg-white dark:bg-gray-900"
                                        :style="{ borderRadius: `${faceRadius + FRAME_GAP}px` }"
                                    />
                                    <span
                                        class="node-face absolute flex items-center justify-center bg-blue-500"
                                        :style="{
                                            inset: `${FRAME_GAP}px ${FRAME_GAP}px ${FRAME_GAP + FACE_DEPTH}px`,
                                            borderRadius: `${faceRadius}px`,
                                        }"
                                    >
                                        <svg class="absolute h-[78%] w-[78%]" viewBox="0 0 80 80">
                                            <circle cx="40" cy="40" :r="RING_RADIUS" fill="none" stroke-width="7" class="stroke-blue-700" />
                                            <circle
                                                cx="40"
                                                cy="40"
                                                :r="RING_RADIUS"
                                                fill="none"
                                                stroke-width="7"
                                                stroke-linecap="round"
                                                class="stroke-white"
                                                :stroke-dasharray="ringCircumference"
                                                :stroke-dashoffset="ringOffset(group)"
                                                transform="rotate(-90 40 40)"
                                            />
                                        </svg>
                                        <span class="relative font-bold text-white" :style="{ fontSize: `${unit * 0.3}px` }">
                                            {{ group.completed_steps }}/{{ group.total_steps }}
                                        </span>
                                    </span>
                                </Link>

                                <!-- Quadrado concluído: lista as fases para revisar -->
                                <button
                                    v-else-if="group.state === 'complete'"
                                    type="button"
                                    class="node node-complete absolute"
                                    :style="{
                                        left: `${trail.points[gi].x}px`,
                                        top: `${trail.points[gi].y}px`,
                                        width: `${nodeSize}px`,
                                        height: `${nodeSize}px`,
                                    }"
                                    :aria-label="group.challenge.state === 'available' ? 'Fases concluídas, desafio por fazer' : 'Fases concluídas'"
                                    @click="toggleGroup(group)"
                                >
                                    <span class="node-face absolute inset-0 flex items-center justify-center bg-green-500">
                                        <Check class="h-2/5 w-2/5 text-white" :stroke-width="3.5" />
                                    </span>
                                    <!-- Desafio publicado depois que a pessoa passou por aqui: fica por fazer, sem travar -->
                                    <span
                                        v-if="group.challenge.state === 'available'"
                                        class="challenge-dot absolute flex items-center justify-center rounded-full"
                                        aria-hidden="true"
                                    >
                                        <BookOpenCheck class="h-3.5 w-3.5" :stroke-width="2.5" />
                                    </span>
                                </button>

                                <!-- Quadrado bloqueado -->
                                <div
                                    v-else
                                    class="node node-locked absolute"
                                    :style="{
                                        left: `${trail.points[gi].x}px`,
                                        top: `${trail.points[gi].y}px`,
                                        width: `${nodeSize}px`,
                                        height: `${nodeSize}px`,
                                    }"
                                    aria-label="Bloqueado"
                                >
                                    <span class="node-face absolute inset-0 flex items-center justify-center bg-gray-200 dark:bg-gray-700">
                                        <Lock class="h-1/3 w-1/3 text-gray-400 dark:text-gray-500" :stroke-width="2.5" />
                                    </span>
                                </div>

                                <!-- Fases do quadrado concluído -->
                                <template v-if="openGroupId === group.id">
                                    <div class="fixed inset-0 z-20" @click="openGroupId = null" />
                                    <div
                                        class="section-card absolute left-0 right-0 z-30 rounded-2xl border-2 border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-800"
                                        :style="{ top: `${trail.points[gi].y + nodeSize / 2 + 16}px` }"
                                    >
                                        <Link
                                            v-for="(phase, pi) in group.phases"
                                            :key="phase.id"
                                            :href="route('beta.play.preview.fichamento.play')"
                                            class="flex items-center justify-between rounded-xl px-3 py-2.5 text-sm font-bold text-gray-800 hover:bg-gray-100 dark:text-gray-100 dark:hover:bg-gray-700"
                                        >
                                            <span>Fase {{ pi + 1 }}</span>
                                            <span class="flex items-center gap-1.5 text-green-600 dark:text-green-400">
                                                <RotateCcw class="h-4 w-4" />
                                                Revisar
                                            </span>
                                        </Link>
                                        <!-- O desafio é o último passo do quadrado -->
                                        <Link
                                            v-if="hasChallenge(group)"
                                            :href="route('beta.play.checkpoint', { checkpoint: group.challenge.key })"
                                            class="flex items-center justify-between rounded-xl px-3 py-2.5 text-sm font-bold text-gray-800 hover:bg-gray-100 dark:text-gray-100 dark:hover:bg-gray-700"
                                        >
                                            <span>Desafio: resumo e {{ plural(group.challenge.questions, 'questão', 'questões') }}</span>
                                            <span
                                                v-if="group.challenge.state === 'complete'"
                                                class="flex items-center gap-1.5 text-green-600 dark:text-green-400"
                                            >
                                                <RotateCcw class="h-4 w-4" />
                                                Revisar
                                            </span>
                                            <span v-else class="flex items-center gap-1.5 text-brand-soft-ink dark:text-brand">
                                                <BookOpenCheck class="h-4 w-4" />
                                                Fazer
                                            </span>
                                        </Link>
                                    </div>
                                </template>
                            </template>

                            <!-- Dia da prova: fase paralela, ligada ao último quadrado da etapa por um pontilhado -->
                            <template v-for="ex in trail.exams" :key="`exam-${ex.index}`">
                                <button
                                    type="button"
                                    class="node exam absolute"
                                    :class="`exam-${ex.exam.state}`"
                                    :style="{
                                        left: `${ex.point.x}px`,
                                        top: `${ex.point.y}px`,
                                        width: `${nodeSize}px`,
                                        height: `${nodeSize}px`,
                                    }"
                                    :aria-label="`Dia da prova da etapa ${ex.section.number}`"
                                    :aria-expanded="openExam === ex.index"
                                    @click="toggleExam(ex.index)"
                                >
                                    <span class="node-face absolute inset-0 flex items-center justify-center">
                                        <Timer class="h-2/5 w-2/5" :stroke-width="2.5" />
                                    </span>
                                </button>

                                <template v-if="openExam === ex.index">
                                    <div class="fixed inset-0 z-20" @click="openExam = null" />
                                    <div
                                        class="section-card absolute left-0 right-0 z-30 rounded-2xl border-2 border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-800"
                                        :style="{ top: `${ex.point.y + nodeSize / 2 + 18}px` }"
                                    >
                                        <span
                                            class="absolute -top-[9px] h-4 w-4 rotate-45 border-l-2 border-t-2 border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-800"
                                            :style="{ left: `${ex.point.x - 8}px` }"
                                        />
                                        <p class="text-lg font-bold text-gray-900 dark:text-white">Dia da prova</p>
                                        <p class="mt-1 text-sm leading-relaxed text-gray-500 dark:text-gray-400">
                                            {{ examText(ex.exam) }}
                                        </p>
                                        <p v-if="ex.exam.state === 'complete'" class="mt-2 text-sm font-bold text-green-600 dark:text-green-400">
                                            Seu melhor resultado: {{ ex.exam.best_correct }} de {{ plural(ex.exam.questions, 'acerto', 'acertos') }}
                                        </p>

                                        <GameButton
                                            v-if="ex.exam.state === 'locked' || ex.exam.state === 'empty' || !ex.exam.key"
                                            variant="white"
                                            size="lg"
                                            class="mt-4 w-full"
                                            disabled
                                        >
                                            {{ ex.exam.state === 'locked' ? 'Bloqueado' : 'Sem questões ainda' }}
                                        </GameButton>
                                        <GameButton
                                            v-else
                                            :variant="ex.exam.state === 'complete' && !ex.exam.in_progress ? 'second' : 'premium'"
                                            size="lg"
                                            class="mt-4 w-full"
                                            :href="route('beta.play.exam', { exam: ex.exam.key })"
                                        >
                                            {{
                                                ex.exam.in_progress
                                                    ? 'Continuar a prova'
                                                    : ex.exam.state === 'complete'
                                                      ? 'Fazer de novo'
                                                      : 'Abrir a prova'
                                            }}
                                        </GameButton>
                                    </div>
                                </template>
                            </template>

                            <!-- Fichamento: bolinha na paralela, sem caminho, com os fichamentos das fases de lei seca da etapa -->
                            <template v-for="fi in trail.fichamentos" :key="`fich-${fi.index}`">
                                <button
                                    type="button"
                                    class="node fich absolute"
                                    :class="`fich-${fi.fichamento.state}`"
                                    :style="{
                                        left: `${fi.point.x}px`,
                                        top: `${fi.point.y}px`,
                                        width: `${nodeSize}px`,
                                        height: `${nodeSize}px`,
                                    }"
                                    :aria-label="`Fichamento da etapa ${fi.section.number}`"
                                    :aria-expanded="openFichamento === fi.index"
                                    @click="toggleFichamento(fi.index)"
                                >
                                    <span class="node-face absolute inset-0 flex items-center justify-center">
                                        <template v-if="showRing(fi.fichamento)">
                                            <svg class="absolute h-[78%] w-[78%]" viewBox="0 0 80 80">
                                                <circle cx="40" cy="40" :r="RING_RADIUS" fill="none" stroke-width="7" class="fich-ring-track" />
                                                <circle
                                                    cx="40"
                                                    cy="40"
                                                    :r="RING_RADIUS"
                                                    fill="none"
                                                    stroke-width="7"
                                                    stroke-linecap="round"
                                                    class="fich-ring"
                                                    :stroke-dasharray="ringCircumference"
                                                    :stroke-dashoffset="fichamentoRingOffset(fi.fichamento)"
                                                    transform="rotate(-90 40 40)"
                                                />
                                            </svg>
                                            <span class="relative font-bold" :style="{ fontSize: `${unit * 0.3}px` }">
                                                {{ fi.fichamento.done }}/{{ fi.fichamento.released }}
                                            </span>
                                        </template>
                                        <Check v-else-if="fi.fichamento.state === 'complete'" class="h-2/5 w-2/5" :stroke-width="3.5" />
                                        <NotebookPen v-else class="h-2/5 w-2/5" :stroke-width="2.5" />
                                    </span>
                                </button>

                                <template v-if="openFichamento === fi.index">
                                    <div class="fixed inset-0 z-20" @click="openFichamento = null" />
                                    <div
                                        class="section-card absolute left-0 right-0 z-30 rounded-2xl border-2 border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-800"
                                        :style="{ top: `${fi.point.y + nodeSize / 2 + 18}px` }"
                                    >
                                        <span
                                            class="absolute -top-[9px] h-4 w-4 rotate-45 border-l-2 border-t-2 border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-800"
                                            :style="{ left: `${fi.point.x - 8}px` }"
                                        />
                                        <p class="text-lg font-bold text-gray-900 dark:text-white">Fichamento</p>
                                        <p class="mt-1 text-sm leading-relaxed text-gray-500 dark:text-gray-400">
                                            {{ fichamentoText(fi.fichamento) }}
                                        </p>
                                        <p v-if="fi.fichamento.state !== 'locked'" class="mt-2 text-sm font-bold text-gray-700 dark:text-gray-300">
                                            {{ fi.fichamento.done }} de {{ fi.fichamento.total }} feitos nesta etapa
                                        </p>

                                        <GameButton
                                            v-if="fi.fichamento.state === 'open' && fi.fichamento.target"
                                            variant="main"
                                            size="lg"
                                            class="mt-4 w-full"
                                            :href="fichamentoHref(fi.fichamento.target, fi.section)"
                                        >
                                            Fazer o fichamento
                                        </GameButton>
                                        <GameButton v-else variant="white" size="lg" class="mt-4 w-full" disabled>
                                            {{
                                                fi.fichamento.state === 'locked'
                                                    ? 'Bloqueado'
                                                    : fi.fichamento.state === 'complete'
                                                      ? 'Etapa fichada'
                                                      : 'Em dia'
                                            }}
                                        </GameButton>
                                    </div>
                                </template>
                            </template>
                        </div>
                    </template>

                    <button v-if="hasMoreBelow" type="button" class="mz-btn mz-sm mz-outline mt-2 flex w-full" @click="loadMore('below')">
                        Ver mais trechos
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
/* Cartões com a "borda de baixo" sólida, como os quadrados */
.section-card {
    box-shadow: 0 4px 0 0 theme('colors.gray.200');
}
.dark .section-card {
    box-shadow: 0 4px 0 0 theme('colors.gray.700');
}

/* Parado no topo, o cartão cobre a fresta acima dele para a trilha não aparecer ali */
.section-sticky {
    box-shadow:
        0 4px 0 0 theme('colors.gray.200'),
        0 -12px 0 0 hsl(var(--background));
}
.dark .section-sticky {
    box-shadow:
        0 4px 0 0 theme('colors.gray.700'),
        0 -12px 0 0 hsl(var(--background));
}

.node {
    transform: translate(-50%, -50%);
    z-index: 10;
}

.node-face {
    border-radius: 24%;
}

/* Moldura do quadrado atual: pisca devagar para chamar o próximo passo */
.node-frame {
    border-color: theme('colors.blue.400');
    animation: frame-pulse 1.6s ease-in-out infinite;
}
@keyframes frame-pulse {
    0%,
    100% {
        border-color: theme('colors.blue.200');
    }
    50% {
        border-color: theme('colors.blue.500');
    }
}
.dark .node-frame {
    animation-name: frame-pulse-dark;
}
@keyframes frame-pulse-dark {
    0%,
    100% {
        border-color: theme('colors.blue.900');
    }
    50% {
        border-color: theme('colors.blue.400');
    }
}
@media (prefers-reduced-motion: reduce) {
    .node-frame {
        animation: none;
    }
}
.node-face {
    transition:
        transform 0.1s ease,
        box-shadow 0.1s ease;
}

.node-current .node-face {
    box-shadow: 0 6px 0 0 #1d4ed8;
}
.node-complete .node-face {
    box-shadow: 0 6px 0 0 #15803d;
}
.node-locked .node-face {
    box-shadow: 0 6px 0 0 theme('colors.gray.300');
}
.dark .node-locked .node-face {
    box-shadow: 0 6px 0 0 theme('colors.gray.800');
}

/* Apertar: a face desce e a borda de baixo some */
.node-current:hover .node-face,
.node-complete:hover .node-face {
    transform: translateY(2px);
}
.node-current:hover .node-face {
    box-shadow: 0 4px 0 0 #1d4ed8;
}
.node-complete:hover .node-face {
    box-shadow: 0 4px 0 0 #15803d;
}
.node-current:active .node-face,
.node-complete:active .node-face {
    transform: translateY(6px);
    box-shadow: none;
}

/* Dia da prova: mesmo tamanho e formato dos quadrados, na cor própria. A borda de baixo
   usa --edge para o hover poder encolhê-la, como nos quadrados (efeito de apertar). */
.exam .node-face {
    box-shadow: 0 6px 0 0 var(--edge);
}
.exam-available .node-face {
    --edge: theme('colors.purple.700');
    background: theme('colors.purple.500');
    color: #fff;
}
.exam-complete .node-face {
    --edge: #15803d;
    background: theme('colors.green.500');
    color: #fff;
}
.exam-locked .node-face,
.exam-empty .node-face {
    --edge: theme('colors.gray.300');
    background: theme('colors.gray.200');
    color: theme('colors.gray.400');
}
.dark .exam-locked .node-face,
.dark .exam-empty .node-face {
    --edge: theme('colors.gray.800');
    background: theme('colors.gray.700');
    color: theme('colors.gray.500');
}
.exam:hover .node-face {
    transform: translateY(2px);
    box-shadow: 0 4px 0 0 var(--edge);
}
.exam:active .node-face {
    transform: translateY(6px);
    box-shadow: none;
}

/* Fichamento: bolinha do tamanho dos quadrados, no amarelo do botão principal. Cinza até a
   primeira fase de lei seca da etapa; verde com todos feitos. */
.fich .node-face {
    border-radius: 50%;
    box-shadow: 0 6px 0 0 var(--edge);
}
.fich-open .node-face,
.fich-caught-up .node-face {
    --edge: var(--mz-brand-edge);
    background: hsl(var(--primary));
    color: hsl(var(--primary-foreground));
}
.fich-ring-track {
    stroke: var(--mz-brand-edge);
}
.fich-ring {
    stroke: hsl(var(--primary-foreground));
}
.fich-complete .node-face {
    --edge: #15803d;
    background: theme('colors.green.500');
    color: #fff;
}
.fich-locked .node-face {
    --edge: theme('colors.gray.300');
    background: theme('colors.gray.200');
    color: theme('colors.gray.400');
}
.dark .fich-locked .node-face {
    --edge: theme('colors.gray.800');
    background: theme('colors.gray.700');
    color: theme('colors.gray.500');
}
.fich:hover .node-face {
    translate: 0 2px;
    box-shadow: 0 4px 0 0 var(--edge);
}
.fich:active .node-face {
    translate: 0 6px;
    box-shadow: none;
}

/* Marca do desafio por fazer num quadrado já concluído */
.challenge-dot {
    right: -6px;
    top: -6px;
    width: 24px;
    height: 24px;
    background: hsl(var(--primary));
    color: hsl(var(--primary-foreground));
    box-shadow: 0 0 0 3px hsl(var(--background));
}
</style>

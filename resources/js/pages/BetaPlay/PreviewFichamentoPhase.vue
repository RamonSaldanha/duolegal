<script setup lang="ts">
// CONCEITO (só administradores). Uma página, dois modos:
// - "phase" (/play/previa/fichamento/fase): uma fase de lei seca fiel à de verdade
//   (BetaPlay/Phase.vue: os 10 blocos, a energia, o combo, a barra de resultado), que termina no
//   10º bloco, como hoje. Aberta pelo passo atual do mapa (?nova=1), conclui mais uma fase na
//   simulação do mapa, o que libera um fichamento na bolinha da etapa.
// - "fichamento" (/play/previa/fichamento/fichar): o que a bolinha paralela abre. O resumo curto
//   na leitura guiada e 2 anotações que continuam a frase "Sobre o conteúdo, eu aprendi que",
//   numa folha de 5 linhas, conferidas pelo verificador sem IA. Grava só no fim.
// Tudo fica no navegador: os blocos são fictícios, a energia é simulada (começa cheia, com as
// regras de config/energy.php) e nada vai para o servidor.
import ComboBurst from '@/components/beta-play/ComboBurst.vue';
import PhaseEnd from '@/components/beta-preview/PhaseEnd.vue';
import EnergyMeter from '@/components/EnergyMeter.vue';
import GuidedReading from '@/components/GuidedReading.vue';
import ActiveChallenge from '@/components/legislation-play/ActiveChallenge.vue';
import CompletedSegment from '@/components/legislation-play/CompletedSegment.vue';
import ResultBar from '@/components/ResultBar.vue';
import { NOTE_PROMPTS, PHASE_BLOCKS, SUMMARY, THEME_WORDS } from '@/components/summary-concept/content';
import { extraPhasesSaved, markFichamentoDone, saveExtraPhases } from '@/components/summary-concept/fichamento-store';
import { checkWriting, countWords, MAX_CHARS, MIN_WORDS, type WritingVerdict } from '@/lib/writing-check';
import GameButton from '@/components/ui/GameButton.vue';
import IconButton from '@/components/ui/IconButton.vue';
import Notice from '@/components/ui/Notice.vue';
import { playPhaseComplete } from '@/lib/sounds';
import type { EnergyCombo, EnergyState } from '@/types/beta-play';
import type { CompletedSegmentData, SegmentAnswer } from '@/types/legislation-play';
import { requiredCorrect } from '@/types/legislation-play';
import { Head, router, usePage } from '@inertiajs/vue3';
import { BatteryCharging, X, Zap } from 'lucide-vue-next';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { useReward } from 'vue-rewards';

interface ChallengeResult {
    segment_uuid: string;
    answers: SegmentAnswer[];
    correct_count: number;
    total_count: number;
}

const props = defineProps<{
    mode: 'phase' | 'fichamento';
    // Fase: aberta pelo passo atual (conclui mais uma na simulação do mapa)
    releases?: boolean;
    // Fichamento: de que fase ele é (o quadrado guarda os feitos)
    groupId?: number;
    section?: number;
    groupNumber?: number;
    phaseNumber?: number;
}>();

const LEGISLATION_TITLE = 'Código Civil (2002)';
const PHASE_NUMBER = 2;
const PHASES_PER_GROUP = 4;
const isFichamento = props.mode === 'fichamento';

// XP do fichamento (sugestão do plano): a leitura vale mais, cada anotação vale pouco
const FICHAMENTO_XP = { reading: 20, note: 5 };
// Energia do fichamento: 1 por passo (o resumo e 2 anotações) e +5 na primeira conclusão
const FICHAMENTO_ENERGY = { step: 1, reward: 5 };

const page = usePage();
const isSubscriber = computed(() => Boolean((page.props.auth.user as { has_infinite_lives?: boolean }).has_infinite_lives));

type Stage = 'playing' | 'summary' | 'notes' | 'done';
const stage = ref<Stage>(isFichamento ? 'summary' : 'playing');

/* ---------- Os blocos: como na fase de verdade ---------- */

const queue = ref([...PHASE_BLOCKS]);
const passed = ref<Record<string, ChallengeResult>>({});
const attempt = ref(0);
const lastResult = ref<(ChallengeResult & { passed: boolean }) | null>(null);
const showExitConfirm = ref(false);

const gapsAnswered = ref(0);
const gapsCorrect = ref(0);

const total = PHASE_BLOCKS.length;
const active = computed(() => (stage.value === 'playing' ? (queue.value[0] ?? null) : null));
const passedCount = computed(() => Object.keys(passed.value).length);
const accuracy = computed(() => (gapsAnswered.value > 0 ? Math.round((gapsCorrect.value / gapsAnswered.value) * 100) : 100));
const wrongAnswers = computed(() => lastResult.value?.answers.filter((a) => !a.is_correct) ?? []);

const blocksAbove = computed((): CompletedSegmentData[] => {
    const index = active.value ? PHASE_BLOCKS.findIndex((block) => block.uuid === active.value!.uuid) : PHASE_BLOCKS.length;
    return PHASE_BLOCKS.slice(0, index).map((block) => {
        const result = passed.value[block.uuid];
        return { ...block, answers: result?.answers ?? null, is_completed: !!result, best_score: 100 };
    });
});

/* ---------- Energia simulada (as regras de config/energy.php, fase nova) ---------- */

const ENERGY = { correct: 1, wrong: 2, comboEvery: 3, comboGain: 1, subscriberComboXp: 5 };
// O fichamento começa como quem acabou de jogar uma fase com a barra cheia (25 - 7)
const energy = ref<EnergyState>({ value: isFichamento ? 18 : 25, max: 25, next_at: null, infinite: isSubscriber.value });
const combo = ref<EnergyCombo | null>(null);
let comboEnergy: number | null = null;
let streak = 0;
const combos = ref(0);
const outOfEnergy = ref(false);

function spendEnergy(correct: boolean) {
    combo.value = null;
    streak = correct ? streak + 1 : 0;
    const closesCombo = correct && streak % ENERGY.comboEvery === 0;

    if (energy.value.infinite) {
        // Quem assina não gasta; o combo vale XP, pago no fim
        if (closesCombo) {
            combos.value++;
            combo.value = { streak, gained: 0, xp: ENERGY.subscriberComboXp };
        }
        return;
    }

    const after = Math.max(0, energy.value.value - (correct ? ENERGY.correct : ENERGY.wrong));
    if (closesCombo && after > 0) {
        // A energia do combo só entra quando o raiozinho chega na bateria
        comboEnergy = Math.min(energy.value.max, after + ENERGY.comboGain);
        combo.value = { streak, gained: ENERGY.comboGain, xp: 0 };
    }
    energy.value = { ...energy.value, value: after };
    outOfEnergy.value = after === 0 && queue.value.length > (correct ? 1 : 0);
}

function comboArrived() {
    if (comboEnergy !== null) energy.value = { ...energy.value, value: comboEnergy };
    comboEnergy = null;
}

/* ---------- Rolagem: o desafio inteiro à vista ---------- */

const scrollContainerRef = ref<HTMLElement | null>(null);
const activeRef = ref<HTMLElement | null>(null);
let resizeObserver: ResizeObserver | null = null;

function showActive() {
    const container = scrollContainerRef.value;
    const element = activeRef.value;
    if (!container || !element || stage.value !== 'playing') return;
    const box = container.getBoundingClientRect();
    const rect = element.getBoundingClientRect();
    const delta = rect.height > box.height ? rect.top - box.top : rect.bottom - box.bottom;
    container.scrollTop += delta;
}

function handleSubmit(data: ChallengeResult) {
    const isPass = data.correct_count >= requiredCorrect(data.total_count);
    gapsAnswered.value += data.total_count;
    gapsCorrect.value += data.correct_count;
    lastResult.value = { ...data, passed: isPass };
    nextTick(showActive);
    if (isPass) passed.value[data.segment_uuid] = data;
    spendEnergy(isPass);
}

async function next() {
    if (!lastResult.value) return;
    if (outOfEnergy.value) {
        backToMap();
        return;
    }
    if (lastResult.value.passed) queue.value.shift();
    lastResult.value = null;
    attempt.value++;

    if (queue.value.length === 0) {
        // A fase de lei seca termina aqui, como hoje; o fichamento fica na bolinha da etapa
        await finish();
        return;
    }
    await nextTick();
    showActive();
}

async function goTo(next: Stage) {
    stage.value = next;
    await nextTick();
    scrollContainerRef.value?.scrollTo({ top: 0 });
}

/* ---------- Fichamento: o resumo curto, na leitura guiada ---------- */

const summaryRead = ref(false);
const summaryProgress = ref(0);
const summaryConfirmed = ref(false);

/* ---------- Fichamento: as 2 anotações ---------- */

// A folha tem 5 linhas. A frase começa na primeira e a pessoa continua: precisa de pelo menos
// MIN_WORDS palavras e pode ir até o fim da folha. As linhas são as de verdade, medidas na tela:
// a folha tem largura fixa (22rem) para caber o mesmo tanto em qualquer aparelho.
const LINE_PX = 40;
const PAGE_LINES = 5;

const noteIndex = ref(0);
const notes = ref<string[]>(NOTE_PROMPTS.map(() => ''));
const note = computed({
    get: () => notes.value[noteIndex.value],
    set: (value: string) => (notes.value[noteIndex.value] = value),
});
const verdict = ref<WritingVerdict | null>(null);
const words = computed(() => countWords(note.value));
const noteSaved = ref(false);
const isLastNote = computed(() => noteIndex.value === NOTE_PROMPTS.length - 1);
const live = computed(() => checkWriting(note.value, THEME_WORDS));

const sentenceRef = ref<HTMLElement | null>(null);
const editableRef = ref<HTMLElement | null>(null);
const usedLines = ref(1);
let sentenceObserver: ResizeObserver | null = null;

function measureLines() {
    if (sentenceRef.value) usedLines.value = Math.max(1, Math.round(sentenceRef.value.offsetHeight / LINE_PX));
}

watch(sentenceRef, (element) => {
    sentenceObserver?.disconnect();
    if (!element) return;
    sentenceObserver = new ResizeObserver(measureLines);
    sentenceObserver.observe(element);
});

const meter = computed(() => {
    if (words.value < MIN_WORDS) return `${words.value} de ${MIN_WORDS} palavras`;
    if (usedLines.value >= PAGE_LINES) return 'Chegou ao fim da folha. Pode anotar.';
    return `${words.value} palavras. Pode anotar.`;
});

function caretToEnd(element: HTMLElement) {
    const range = document.createRange();
    range.selectNodeContents(element);
    range.collapse(false);
    const selection = window.getSelection();
    selection?.removeAllRanges();
    selection?.addRange(range);
}

// Tocar em qualquer lugar da folha leva o cursor para o fim do que já foi escrito
function focusNote(event: MouseEvent) {
    const element = editableRef.value;
    if (!element || noteSaved.value || event.target === element) return;
    element.focus();
    caretToEnd(element);
}

function onNoteInput() {
    const element = editableRef.value;
    if (!element) return;
    let text = (element.textContent ?? '').replace(/\s*\n\s*/g, ' ');
    if (text.length > MAX_CHARS) text = text.slice(0, MAX_CHARS);
    if (text !== element.textContent) {
        element.textContent = text;
        caretToEnd(element);
    }
    // Passou da quarta linha: o que foi digitado não entra
    if (sentenceRef.value && Math.round(sentenceRef.value.offsetHeight / LINE_PX) > PAGE_LINES) {
        element.textContent = note.value;
        caretToEnd(element);
        return;
    }
    // O navegador deixa um <br> quando tudo é apagado, e aí a dica "escreva aqui" não volta
    if (text === '' && element.innerHTML !== '') element.innerHTML = '';
    note.value = text;
    verdict.value = null;
    measureLines();
}

function saveNote() {
    measureLines();
    verdict.value = checkWriting(note.value, THEME_WORDS);
    if (verdict.value.ok) {
        noteSaved.value = true;
        editableRef.value?.blur();
        spendFichamentoStep();
    }
}

/* ---------- Energia do fichamento: 1 por passo, +5 no fim ---------- */

function changeEnergy(delta: number) {
    if (energy.value.infinite) return;
    energy.value = { ...energy.value, value: Math.max(0, Math.min(energy.value.max, energy.value.value + delta)) };
}
function spendFichamentoStep() {
    changeEnergy(-FICHAMENTO_ENERGY.step);
}
watch(summaryConfirmed, (confirmed) => {
    if (confirmed && isFichamento) spendFichamentoStep();
});

const errorMessage = computed(() => (verdict.value && !verdict.value.ok ? verdict.value.message : null));

async function nextNote() {
    if (isLastNote.value) {
        await finish();
        return;
    }
    noteIndex.value++;
    noteSaved.value = false;
    verdict.value = null;
    usedLines.value = 1;
    await nextTick();
    editableRef.value?.focus();
}

/* ---------- Andamento e fim ---------- */

// A barra da fase conta os 10 blocos; a do fichamento, o resumo e as 2 anotações
const TOTAL_STEPS = isFichamento ? 1 + NOTE_PROMPTS.length : total;
const stepsDone = computed(() => (isFichamento ? (summaryConfirmed.value ? 1 : 0) + noteIndex.value + (noteSaved.value ? 1 : 0) : passedCount.value));
const progressPercent = computed(() => (stepsDone.value / TOTAL_STEPS) * 100);
const kicker = computed(() => {
    if (!isFichamento) return `${LEGISLATION_TITLE} · Passo ${PHASE_NUMBER} de ${PHASES_PER_GROUP}`;
    const base = `${LEGISLATION_TITLE} · Etapa ${props.section ?? 1} · Quadrado ${props.groupNumber ?? 1}, fase ${props.phaseNumber ?? 1}`;
    if (stage.value === 'summary') return `${base} · Resumo`;
    return `${base} · Anotação ${noteIndex.value + 1} de ${NOTE_PROMPTS.length}`;
});

// O XP da fase é o de hoje: por bloco, max(10, lacunas x 5). O combo de quem assina vale 5, no
// máximo um a cada 3 blocos.
const comboXp = computed(() => Math.min(combos.value, Math.floor(total / ENERGY.comboEvery)) * ENERGY.subscriberComboXp);
const xpGained = computed(() =>
    isFichamento
        ? FICHAMENTO_XP.reading + FICHAMENTO_XP.note * NOTE_PROMPTS.length
        : PHASE_BLOCKS.reduce((sum, block) => sum + Math.max(10, block.total_gaps * 5), 0) + comboXp.value,
);

const { reward: confettiReward } = useReward('beta-confetti', 'confetti', { lifetime: 300, elementCount: 100, spread: 90 });

async function finish() {
    // O que o servidor gravaria no fim: a fase concluída ou o fichamento com as 2 anotações
    if (isFichamento && props.groupId) markFichamentoDone(props.groupId);
    // O +5 entra no fim (no servidor, os 3 e os 5 vão juntos na gravação) e aparece na comemoração
    if (isFichamento) changeEnergy(FICHAMENTO_ENERGY.reward);
    if (!isFichamento && props.releases) saveExtraPhases(extraPhasesSaved() + 1);
    stage.value = 'done';
    await nextTick();
    confettiReward();
    playPhaseComplete();
}

let leaving = false;

function exit() {
    const started = isFichamento ? summaryProgress.value > 0 || summaryConfirmed.value : passedCount.value + gapsAnswered.value > 0;
    if (stage.value !== 'done' && started) {
        showExitConfirm.value = true;
        return;
    }
    backToMap();
}

function backToMap() {
    leaving = true;
    router.visit(route('beta.play.preview.fichamento'));
}

function warnBeforeUnload(event: BeforeUnloadEvent) {
    const started = isFichamento ? summaryConfirmed.value : gapsAnswered.value > 0;
    if (!leaving && stage.value !== 'done' && started) event.preventDefault();
}

onMounted(async () => {
    window.addEventListener('beforeunload', warnBeforeUnload);
    await nextTick();
    showActive();
    if (scrollContainerRef.value) {
        resizeObserver = new ResizeObserver(() => showActive());
        resizeObserver.observe(scrollContainerRef.value);
    }
});

onUnmounted(() => {
    window.removeEventListener('beforeunload', warnBeforeUnload);
    resizeObserver?.disconnect();
    sentenceObserver?.disconnect();
});
</script>

<template>
    <Head :title="LEGISLATION_TITLE" />

    <div class="flex h-dvh w-full flex-col overflow-hidden bg-white dark:bg-gray-900">
        <span id="beta-confetti" class="pointer-events-none fixed left-1/2 top-1/2 z-[100]"></span>

        <!-- ===== Fim da fase ===== -->
        <PhaseEnd
            v-if="stage === 'done' && isFichamento"
            title="Fichamento"
            mark="feito!"
            :premium="isSubscriber"
            :count="NOTE_PROMPTS.length"
            count-label="Anotações"
            :xp="xpGained"
            :energy="isSubscriber ? undefined : FICHAMENTO_ENERGY.reward"
            @done="backToMap"
        />
        <PhaseEnd
            v-else-if="stage === 'done'"
            title="Fase"
            mark="concluída!"
            :premium="isSubscriber"
            :count="total"
            count-label="Desafios"
            :xp="xpGained"
            :combo-xp="comboXp"
            :accuracy="accuracy"
            @done="backToMap"
        />

        <template v-else>
            <!-- Topo: sair, progresso da fase, energia -->
            <div class="shrink-0 px-3 pt-4 md:px-4">
                <div class="mx-auto flex w-full items-center gap-3 sm:w-[95%] lg:w-[50rem]">
                    <IconButton :label="isFichamento ? 'Sair do fichamento' : 'Sair da fase'" class="-ml-2 shrink-0" @click="exit">
                        <X class="h-6 w-6" />
                    </IconButton>
                    <div class="h-3 flex-1 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
                        <div class="h-full rounded-full bg-green-500 transition-all duration-500" :style="{ width: `${progressPercent}%` }" />
                    </div>
                    <EnergyMeter :energy="energy" />
                    <!-- O fichamento não tem acerto e erro, então não tem combo -->
                    <ComboBurst v-if="!isFichamento" :combo="combo" @arrive="comboArrived" />
                </div>
                <p class="mx-auto mt-2 w-full truncate text-xs font-medium text-gray-400 dark:text-gray-500 sm:w-[95%] lg:w-[50rem]">
                    {{ kicker }}
                </p>
            </div>

            <div class="flex min-h-0 flex-1 flex-col">
                <div ref="scrollContainerRef" class="min-h-0 flex-1 overflow-y-auto px-3 md:px-4">
                    <div class="mx-auto w-full sm:w-[95%] lg:w-[50rem]" :class="stage === 'playing' ? 'pt-4' : 'pb-10 pt-4'">
                        <!-- ===== Os 10 blocos ===== -->
                        <template v-if="stage === 'playing'">
                            <CompletedSegment v-for="block in blocksAbove" :key="block.uuid" :segment="block" show-historical />
                            <div v-if="active" ref="activeRef">
                                <ActiveChallenge
                                    :key="`${active.uuid}-${attempt}`"
                                    :segment="active"
                                    controls-target="#beta-controls"
                                    hide-result
                                    show-historical
                                    @submit="handleSubmit"
                                />
                            </div>
                        </template>

                        <!-- ===== Fichamento: o resumo curto ===== -->
                        <template v-else-if="stage === 'summary'">
                            <p class="text-sm font-bold uppercase tracking-wide text-brand-soft-ink dark:text-brand">Fichamento</p>
                            <h1 class="mt-1 text-2xl font-bold leading-snug text-gray-900 dark:text-white">{{ SUMMARY.title }}</h1>
                            <div class="mt-5">
                                <GuidedReading
                                    :html="SUMMARY.html"
                                    :scroller="scrollContainerRef"
                                    @finished="summaryRead = true"
                                    @progress="summaryProgress = $event"
                                />
                                <GameButton
                                    variant="main"
                                    size="lg"
                                    class="mt-8 w-full"
                                    :disabled="!summaryRead || summaryConfirmed"
                                    @click="summaryConfirmed = true"
                                    >Concluir</GameButton
                                >
                                <p v-if="!summaryRead" class="mt-3 text-center text-sm text-gray-500 dark:text-gray-400">
                                    <template v-if="summaryProgress > 0">
                                        Leitura em {{ Math.round(summaryProgress * 100) }}%. Rolar ou pular trechos não conta: a leitura guiada
                                        precisa passar pelo texto.
                                    </template>
                                    <template v-else>Toque em iniciar e acompanhe a leitura guiada até o fim para concluir.</template>
                                </p>
                            </div>
                        </template>

                        <!-- ===== Fichamento: as 2 anotações ===== -->
                        <template v-else>
                            <p class="text-sm font-bold uppercase tracking-wide text-brand-soft-ink dark:text-brand">Fichamento</p>
                            <h1 class="mt-1 text-2xl font-bold leading-snug text-gray-900 dark:text-white">Agora, com as suas palavras</h1>
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Continue a frase com pelo menos {{ MIN_WORDS }} palavras.</p>

                            <!-- A primeira anotação, já feita -->
                            <p v-if="noteIndex > 0" class="mt-4 text-[15px] leading-relaxed text-gray-500 dark:text-gray-400">
                                {{ NOTE_PROMPTS[0] }} {{ notes[0] }}
                            </p>

                            <!-- A folha: 4 linhas, a frase começa na primeira e a pessoa continua -->
                            <div class="relative mt-6 w-full max-w-[22rem] cursor-text pl-5" @click="focusNote">
                                <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                                    <div class="note-margin absolute bottom-0 left-0 top-0 w-0.5" />
                                    <div
                                        v-for="n in PAGE_LINES"
                                        :key="n"
                                        class="note-rule absolute -left-3 right-0 h-px"
                                        :style="{ top: `${n * LINE_PX - 1}px` }"
                                    />
                                </div>
                                <div class="note-page relative" :style="{ lineHeight: `${LINE_PX}px`, height: `${PAGE_LINES * LINE_PX}px` }">
                                    <p ref="sentenceRef">
                                        <span class="font-bold text-gray-900 dark:text-white">{{ NOTE_PROMPTS[noteIndex] }}</span
                                        >{{ ' '
                                        }}<span
                                            :key="noteIndex"
                                            ref="editableRef"
                                            class="note-input text-gray-900 outline-none dark:text-white"
                                            :contenteditable="noteSaved ? 'false' : 'plaintext-only'"
                                            role="textbox"
                                            aria-multiline="true"
                                            :aria-label="NOTE_PROMPTS[noteIndex]"
                                            spellcheck="true"
                                            @input="onNoteInput"
                                            @keydown.enter.prevent
                                        />
                                    </p>
                                </div>
                            </div>
                            <p
                                class="mt-2 text-sm"
                                :class="words >= MIN_WORDS ? 'text-green-600 dark:text-green-400' : 'text-gray-500 dark:text-gray-400'"
                            >
                                {{ meter }}
                            </p>

                            <Notice v-if="errorMessage" short class="mt-3">{{ errorMessage }}</Notice>
                        </template>
                    </div>
                </div>

                <!-- Blocos: palavras e Verificar (teleport), depois o resultado -->
                <div
                    v-if="stage === 'playing'"
                    v-show="!lastResult"
                    class="shrink-0 border-t-2 border-gray-200 px-3 pb-[max(1.25rem,env(safe-area-inset-bottom))] dark:border-gray-800 md:px-4"
                >
                    <div class="mx-auto w-full sm:w-[95%] lg:w-[50rem]">
                        <div id="beta-controls" />
                    </div>
                </div>

                <ResultBar
                    v-if="stage === 'playing' && lastResult"
                    :correct="lastResult.passed"
                    :button-label="outOfEnergy ? 'Sair' : lastResult.passed ? 'Continuar' : 'Tentar de novo'"
                    @continue="next"
                >
                    <p v-if="combo" class="mb-1 flex items-center gap-1 font-bold">
                        Sequência de {{ combo.streak }}!
                        <span v-if="combo.xp > 0" class="combo-xp" data-combo-xp><Zap class="h-4 w-4 fill-current" /> +{{ combo.xp }} XP</span>
                        <template v-else-if="combo.gained > 0"> <BatteryCharging class="h-4 w-4" /> +{{ combo.gained }} </template>
                    </p>
                    <p v-if="outOfEnergy" class="mb-1 font-bold">Sua energia acabou. Esta fase vai recomeçar.</p>
                    <p v-if="lastResult.answers.length > 0">
                        {{ lastResult.answers.length - wrongAnswers.length }} de {{ lastResult.answers.length }} corretas
                    </p>
                    <template v-if="wrongAnswers.length > 0">
                        <p class="mt-2 font-bold">Resposta correta:</p>
                        <p v-for="answer in wrongAnswers" :key="answer.gap_order" class="mt-1">
                            <span class="line-through opacity-70">{{ answer.user_word }}</span>
                            <span class="mx-1.5">→</span>
                            <span class="font-bold">{{ answer.correct_word }}</span>
                        </p>
                    </template>
                </ResultBar>

                <ResultBar v-if="stage === 'summary' && summaryConfirmed" correct title="Resumo lido!" @continue="goTo('notes')" />

                <div
                    v-if="stage === 'notes' && !noteSaved"
                    class="shrink-0 border-t-2 border-gray-100 px-3 pb-[max(1.25rem,env(safe-area-inset-bottom))] pt-4 dark:border-gray-800 md:px-4"
                >
                    <div class="mx-auto w-full sm:w-[95%] lg:w-[50rem]">
                        <GameButton variant="main" size="lg" class="w-full" :disabled="note.trim().length === 0" @click="saveNote">Anotar</GameButton>
                    </div>
                </div>

                <ResultBar
                    v-if="stage === 'notes' && noteSaved"
                    :key="noteIndex"
                    correct
                    :title="isLastNote ? 'Fichamento feito!' : `Anotação ${noteIndex + 1} de ${NOTE_PROMPTS.length} guardada`"
                    :button-label="isLastNote ? 'Concluir o fichamento' : 'Próxima anotação'"
                    @continue="nextNote"
                >
                    <p v-if="live.themeWords.length">Você usou: {{ live.themeWords.join(', ') }}.</p>
                </ResultBar>
            </div>
        </template>

        <!-- Confirmação de saída -->
        <div v-if="showExitConfirm" class="fixed inset-0 z-[150] flex items-end justify-center bg-black/50 p-4 sm:items-center">
            <div class="w-full max-w-sm rounded-2xl bg-white p-5 dark:bg-gray-800">
                <h2 class="text-lg font-bold text-gray-900 dark:text-white">{{ isFichamento ? 'Sair do fichamento?' : 'Sair da fase?' }}</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{
                        isFichamento
                            ? 'O fichamento só é guardado no fim, com as duas anotações. Se sair agora, ele recomeça do resumo.'
                            : `O progresso só é guardado quando você termina os ${total} desafios. Se sair agora, vai recomeçar a fase.`
                    }}
                </p>
                <div class="mt-5 flex flex-col gap-3">
                    <GameButton variant="purple" class="w-full" @click="showExitConfirm = false">{{
                        isFichamento ? 'Continuar o fichamento' : 'Continuar jogando'
                    }}</GameButton>
                    <GameButton variant="white" class="w-full" @click="backToMap">Sair mesmo assim</GameButton>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.note-page {
    font-size: 1.1875rem;
}
.note-rule {
    background-color: theme('colors.gray.200');
}
.note-margin {
    background-color: theme('colors.red.200');
}
.dark .note-rule {
    background-color: theme('colors.gray.700');
}
.dark .note-margin {
    background-color: theme('colors.red.900');
}
.note-input {
    caret-color: theme('colors.blue.500');
    white-space: pre-wrap;
}
.note-input:empty::before {
    content: 'escreva aqui...';
    color: theme('colors.gray.400');
    pointer-events: none;
}
</style>

<script setup lang="ts">
// Fichamento (/play/fichamento/{uuid}): o que a bolinha paralela de cada etapa abre. O resumo
// curto de uma fase de lei seca já concluída, na leitura guiada, e 2 anotações que continuam a
// frase "Sobre o conteúdo, eu aprendi que", numa folha pautada de 5 linhas. A tela confere cada
// anotação na hora (lib/writing-check.ts); o servidor confere de novo e grava tudo no fim (sair
// no meio não grava nada). A bateria desce 1 por passo para mostrar o custo, mas a energia só é
// cobrada no fim, junto com o prêmio. Ver FichamentoController.
import PhaseEnd from '@/components/beta-preview/PhaseEnd.vue';
import EnergyMeter from '@/components/EnergyMeter.vue';
import GuidedReading from '@/components/GuidedReading.vue';
import ResultBar from '@/components/ResultBar.vue';
import GameButton from '@/components/ui/GameButton.vue';
import IconButton from '@/components/ui/IconButton.vue';
import Notice from '@/components/ui/Notice.vue';
import { playPhaseComplete } from '@/lib/sounds';
import { checkWriting, countWords, type WritingVerdict } from '@/lib/writing-check';
import type { EnergyState, FichamentoData } from '@/types/beta-play';
import type { DisciplineLevelUp } from '@/types/legislation-play';
import { Head, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { X } from 'lucide-vue-next';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { useReward } from 'vue-rewards';

interface FinishResponse {
    xp_gained: number;
    energy_gained: number;
    discipline_level_up: DisciplineLevelUp | null;
    user: { xp: number; energy: EnergyState };
}

const props = defineProps<{
    fichamento: FichamentoData;
    notes: { prompts: string[]; min_words: number; max_chars: number };
    xp: { reading: number; note: number };
    energy: EnergyState;
    energy_cost: number;
    energy_reward: number;
}>();

const page = usePage();
const authUser = computed(() => page.props.auth.user as { xp: number; energy?: EnergyState | null; has_infinite_lives?: boolean });
const isSubscriber = computed(() => Boolean(authUser.value.has_infinite_lives));

type Stage = 'summary' | 'notes' | 'done';
const stage = ref<Stage>('summary');
const showExitConfirm = ref(false);
const scrollContainerRef = ref<HTMLElement | null>(null);

const prompts = props.notes.prompts;
const MIN_WORDS = props.notes.min_words;
const MAX_CHARS = props.notes.max_chars;

/* ---------- Energia: a bateria desce 1 por passo (a cobrança de verdade é no fim) ---------- */

const energy = ref<EnergyState>({ ...props.energy });
const STEP_COST = props.energy_cost / (1 + prompts.length);

function spendStep() {
    if (energy.value.infinite) return;
    energy.value = { ...energy.value, value: Math.max(0, energy.value.value - STEP_COST) };
}

function setEnergy(value: EnergyState) {
    energy.value = value;
    if (authUser.value.energy) authUser.value.energy = value;
}

/* ---------- O resumo curto, na leitura guiada ---------- */

const summaryRead = ref(false);
const summaryProgress = ref(0);
const summaryConfirmed = ref(false);

function confirmSummary() {
    summaryConfirmed.value = true;
    spendStep();
}

async function goToNotes() {
    stage.value = 'notes';
    await nextTick();
    scrollContainerRef.value?.scrollTo({ top: 0 });
}

/* ---------- As 2 anotações ---------- */

// A folha tem 5 linhas. A frase começa na primeira e a pessoa continua: precisa de pelo menos
// MIN_WORDS palavras e pode ir até o fim da folha. As linhas são as de verdade, medidas na tela:
// a folha tem largura fixa (22rem) para caber o mesmo tanto em qualquer aparelho.
const LINE_PX = 40;
const PAGE_LINES = 5;

const noteIndex = ref(0);
const written = ref<string[]>(prompts.map(() => ''));
const note = computed({
    get: () => written.value[noteIndex.value],
    set: (value: string) => (written.value[noteIndex.value] = value),
});
const verdict = ref<WritingVerdict | null>(null);
const serverError = ref<string | null>(null);
const words = computed(() => countWords(note.value));
const noteSaved = ref(false);
const isLastNote = computed(() => noteIndex.value === prompts.length - 1);
const live = computed(() => checkWriting(note.value, props.fichamento.theme_words));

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
    // Passou da última linha: o que foi digitado não entra
    if (sentenceRef.value && Math.round(sentenceRef.value.offsetHeight / LINE_PX) > PAGE_LINES) {
        element.textContent = note.value;
        caretToEnd(element);
        return;
    }
    // O navegador deixa um <br> quando tudo é apagado, e aí a dica "escreva aqui" não volta
    if (text === '' && element.innerHTML !== '') element.innerHTML = '';
    note.value = text;
    verdict.value = null;
    serverError.value = null;
    measureLines();
}

function saveNote() {
    measureLines();
    verdict.value = checkWriting(note.value, props.fichamento.theme_words);
    if (verdict.value.ok) {
        noteSaved.value = true;
        editableRef.value?.blur();
        spendStep();
    }
}

const errorMessage = computed(() => serverError.value ?? (verdict.value && !verdict.value.ok ? verdict.value.message : null));

async function openNote(index: number) {
    noteIndex.value = index;
    noteSaved.value = false;
    verdict.value = null;
    usedLines.value = 1;
    await nextTick();
    if (editableRef.value) {
        editableRef.value.textContent = written.value[index];
        editableRef.value.focus();
        caretToEnd(editableRef.value);
    }
}

async function nextNote() {
    if (isLastNote.value) {
        await finish();
        return;
    }
    await openNote(noteIndex.value + 1);
}

/* ---------- Andamento e fim ---------- */

const TOTAL_STEPS = 1 + prompts.length;
const stepsDone = computed(() => (summaryConfirmed.value ? 1 : 0) + noteIndex.value + (noteSaved.value ? 1 : 0));
const progressPercent = computed(() => (stepsDone.value / TOTAL_STEPS) * 100);
const kicker = computed(() => {
    const f = props.fichamento;
    const base = `${f.legislation_title} · Etapa ${f.section_number} · Quadrado ${f.group_number}, fase ${f.phase_number}`;
    if (stage.value === 'summary') return `${base} · Resumo`;
    return `${base} · Anotação ${noteIndex.value + 1} de ${prompts.length}`;
});

const saving = ref(false);
const xpGained = ref(0);
const energyGained = ref(0);
const levelUp = ref<DisciplineLevelUp | null>(null);

const { reward: confettiReward } = useReward('fichamento-confetti', 'confetti', { lifetime: 300, elementCount: 100, spread: 90 });

async function finish() {
    if (saving.value) return;
    saving.value = true;
    serverError.value = null;

    try {
        const { data } = await axios.post<FinishResponse>(route('beta.play.fichamento.finish', { fichamento: props.fichamento.key }), {
            notes: written.value,
        });
        xpGained.value = data.xp_gained;
        energyGained.value = data.energy_gained;
        levelUp.value = data.discipline_level_up;
        authUser.value.xp = data.user.xp;
        setEnergy(data.user.energy);

        stage.value = 'done';
        await nextTick();
        confettiReward();
        playPhaseComplete();
    } catch (error) {
        const response = axios.isAxiosError(error) ? error.response : undefined;
        if (response?.status === 409) {
            backToMap();
            return;
        }
        // O servidor recusou uma anotação: volta para ela, com a mensagem
        const errors = (response?.status === 422 ? response.data?.errors : null) as Record<string, string[]> | null;
        const failed = errors ? Object.keys(errors).find((field) => field.startsWith('notes.')) : undefined;
        if (errors && failed) {
            await openNote(Number(failed.split('.')[1]) || 0);
            serverError.value = errors[failed][0];
        } else {
            serverError.value = 'Não deu para guardar o fichamento. Confira a conexão e tente de novo.';
        }
    } finally {
        saving.value = false;
    }
}

let leaving = false;

function exit() {
    if (stage.value !== 'done' && (summaryProgress.value > 0 || summaryConfirmed.value)) {
        showExitConfirm.value = true;
        return;
    }
    backToMap();
}

function backToMap() {
    leaving = true;
    router.visit(route('play.map'));
}

function warnBeforeUnload(event: BeforeUnloadEvent) {
    if (!leaving && stage.value !== 'done' && summaryConfirmed.value) event.preventDefault();
}

/* ---------- Teclado do celular: a tela encolhe para caber acima dele ---------- */

// No celular, o teclado cobre a parte de baixo da tela sem encolhê-la (a altura da página não
// muda). Enquanto ele está aberto, a tela passa a ter a altura da área visível, e a folha rola
// para o meio dela, com o botão Anotar logo acima do teclado.
const sheetRef = ref<HTMLElement | null>(null);
const visibleHeight = ref<number | null>(null);
let fullHeight = 0;

function fitToKeyboard() {
    const viewport = window.visualViewport;
    if (!viewport) return;
    fullHeight = Math.max(fullHeight, viewport.height);
    const open = fullHeight - viewport.height > 120;
    visibleHeight.value = open ? viewport.height : null;
    if (open) {
        window.scrollTo(0, 0);
        nextTick(() => sheetRef.value?.scrollIntoView({ block: 'center' }));
    }
}

onMounted(() => {
    window.addEventListener('beforeunload', warnBeforeUnload);
    window.visualViewport?.addEventListener('resize', fitToKeyboard);
    fullHeight = window.visualViewport?.height ?? 0;
});

onUnmounted(() => {
    window.removeEventListener('beforeunload', warnBeforeUnload);
    window.visualViewport?.removeEventListener('resize', fitToKeyboard);
    sentenceObserver?.disconnect();
});
</script>

<template>
    <Head title="Fichamento" />

    <div
        class="flex h-dvh w-full flex-col overflow-hidden bg-white dark:bg-gray-900"
        :style="visibleHeight ? { height: `${visibleHeight}px` } : undefined"
    >
        <span id="fichamento-confetti" class="pointer-events-none fixed left-1/2 top-1/2 z-[100]"></span>

        <!-- ===== Fim: o XP e a energia na comemoração ===== -->
        <PhaseEnd
            v-if="stage === 'done'"
            title="Fichamento"
            mark="feito!"
            :premium="isSubscriber"
            :count="prompts.length"
            count-label="Anotações"
            :xp="xpGained"
            :energy="energyGained > 0 ? energyGained : undefined"
            :level-up="levelUp"
            @done="backToMap"
        />

        <template v-else>
            <!-- Topo: sair, progresso do fichamento, energia -->
            <div class="shrink-0 px-3 pt-4 md:px-4">
                <div class="mx-auto flex w-full items-center gap-3 sm:w-[95%] lg:w-[50rem]">
                    <IconButton label="Sair do fichamento" class="-ml-2 shrink-0" @click="exit">
                        <X class="h-6 w-6" />
                    </IconButton>
                    <div
                        class="h-3 flex-1 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700"
                        role="progressbar"
                        :aria-valuenow="Math.round(progressPercent)"
                        aria-valuemin="0"
                        aria-valuemax="100"
                    >
                        <div class="h-full rounded-full bg-green-500 transition-all duration-500" :style="{ width: `${progressPercent}%` }" />
                    </div>
                    <EnergyMeter :energy="energy" />
                </div>
                <p class="mx-auto mt-2 w-full truncate text-xs font-medium text-gray-400 dark:text-gray-500 sm:w-[95%] lg:w-[50rem]">
                    {{ kicker }}
                </p>
            </div>

            <div class="flex min-h-0 flex-1 flex-col">
                <div ref="scrollContainerRef" class="min-h-0 flex-1 overflow-y-auto px-3 md:px-4">
                    <div class="mx-auto w-full pb-10 pt-4 sm:w-[95%] lg:w-[50rem]">
                        <!-- ===== O resumo curto ===== -->
                        <template v-if="stage === 'summary'">
                            <p class="text-sm font-bold uppercase tracking-wide text-brand-soft-ink dark:text-brand">Fichamento</p>
                            <h1 class="mt-1 text-2xl font-bold leading-snug text-gray-900 dark:text-white">{{ fichamento.title }}</h1>
                            <div class="mt-5">
                                <GuidedReading
                                    :html="fichamento.summary_html"
                                    :scroller="scrollContainerRef"
                                    @finished="summaryRead = true"
                                    @progress="summaryProgress = $event"
                                />
                                <GameButton
                                    variant="main"
                                    size="lg"
                                    class="mt-8 w-full"
                                    :disabled="!summaryRead || summaryConfirmed"
                                    @click="confirmSummary"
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

                        <!-- ===== As 2 anotações ===== -->
                        <template v-else>
                            <p class="text-sm font-bold uppercase tracking-wide text-brand-soft-ink dark:text-brand">Fichamento</p>
                            <h1 class="mt-1 text-2xl font-bold leading-snug text-gray-900 dark:text-white">Agora, com as suas palavras</h1>
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Continue a frase com pelo menos {{ MIN_WORDS }} palavras.</p>

                            <!-- A primeira anotação, já feita -->
                            <p v-if="noteIndex > 0" class="mt-4 text-[15px] leading-relaxed text-gray-500 dark:text-gray-400">
                                {{ prompts[0] }} {{ written[0] }}
                            </p>

                            <!-- A folha: a frase começa na primeira linha e a pessoa continua -->
                            <div ref="sheetRef" class="relative mt-6 w-full max-w-[22rem] cursor-text pl-5" @click="focusNote">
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
                                        <span class="font-bold text-gray-900 dark:text-white">{{ prompts[noteIndex] }}</span
                                        >{{ ' '
                                        }}<span
                                            :key="noteIndex"
                                            ref="editableRef"
                                            class="note-input text-gray-900 outline-none dark:text-white"
                                            :contenteditable="noteSaved ? 'false' : 'plaintext-only'"
                                            role="textbox"
                                            aria-multiline="true"
                                            :aria-label="prompts[noteIndex]"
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

                <ResultBar v-if="stage === 'summary' && summaryConfirmed" correct title="Resumo lido!" @continue="goToNotes" />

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
                    :title="isLastNote ? 'Fichamento feito!' : `Anotação ${noteIndex + 1} de ${prompts.length} guardada`"
                    :button-label="isLastNote ? (saving ? 'Guardando...' : 'Concluir o fichamento') : 'Próxima anotação'"
                    @continue="nextNote"
                >
                    <p v-if="live.themeWords.length">Você usou: {{ live.themeWords.join(', ') }}.</p>
                    <p v-if="isLastNote && serverError" class="mt-1 font-bold">{{ serverError }}</p>
                </ResultBar>
            </div>
        </template>

        <!-- Confirmação de saída -->
        <div v-if="showExitConfirm" class="fixed inset-0 z-[150] flex items-end justify-center bg-black/50 p-4 sm:items-center">
            <div class="w-full max-w-sm rounded-2xl bg-white p-5 dark:bg-gray-800">
                <h2 class="text-lg font-bold text-gray-900 dark:text-white">Sair do fichamento?</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    O fichamento só é guardado no fim, com as duas anotações. Se sair agora, ele recomeça do resumo, e nenhuma energia é gasta.
                </p>
                <div class="mt-5 flex flex-col gap-3">
                    <GameButton variant="purple" class="w-full" @click="showExitConfirm = false">Continuar o fichamento</GameButton>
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

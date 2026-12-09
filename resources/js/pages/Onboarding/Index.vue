<script setup lang="ts">
import { DEMO_AVATARS } from '@/components/landing/demoAvatars';
import OnboardingChallenge from '@/components/onboarding/OnboardingChallenge.vue';
import ResultBar from '@/components/ResultBar.vue';
import {
    AREAS,
    GOALS,
    MINUTES,
    challengeFor,
    suggestTrail,
    type Area,
    type Goal,
    type LegislationOption,
    type Minutes,
    type OnboardingChallengeResult,
} from '@/components/onboarding/quiz';
import UserAvatar from '@/components/UserAvatar.vue';
import { prefersReducedMotion } from '@/composables/useLandingMotion';
import HighlightMark from '@/components/premium/HighlightMark.vue';
import PerkList from '@/components/premium/PerkList.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Loader2 } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

interface Props {
    legislations: LegislationOption[];
    challengeDone: boolean;
    yearlyPlan: { price: number; monthly_price: number } | null;
    welcomeOffer: { percent_off: number; expires_at: string } | null;
    /** Duração da oferta de boas-vindas, para o relógio começar antes da resposta do servidor. */
    offerHours?: number;
    // Prévia do administrador (/boas-vindas?previa=1): o mesmo fluxo, sem gravar nada
    preview?: boolean;
}

const props = defineProps<Props>();
const page = usePage();

const CHALLENGE_XP = 25;
const OFFER_PERCENT = computed(() => props.welcomeOffer?.percent_off ?? 15);

const STEPS = ['welcome', 'goal', 'area', 'minutes', 'trail', 'challenge', 'avatar', 'offer'] as const;
type Step = (typeof STEPS)[number];

const stepIndex = ref(0);
const direction = ref<1 | -1>(1);
const step = computed<Step>(() => STEPS[stepIndex.value]);
const progress = computed(() => (stepIndex.value / (STEPS.length - 1)) * 100);

const firstName = computed(() => {
    const name = (page.props as { auth?: { user?: { name?: string } } }).auth?.user?.name ?? '';
    return name.trim().split(/\s+/)[0] || 'estudante';
});

function goTo(index: number) {
    direction.value = index > stepIndex.value ? 1 : -1;
    stepIndex.value = Math.max(0, Math.min(STEPS.length - 1, index));
    window.scrollTo({ top: 0, behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
}
const next = () => goTo(stepIndex.value + 1);
const back = () => goTo(stepIndex.value - 1);

// --- Quiz -------------------------------------------------------------------

const goal = ref<Goal | null>(null);
const area = ref<Area | null>(null);
const minutes = ref<Minutes | null>(null);
const advancing = ref(false);

type QuizOption = { value: Goal | Area | Minutes; title: string; caption: string; bars?: number };

const quizOptions = computed<QuizOption[]>(() => (step.value === 'goal' ? GOALS : step.value === 'area' ? AREAS : MINUTES));
const quizAnswer = computed(() => (step.value === 'goal' ? goal.value : step.value === 'area' ? area.value : minutes.value));

/** Marca a alternativa, deixa o "pop" aparecer e só então avança. */
function choose(value: QuizOption['value']) {
    if (advancing.value) return;
    if (step.value === 'goal') goal.value = value as Goal;
    else if (step.value === 'area') area.value = value as Area;
    else minutes.value = value as Minutes;
    advancing.value = true;
    setTimeout(
        () => {
            advancing.value = false;
            next();
        },
        prefersReducedMotion() ? 120 : 420,
    );
}

// --- Trilha -----------------------------------------------------------------

const trail = ref<number[]>([]);
const trailKey = ref('');
const showAllLaws = ref(false);
const savingTrail = ref(false);

watch(step, (current) => {
    if (current !== 'trail' || !goal.value || !area.value) return;
    // Refaz a sugestão só quando as respostas mudaram, para não desfazer ajustes.
    const key = `${goal.value}-${area.value}`;
    if (key !== trailKey.value) {
        trail.value = suggestTrail(goal.value, area.value, props.legislations);
        trailKey.value = key;
        showAllLaws.value = false;
    }
});

const trailLaws = computed(() => trail.value.map((id) => props.legislations.find((l) => l.id === id)).filter((l): l is LegislationOption => !!l));
const otherLaws = computed(() => props.legislations.filter((l) => !trail.value.includes(l.id)));

function toggleLaw(id: number) {
    trail.value = trail.value.includes(id) ? trail.value.filter((x) => x !== id) : [...trail.value, id];
}

function saveTrail() {
    if (!trail.value.length || savingTrail.value) return;
    if (props.preview) return next();
    savingTrail.value = true;
    router.post(
        route('onboarding.trail'),
        { goal: goal.value, area: area.value, minutes: minutes.value, legislation_ids: trail.value },
        {
            preserveState: true,
            preserveScroll: true,
            onSuccess: () => next(),
            onFinish: () => (savingTrail.value = false),
        },
    );
}

// --- Desafio ----------------------------------------------------------------

const challenge = computed(() => challengeFor(goal.value ?? 'faculdade', area.value ?? 'indica'));
const challengeSolved = ref(props.challengeDone);
// O resultado vai para a ResultBar do rodapé, como na fase do mapa
const challengeResult = ref<OnboardingChallengeResult | null>(null);
const challengeRef = ref<InstanceType<typeof OnboardingChallenge> | null>(null);
const challengeWrong = computed(() => challengeResult.value?.answers.filter((a) => !a.is_correct) ?? []);

watch(step, () => (challengeResult.value = null));

function onResultContinue() {
    const correct = challengeResult.value?.correct;
    challengeResult.value = null;
    if (correct) next();
    else challengeRef.value?.retry();
}

function onSolved() {
    challengeSolved.value = true;
    if (!props.challengeDone && !props.preview) {
        router.post(route('onboarding.challenge'), {}, { preserveState: true, preserveScroll: true });
    }
}

// --- Avatar -----------------------------------------------------------------

const AVATAR_NAMES = Object.keys(DEMO_AVATARS);
const avatarIndex = ref(0);
let avatarTimer: ReturnType<typeof setInterval> | undefined;

watch(step, (current) => {
    clearInterval(avatarTimer);
    if (current === 'avatar' && !prefersReducedMotion()) {
        avatarTimer = setInterval(() => (avatarIndex.value = (avatarIndex.value + 1) % AVATAR_NAMES.length), 1500);
    }
});

// --- Oferta -----------------------------------------------------------------

// O GIF do presente (220 KB) é baixado uma vez só, quando o onboarding abre, e guardado na
// memória (blob): a imagem da última tela usa essa cópia já decodificada e não volta ao
// servidor (sem cabeçalho de cache, o navegador pedia de novo e esperava na fila). Se não
// estiver pronto 4 s depois de chegar lá, a oferta aparece mesmo assim, com o endereço normal.
const GIFT_GIF = '/img/presente.gif';
const giftSrc = ref(GIFT_GIF);
const giftReady = ref(false);
let giftTimer: ReturnType<typeof setTimeout> | undefined;
let giftBlobUrl: string | null = null;

async function preloadGift() {
    try {
        const response = await fetch(GIFT_GIF);
        if (!response.ok) throw new Error(String(response.status));
        giftBlobUrl = URL.createObjectURL(await response.blob());
        const image = new Image();
        image.src = giftBlobUrl;
        await image.decode();
        giftSrc.value = giftBlobUrl;
    } catch {
        // fica o endereço normal
    } finally {
        giftReady.value = true;
    }
}

watch(step, (current) => {
    if (current === 'offer' && !giftReady.value) giftTimer = setTimeout(() => (giftReady.value = true), 4000);
});

const now = ref(Date.now());
let clock: ReturnType<typeof setInterval> | undefined;
const finishing = ref<'map' | 'subscription' | null>(null);

watch(step, (current) => {
    if (current === 'offer' && !props.welcomeOffer) {
        // Só a oferta volta do servidor: o resto da página não muda e atrasava o prazo
        router.post(route('onboarding.offer'), {}, { preserveState: true, preserveScroll: true, only: ['welcomeOffer'] });
    }
});

// O prazo corre desde que a oferta aparece: enquanto o servidor não responde, conta daqui
// (ele grava o mesmo prazo, a partir do mesmo instante, e a resposta assume depois)
const offerShownAt = ref<number | null>(null);
watch(step, (current) => {
    if (current === 'offer') offerShownAt.value ??= Date.now();
});

const remaining = computed(() => {
    const expires = props.welcomeOffer
        ? new Date(props.welcomeOffer.expires_at).getTime()
        : offerShownAt.value !== null
          ? offerShownAt.value + (props.offerHours ?? 24) * 3_600_000
          : null;
    if (expires === null) return null;
    const ms = Math.max(0, expires - now.value);
    const h = Math.floor(ms / 3_600_000);
    const m = Math.floor((ms % 3_600_000) / 60_000);
    const s = Math.floor((ms % 60_000) / 1000);
    return [h, m, s].map((n) => String(n).padStart(2, '0')).join(':');
});

const formatCurrency = (cents: number) => new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(cents / 100);
const discounted = computed(() => (props.yearlyPlan ? Math.round(props.yearlyPlan.price * (1 - OFFER_PERCENT.value / 100)) : null));

function finish(nextPage: 'map' | 'subscription') {
    if (finishing.value) return;
    if (props.preview) return router.visit(route(nextPage === 'map' ? 'play.map' : 'subscription.index'));
    finishing.value = nextPage;
    router.post(
        route('onboarding.finish'),
        { next: nextPage },
        {
            // O servidor já concluiu e mandou para o mapa. Se o Inertia não conseguir trocar a tela
            // (o código do mapa falhou ao carregar, por exemplo), a pessoa ficava presa aqui com o
            // botão parado: então carrega o mapa por inteiro.
            onFinish: () =>
                setTimeout(() => {
                    if (page.component === 'Onboarding/Index') {
                        window.location.assign(route(nextPage === 'subscription' ? 'subscription.index' : 'play.map'));
                    }
                }, 2500),
        },
    );
}

// --- Conversa de boas-vindas ------------------------------------------------
// O guia escreve uma mensagem de cada vez, com o "digitando" antes. Quem aperta o botão
// antes do fim vê todas de uma vez; o próximo toque segue para a primeira pergunta.

const welcomeMessages = computed(() => [
    `Oi, ${firstName.value}! Que bom ter você aqui.`,
    'Eu vou montar a sua trilha de lei seca, do seu jeito.',
    'Me conta um pouco sobre você: o seu objetivo, a área que quer dominar primeiro e quanto tempo tem por dia.',
    'Depois você joga um desafio de 30 segundos. E no final tem um presente.',
]);
const welcomeShown = ref(0);
const welcomeTyping = ref(false);
const welcomeDone = computed(() => welcomeShown.value >= welcomeMessages.value.length);
let welcomeTimer: ReturnType<typeof setTimeout> | undefined;

function typeNextMessage() {
    if (welcomeDone.value) return;
    welcomeTyping.value = true;
    // Mais longa, mais tempo digitando (entre 0,7 e 1,6 s)
    const typing = Math.min(1600, 700 + welcomeMessages.value[welcomeShown.value].length * 8);
    welcomeTimer = setTimeout(() => {
        welcomeTyping.value = false;
        welcomeShown.value++;
        welcomeTimer = setTimeout(typeNextMessage, 350);
    }, typing);
}

function showAllMessages() {
    clearTimeout(welcomeTimer);
    welcomeTyping.value = false;
    welcomeShown.value = welcomeMessages.value.length;
}

function welcomeAction() {
    if (welcomeDone.value) next();
    else showAllMessages();
}

// --- Pular ------------------------------------------------------------------

const showSkip = ref(false);

function onKeydown(e: KeyboardEvent) {
    if (e.key === 'Escape') showSkip.value = false;
}

onMounted(() => {
    clock = setInterval(() => (now.value = Date.now()), 1000);
    window.addEventListener('keydown', onKeydown);
    // A conversa roda mesmo com "reduzir movimento" (comum no Windows com os efeitos de
    // animação desligados): mensagem chegando aos poucos não é movimento. Lá, só o balão
    // não salta e os pontinhos apenas piscam (CSS no fim do arquivo).
    welcomeTimer = setTimeout(typeNextMessage, 400);
    preloadGift();
});

onBeforeUnmount(() => {
    clearInterval(clock);
    clearTimeout(giftTimer);
    if (giftBlobUrl) URL.revokeObjectURL(giftBlobUrl);
    clearTimeout(welcomeTimer);
    clearInterval(avatarTimer);
    window.removeEventListener('keydown', onKeydown);
});

</script>

<template>
    <Head title="Boas-vindas" />

    <div class="flex min-h-[100dvh] flex-col bg-background text-gray-900 dark:text-gray-100">
        <!-- Topo: voltar, progresso, pular -->
        <header class="sticky top-0 z-30 bg-background/95 backdrop-blur">
            <div class="mx-auto flex h-16 max-w-xl items-center gap-3 px-4">
                <button
                    type="button"
                    class="mz-btn mz-sm mz-sq mz-ghost shrink-0 disabled:invisible"
                    :disabled="stepIndex === 0"
                    aria-label="Voltar"
                    @click="back"
                >
                    <ArrowLeft class="h-5 w-5" />
                </button>
                <div
                    class="h-3.5 flex-1 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800"
                    role="progressbar"
                    :aria-valuenow="Math.round(progress)"
                    aria-valuemin="0"
                    aria-valuemax="100"
                >
                    <div class="ob-progress relative h-full rounded-full bg-green-500" :style="{ width: `${Math.max(progress, 4)}%` }">
                        <span class="absolute inset-x-2 top-[3px] h-[3px] rounded-full bg-white/35" />
                    </div>
                </div>
                <button
                    v-if="step !== 'offer'"
                    type="button"
                    class="mz-btn mz-sm mz-ghost shrink-0"
                    @click="showSkip = true"
                >
                    Pular
                </button>
                <span v-else class="w-10 shrink-0" />
            </div>
        </header>

        <main class="relative mx-auto flex w-full max-w-xl flex-1 flex-col overflow-x-clip px-4 pb-8 pt-2">
            <Transition :name="direction === 1 ? 'ob-next' : 'ob-prev'" mode="out-in">
                <!-- 1. Boas-vindas -->
                <!-- 1. Boas-vindas: a conversa com o guia (as perguntas seguem no mesmo balão) -->
                <section v-if="step === 'welcome'" key="welcome" class="py-4">
                    <h1 class="sr-only">Boas-vindas ao Memorize Direito</h1>
                    <div class="flex items-end gap-3">
                        <UserAvatar :config="DEMO_AVATARS['Você']" name="Guia" class="h-14 w-14 shrink-0 rounded-full" />
                        <ol class="flex min-w-0 flex-1 flex-col items-start gap-2" aria-live="polite">
                            <li
                                v-for="(message, i) in welcomeMessages.slice(0, welcomeShown)"
                                :key="i"
                                class="ob-bubble max-w-[34ch] rounded-2xl border-2 border-gray-200 bg-white px-4 py-3 text-lg font-bold leading-snug dark:border-gray-700 dark:bg-gray-800"
                                :class="i === welcomeShown - 1 && !welcomeTyping ? 'rounded-bl-md' : ''"
                            >
                                {{ message }}
                            </li>
                            <li
                                v-if="welcomeTyping"
                                class="ob-bubble flex h-[3.25rem] items-center gap-1.5 rounded-2xl rounded-bl-md border-2 border-gray-200 bg-white px-5 dark:border-gray-700 dark:bg-gray-800"
                                aria-label="Digitando"
                            >
                                <i v-for="d in 3" :key="d" class="ob-dot block h-2 w-2 rounded-full bg-gray-400" :style="{ '--d': `${d * 0.15}s` }" />
                            </li>
                        </ol>
                    </div>
                </section>

                <!-- 2-4. Perguntas -->
                <section v-else-if="step === 'goal' || step === 'area' || step === 'minutes'" :key="step" class="py-4">
                    <div class="mb-6 flex items-end gap-3">
                        <UserAvatar :config="DEMO_AVATARS['Você']" name="Guia" class="h-14 w-14 shrink-0 rounded-full" />
                        <div
                            class="ob-bubble relative rounded-2xl rounded-bl-md border-2 border-gray-200 bg-white px-4 py-3 text-lg font-bold leading-snug dark:border-gray-700 dark:bg-gray-800"
                        >
                            <template v-if="step === 'goal'">Qual é o seu objetivo com a lei seca?</template>
                            <template v-else-if="step === 'area'">Qual área você quer dominar primeiro?</template>
                            <template v-else>Quanto tempo por dia você topa estudar?</template>
                        </div>
                    </div>

                    <div class="space-y-3" role="radiogroup">
                        <button
                            v-for="(opt, i) in quizOptions"
                            :key="String(opt.value)"
                            type="button"
                            role="radio"
                            :aria-checked="quizAnswer === opt.value"
                            class="ob-option ob-rise mz-choice gap-4"
                            :class="{ 'is-selected': quizAnswer === opt.value }"
                            :style="{ '--i': i }"
                            @click="choose(opt.value)"
                        >
                            <span class="min-w-0 flex-1">
                                <span class="block font-bold">{{ opt.title }}</span>
                                <span class="block text-sm text-gray-500 dark:text-gray-400">{{ opt.caption }}</span>
                            </span>
                            <!-- Intensidade do tempo de estudo -->
                            <span v-if="opt.bars" class="flex h-6 items-end gap-1" aria-hidden="true">
                                <i
                                    v-for="b in 4"
                                    :key="b"
                                    class="block w-1.5 rounded-full"
                                    :class="b <= opt.bars ? 'bg-current text-orange-400' : 'bg-gray-200 dark:bg-gray-700'"
                                    :style="{ height: `${b * 25}%` }"
                                />
                            </span>
                        </button>
                    </div>
                </section>

                <!-- 5. Trilha -->
                <section v-else-if="step === 'trail'" key="trail" class="py-4">
                    <div class="mb-6 flex items-end gap-3">
                        <UserAvatar :config="DEMO_AVATARS['Você']" name="Guia" class="h-14 w-14 shrink-0 rounded-full" />
                        <div
                            class="ob-bubble relative rounded-2xl rounded-bl-md border-2 border-gray-200 bg-white px-4 py-3 dark:border-gray-700 dark:bg-gray-800"
                        >
                            <p class="text-lg font-bold leading-snug">
                                Pronto! Sua trilha tem {{ trailLaws.length }} {{ trailLaws.length === 1 ? 'lei' : 'leis' }}.
                            </p>
                            <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">Toque para tirar ou incluir. Dá para mudar depois no mapa.</p>
                        </div>
                    </div>

                    <TransitionGroup tag="ol" name="ob-law" class="relative space-y-3">
                        <li v-for="(law, i) in trailLaws" :key="law.id" class="ob-drop relative" :style="{ '--i': i }">
                            <button
                                type="button"
                                class="mz-choice is-selected gap-4"
                                :aria-label="`Tirar ${law.title} da trilha`"
                                @click="toggleLaw(law.id)"
                            >
                                <span
                                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-choice-ink text-base font-extrabold text-white dark:text-gray-900"
                                >
                                    {{ i + 1 }}
                                </span>
                                <span class="flex-1 font-bold">{{ law.title }}</span>
                            </button>
                        </li>
                    </TransitionGroup>

                    <p
                        v-if="!trailLaws.length"
                        class="mt-2 rounded-2xl border-2 border-dashed border-gray-200 px-4 py-6 text-center text-sm text-gray-500 dark:border-gray-700 dark:text-gray-400"
                    >
                        Escolha pelo menos uma lei para montar a trilha.
                    </p>

                    <div v-if="otherLaws.length" class="mt-6">
                        <button
                            v-if="!showAllLaws && trailLaws.length"
                            type="button"
                            class="mz-btn mz-md mz-dashed w-full"
                            @click="showAllLaws = true"
                        >
                            Incluir outras leis ({{ otherLaws.length }})
                        </button>
                        <TransitionGroup v-else tag="div" name="ob-law" class="flex flex-wrap gap-2">
                            <button
                                v-for="law in otherLaws"
                                :key="law.id"
                                type="button"
                                class="mz-btn mz-sm mz-second"
                                @click="toggleLaw(law.id)"
                            >
                                + {{ law.title }}
                            </button>
                        </TransitionGroup>
                    </div>
                </section>

                <!-- 6. Desafio -->
                <section v-else-if="step === 'challenge'" key="challenge" class="py-4">
                    <div class="mb-6 flex items-end gap-3">
                        <UserAvatar :config="DEMO_AVATARS['Você']" name="Guia" class="h-14 w-14 shrink-0 rounded-full" />
                        <div
                            class="ob-bubble relative rounded-2xl rounded-bl-md border-2 border-gray-200 bg-white px-4 py-3 dark:border-gray-700 dark:bg-gray-800"
                        >
                            <p class="text-lg font-bold leading-snug">Desafio relâmpago!</p>
                            <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">Toque nas palavras para completar o artigo.</p>
                        </div>
                    </div>
                    <OnboardingChallenge
                        ref="challengeRef"
                        :article="challenge"
                        :solved-before="challengeSolved"
                        controls-target="#onboarding-play-controls"
                        @solved="onSolved"
                        @result="challengeResult = $event"
                    />
                </section>

                <!-- 7. Avatar -->
                <section v-else-if="step === 'avatar'" key="avatar" class="flex flex-1 flex-col items-center justify-center py-6 text-center">
                    <div class="relative mb-8 flex h-48 w-48 items-center justify-center">
                        <span class="absolute inset-0 rounded-full bg-gray-100 dark:bg-gray-800" />
                        <!--
                            Todos empilhados e só o da vez visível. Com <Transition mode="out-in">
                            dentro da transição das telas, o primeiro saía e o próximo não entrava.
                        -->
                        <div
                            v-for="(avatarName, i) in AVATAR_NAMES"
                            :key="avatarName"
                            class="ob-swap absolute inset-2"
                            :class="{ 'is-current': i === avatarIndex }"
                            :aria-hidden="i !== avatarIndex"
                        >
                            <UserAvatar :config="DEMO_AVATARS[avatarName]" :name="avatarName" class="h-full w-full rounded-full" />
                        </div>
                    </div>

                    <h2 class="ob-rise text-3xl font-extrabold leading-tight tracking-tight" style="--i: 1">Seu avatar te espera</h2>
                    <p class="ob-rise mt-3 max-w-sm text-base text-gray-500 dark:text-gray-400" style="--i: 2">
                        Cabelo, roupa, óculos e cores. Monte o seu no perfil quando quiser e apareça no ranking com a sua cara.
                    </p>
                </section>

                <!-- 8. Oferta: o mesmo desenho do convite Premium. A boneca recebendo o presente, o desconto
                     com marca-texto, o preço, o relógio e as vantagens em etiquetas -->
                <!-- Até o GIF chegar, só a moldura dele pulsando: o resto (e as animações do marca-texto
                     e das etiquetas) entra junto com a imagem, e não antes dela -->
                <section v-else-if="!giftReady" key="offer-wait" class="flex flex-col items-center py-2" aria-busy="true">
                    <div class="gift-gif animate-pulse rounded-3xl bg-gray-100 dark:bg-gray-800" />
                </section>
                <section v-else key="offer" class="flex flex-col items-center py-2 text-center">
                    <div class="gift-gif">
                        <img :src="giftSrc" alt="" class="w-full" />
                    </div>
                    <p class="text-sm font-bold text-pink-500 dark:text-pink-300">Presente de boas-vindas</p>
                    <h2 class="mt-1 text-[1.75rem] font-bold leading-tight">
                        {{ OFFER_PERCENT }}% off no <HighlightMark :delay="350">plano anual</HighlightMark>
                    </h2>

                    <div v-if="yearlyPlan && discounted !== null" class="mt-3">
                        <p class="text-sm font-bold text-muted-foreground line-through">{{ formatCurrency(yearlyPlan.price) }} por ano</p>
                        <p class="text-4xl font-bold tabular-nums tracking-tight">
                            {{ formatCurrency(discounted) }}<span class="text-lg font-bold text-muted-foreground"> por ano</span>
                        </p>
                        <p class="text-sm text-muted-foreground">Sai por {{ formatCurrency(Math.round(discounted / 12)) }} por mês</p>
                    </div>

                    <p class="mt-4 rounded-full bg-brand-soft px-4 py-1.5 text-sm font-bold text-brand-soft-ink">
                        <template v-if="remaining">Termina em <span class="tabular-nums">{{ remaining }}</span></template>
                        <template v-else>Vale por 24 horas</template>
                    </p>

                    <PerkList class="mt-5" :delay="500" />
                </section>
            </Transition>
        </main>

        <!-- Rodapé com a ação da tela -->
        <!-- Resultado do desafio: a mesma barra da fase do mapa -->
        <div v-if="step === 'challenge' && challengeResult" class="sticky bottom-0 z-20">
            <ResultBar
                :correct="challengeResult.correct"
                :button-label="challengeResult.correct ? 'Continuar' : 'Tentar de novo'"
                content-class="max-w-xl"
                @continue="onResultContinue"
            >
                <p>
                    {{ challengeResult.answers.length - challengeWrong.length }} de {{ challengeResult.answers.length }} corretas
                    <template v-if="challengeResult.correct && !challengeDone"> · +{{ CHALLENGE_XP }} XP</template>
                </p>
                <template v-if="challengeWrong.length > 0">
                    <p class="mt-2 font-bold">Resposta correta:</p>
                    <p v-for="answer in challengeWrong" :key="answer.gap_order" class="mt-1">
                        <span class="line-through opacity-70">{{ answer.user_word }}</span>
                        <span class="mx-1.5">→</span>
                        <span class="font-bold">{{ answer.correct_word }}</span>
                    </p>
                </template>
            </ResultBar>
        </div>

        <!-- Rodapé com a ação da tela (escondido, e não desmontado, sob o resultado: as palavras do desafio moram aqui) -->
        <footer
            v-if="step !== 'goal' && step !== 'area' && step !== 'minutes'"
            v-show="!(step === 'challenge' && challengeResult) && !(step === 'offer' && !giftReady)"
            class="sticky bottom-0 z-20 border-t-2 border-gray-200 bg-background/95 backdrop-blur dark:border-gray-800"
        >
            <div class="mx-auto flex max-w-xl flex-col gap-2 px-4 py-4">
                <!-- Palavras + Limpar/Verificar do desafio, no mesmo lugar da tela de fase -->
                <div v-if="step === 'challenge'" id="onboarding-play-controls" />
                <button v-if="step === 'offer'" type="button" class="mz-btn mz-lg mz-main ob-cta-pulse w-full" :disabled="!!finishing" @click="finish('subscription')">
                    <Loader2 v-if="finishing === 'subscription'" class="h-5 w-5 animate-spin" />
                    Garantir {{ OFFER_PERCENT }}% off
                </button>
                <button
                    v-else-if="step !== 'challenge' || challengeSolved"
                    type="button"
                    class="mz-btn mz-lg mz-main w-full"
                    :disabled="step === 'trail' && (!trail.length || savingTrail)"
                    @click="step === 'trail' ? saveTrail() : step === 'welcome' ? welcomeAction() : next()"
                >
                    <Loader2 v-if="savingTrail" class="h-5 w-5 animate-spin" />
                    <!-- Enquanto o guia escreve, o botão acelera a conversa -->
                    <template v-if="step === 'welcome'">{{ welcomeDone ? 'Bora começar' : 'Desembucha logo' }}</template>
                    <template v-else-if="step === 'trail'">Salvar minha trilha</template>
                    <template v-else>Continuar</template>
                </button>
                <button
                    v-if="step === 'offer'"
                    type="button"
                    class="mz-btn mz-sm mz-ghost"
                    :disabled="!!finishing"
                    @click="finish('map')"
                >
                    <Loader2 v-if="finishing === 'map'" class="mr-1 inline h-4 w-4 animate-spin" />
                    Continuar no plano grátis
                </button>
            </div>
        </footer>

        <!-- Aviso ao pular -->
        <Transition name="ob-modal">
            <div
                v-if="showSkip"
                class="fixed inset-0 z-50 flex items-end justify-center bg-gray-900/50 p-4 sm:items-center"
                @click.self="showSkip = false"
            >
                <div
                    class="ob-sheet w-full max-w-sm rounded-3xl border-2 border-gray-200 bg-card p-6 text-center dark:border-gray-700"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="skip-title"
                >
                    <h2 id="skip-title" class="text-xl font-extrabold">Tem certeza que quer pular?</h2>
                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                        Se pular agora, você pode perder a oferta especial de boas-vindas e o estudo personalizado para o seu objetivo.
                    </p>
                    <div class="mt-6 flex flex-col gap-2">
                        <button type="button" class="mz-btn mz-lg mz-main w-full" :disabled="!!finishing" @click="showSkip = false">
                            Continuar personalizando
                        </button>
                        <!-- O pedido leva o mapa junto (1 a 3 s): sem o "Abrindo o mapa", parecia que nada acontecia -->
                        <button type="button" class="mz-btn mz-sm mz-ghost" :disabled="!!finishing" @click="finish('map')">
                            <Loader2 v-if="finishing === 'map'" class="mr-1 inline h-4 w-4 animate-spin" />
                            {{ finishing === 'map' ? 'Abrindo o mapa…' : 'Pular mesmo assim' }}
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
/* A boneca recebendo o presente: a arte (427x627) tem vazio em cima; a moldura corta 18,74% da
   largura e fica com a proporção 427:520, da mesma altura das ilustrações do convite */
.gift-gif {
    width: min(10.7rem, 24.6vh);
    aspect-ratio: 427 / 520;
    overflow: hidden;
}
.gift-gif img {
    margin-top: -18.74%;
}

.ob-progress {
    transition: width 0.6s cubic-bezier(0.34, 1.56, 0.64, 1);
}

/* A pulsação anima `scale`, não `transform`: animação vence o `transform` do :hover e do
   :active, e com `transform` aqui o botão parava de afundar ao ser apertado. */
.ob-cta-pulse:not(:disabled) {
    animation: cta-pulse 2.4s ease-in-out 1.2s infinite;
}
@keyframes cta-pulse {
    0%,
    100% {
        scale: 1;
    }
    50% {
        scale: 1.02;
    }
}

/* Troca de tela */
.ob-next-enter-active,
.ob-next-leave-active,
.ob-prev-enter-active,
.ob-prev-leave-active {
    transition:
        opacity 0.22s ease,
        transform 0.28s cubic-bezier(0.34, 1.2, 0.64, 1);
}
.ob-next-enter-from,
.ob-prev-leave-to {
    opacity: 0;
    transform: translateX(48px);
}
.ob-next-leave-to,
.ob-prev-enter-from {
    opacity: 0;
    transform: translateX(-48px);
}

/* Entrada em cascata */
.ob-rise {
    animation: ob-rise 0.5s cubic-bezier(0.34, 1.56, 0.64, 1) backwards;
    animation-delay: calc(var(--i, 0) * 70ms + 120ms);
}
@keyframes ob-rise {
    from {
        opacity: 0;
        transform: translateY(18px) scale(0.97);
    }
}

.ob-bubble {
    transform-origin: left bottom;
    animation: ob-bubble 0.45s cubic-bezier(0.34, 1.56, 0.64, 1) backwards 0.05s;
}
@keyframes ob-bubble {
    from {
        opacity: 0;
        transform: scale(0.6);
    }
}

/* `scale`, não `transform`: a animação apagaria o afundar de quem aperta a opção logo depois de escolher */
.ob-option[aria-checked='true'] {
    animation: ob-picked 0.35s cubic-bezier(0.34, 1.56, 0.64, 1);
}
@keyframes ob-picked {
    40% {
        scale: 1.03;
    }
}

/* "Digitando" do guia: os três pontos sobem um depois do outro */
.ob-dot {
    animation: ob-dot 1s ease-in-out infinite var(--d, 0s);
}
@keyframes ob-dot {
    0%,
    60%,
    100% {
        opacity: 0.4;
        transform: none;
    }
    30% {
        opacity: 1;
        transform: translateY(-4px);
    }
}

/* Leis da trilha caindo no lugar */
.ob-drop {
    animation: ob-drop 0.55s cubic-bezier(0.34, 1.56, 0.64, 1) backwards;
    animation-delay: calc(var(--i, 0) * 90ms + 200ms);
}
@keyframes ob-drop {
    from {
        opacity: 0;
        transform: translateY(-24px) scale(0.9);
    }
}
.ob-law-move,
.ob-law-enter-active,
.ob-law-leave-active {
    transition: all 0.35s cubic-bezier(0.34, 1.3, 0.64, 1);
}
.ob-law-enter-from,
.ob-law-leave-to {
    opacity: 0;
    transform: scale(0.85);
}
.ob-law-leave-active {
    position: absolute;
}

/* Avatar trocando de visual: o que sai gira para um lado, o que entra vem do outro */
.ob-swap {
    opacity: 0;
    transform: scale(0.85) rotate(8deg);
    transition:
        transform 0.35s cubic-bezier(0.34, 1.56, 0.64, 1),
        opacity 0.2s;
}
.ob-swap.is-current {
    opacity: 1;
    transform: none;
}

/* Aviso de pular */
.ob-modal-enter-active,
.ob-modal-leave-active {
    transition: opacity 0.2s;
}
.ob-modal-enter-active .ob-sheet,
.ob-modal-leave-active .ob-sheet {
    transition: transform 0.3s cubic-bezier(0.34, 1.4, 0.64, 1);
}
.ob-modal-enter-from,
.ob-modal-leave-to {
    opacity: 0;
}
.ob-modal-enter-from .ob-sheet,
.ob-modal-leave-to .ob-sheet {
    transform: translateY(40px) scale(0.95);
}

@media (prefers-reduced-motion: reduce) {
    .ob-rise,
    .ob-bubble,
    .ob-option[aria-checked='true'],
    .ob-drop,
    .ob-cta-pulse:not(:disabled) {
        animation: none;
    }
    /* "Digitando" sem subir: só acende e apaga */
    .ob-dot {
        animation-name: ob-dot-fade;
    }
    @keyframes ob-dot-fade {
        0%,
        60%,
        100% {
            opacity: 0.4;
        }
        30% {
            opacity: 1;
        }
    }
    .ob-next-enter-active,
    .ob-next-leave-active,
    .ob-prev-enter-active,
    .ob-prev-leave-active,
    .ob-progress {
        transition: none;
    }
}
</style>

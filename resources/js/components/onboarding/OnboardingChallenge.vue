<script setup lang="ts">
import ActiveChallenge from '@/components/legislation-play/ActiveChallenge.vue';
import CompletedSegment from '@/components/legislation-play/CompletedSegment.vue';
import type { ActiveSegmentData, CompletedSegmentData, SegmentAnswer } from '@/types/legislation-play';
import { computed, ref } from 'vue';
// @ts-expect-error: vue-rewards package does not provide proper type definitions
import { useReward } from 'vue-rewards';
import type { ChallengeArticle, OnboardingChallengeResult } from './quiz';

/**
 * O desafio do onboarding é um bloco do jogo de verdade, no desenho da fase do mapa
 * (BetaPlay/Phase): o mesmo `ActiveChallenge`, com as palavras e o "Verificar" no rodapé,
 * e o resultado na `ResultBar`, que a página desenha com o que sai em `result`. Aqui não
 * se gasta energia; errar mostra a resposta e o mesmo desafio volta em branco.
 */

const props = defineProps<{
    article: ChallengeArticle;
    /** Já resolvido antes (recarregou a página): mostra o bloco concluído. */
    solvedBefore?: boolean;
    /** Onde os controles (palavras + Verificar) aparecem, como no jogo. */
    controlsTarget?: string;
}>();

const emit = defineEmits<{ solved: []; result: [OnboardingChallengeResult] }>();

const solvedNow = ref(false);
// Trocar a chave remonta o desafio em branco ("Tentar de novo")
const attempt = ref(0);

const { reward: confettiReward } = useReward('onboarding-confetti', 'confetti', {
    lifetime: 300,
    elementCount: 80,
    spread: 80,
});

/** O artigo no formato que o jogo usa: texto + posição de cada lacuna. */
const segment = computed<ActiveSegmentData>(() => {
    const a = props.article;
    const original = `${a.ref} ${a.text}`;
    const words = original.split(/\s+/).filter(Boolean);
    let from = a.ref.split(/\s+/).filter(Boolean).length;

    const lacunas = a.gaps.map((word, i) => {
        const position = words.indexOf(word, from);
        from = position + 1;
        return { gap_order: i + 1, word, word_position: position };
    });

    return {
        uuid: 'onboarding',
        original_text: original,
        position: 0,
        segment_type: 'article',
        article_reference: a.ref,
        structural_marker: a.ref,
        lacunas,
        options: a.bank,
        total_gaps: lacunas.length,
    };
});

const completedSegment = computed<CompletedSegmentData>(() => ({
    ...segment.value,
    answers: segment.value.lacunas.map((l) => ({
        gap_order: l.gap_order,
        word_position: l.word_position,
        correct_word: l.word,
        user_word: l.word,
        is_correct: true,
    })),
    is_completed: true,
    best_score: 100,
}));

function handleSubmit(data: { answers: SegmentAnswer[]; correct_count: number; total_count: number }) {
    const correct = data.correct_count === data.total_count;
    emit('result', { correct, answers: data.answers });

    if (correct) {
        solvedNow.value = true;
        confettiReward();
        emit('solved');
    }
}

/** "Tentar de novo" na barra de resultado: o mesmo desafio, em branco. */
function retry() {
    attempt.value++;
}

defineExpose({ retry });
</script>

<template>
    <div class="relative">
        <span id="onboarding-confetti" class="pointer-events-none fixed left-1/2 top-1/2 z-[100]" />

        <!-- O nome da lei, como na legenda da tela de fase -->
        <p class="truncate text-xs font-medium text-gray-400 dark:text-gray-500">{{ article.law }}</p>

        <div v-if="solvedBefore && !solvedNow" class="pt-2">
            <CompletedSegment :segment="completedSegment" />
        </div>
        <ActiveChallenge
            v-else
            :key="attempt"
            :segment="segment"
            :controls-target="controlsTarget"
            hide-result
            @submit="handleSubmit"
        />
    </div>
</template>

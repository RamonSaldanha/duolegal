<script setup lang="ts">
// CONCEITO: o que cada regra do verificador achou da frase
import { Check, X } from 'lucide-vue-next';
import type { WritingVerdict } from '@/lib/writing-check';

defineProps<{ verdict: WritingVerdict }>();
</script>

<template>
    <div>
        <p
            class="rounded-xl px-3 py-2 text-sm font-bold"
            :class="
                verdict.chars === 0
                    ? 'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400'
                    : verdict.ok
                      ? 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-300'
                      : 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300'
            "
        >
            <template v-if="verdict.chars === 0">Escreva algo para ver as regras funcionando.</template>
            <template v-else-if="verdict.ok">Passa. A frase é anotada no caderno.</template>
            <template v-else>Não passa: “{{ verdict.message }}”</template>
        </p>
        <ul class="mt-3 space-y-2">
            <li v-for="check in verdict.checks" :key="check.id" class="flex gap-2.5 text-sm">
                <span
                    class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-white"
                    :class="verdict.chars === 0 ? 'bg-gray-300 dark:bg-gray-600' : check.ok ? 'bg-green-500' : 'bg-red-500'"
                >
                    <component :is="check.ok ? Check : X" class="h-3 w-3" :stroke-width="4" />
                </span>
                <span class="min-w-0">
                    <span class="font-bold text-gray-800 dark:text-gray-200">{{ check.label }}</span>
                    <span class="block text-gray-500 dark:text-gray-400">{{ check.detail }}</span>
                </span>
            </li>
        </ul>
        <p v-if="verdict.themeWords.length" class="mt-3 text-sm text-gray-600 dark:text-gray-300">
            <span class="font-bold">Ligou ao tema</span> (não reprova, só elogia): {{ verdict.themeWords.join(', ') }}
        </p>
    </div>
</template>

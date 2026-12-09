{{-- Os assuntos do sumário de um artigo, questão ou texto (OutlineService::publicTopics): só os
     das disciplinas marcadas como visíveis no admin. Cada um é uma trilha, como um breadcrumb,
     da disciplina até o assunto (Direito Civil › Parte Geral › Aspectos Introdutórios), sem os
     números do sumário. $topics; $class para o espaço em volta; $small nas questões. --}}
@if (! empty($topics))
    <div @class(['space-y-1', $class ?? null, 'text-xs' => $small ?? false, 'text-sm' => ! ($small ?? false)])>
        @foreach ($topics as $topic)
            <ol class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-gray-500 dark:text-gray-400" aria-label="Assunto">
                @foreach ($topic['trail'] as $i => $step)
                    @if ($i > 0)
                        <li aria-hidden="true" class="text-gray-400 dark:text-gray-500">›</li>
                    @endif
                    <li @if ($loop->last) class="font-semibold text-gray-800 dark:text-gray-100" @endif>{{ $step }}</li>
                @endforeach
            </ol>
        @endforeach
    </div>
@endif

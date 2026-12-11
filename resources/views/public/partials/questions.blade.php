{{-- Questões das aulas ligadas à página (PublicQuestionService::present). $questions; $title
     (sem ele, a questão sozinha da página dela); $more = [texto, url] para a lista inteira.
     O "Questão N" de cada uma leva à página dela.

     "Verificar" é um GET para a própria página (?questao=uuid&resposta=B#questao-uuid). Quem
     entrou recebe o resultado do servidor; quem não entrou, o convite para criar a conta, que
     volta a esse endereço já com a resposta marcada e corrigida. O script de baixo só abre o
     convite sem recarregar a página; sem ele, o servidor faz o mesmo. O gabarito nunca vem
     para quem não respondeu. --}}
@if ($questions->isNotEmpty())
    @php
        $guest = auth()->guest();
        $boards = ['cebraspe' => 'Cebraspe', 'fgv' => 'FGV', 'fcc' => 'FCC', 'vunesp' => 'Vunesp'];
        $title ??= null;
        $more ??= null;
    @endphp
    <section @if ($title) aria-labelledby="questoes" @else aria-label="Questão" @endif @class(['max-w-[68ch]', 'mt-14' => $title])>
        @if ($title)
            <h2 id="questoes" class="font-display text-2xl font-bold text-gray-900 dark:text-white">{{ $title }}</h2>
            <p class="mt-1 text-gray-500 dark:text-gray-400">{{ $questions->count() === 1 ? 'Inédita, no estilo da banca.' : 'Inéditas, no estilo das bancas.' }} Marque a sua resposta e verifique.</p>
        @endif

        <div @class(['space-y-6', 'mt-6' => $title])>
            @foreach ($questions as $i => $question)
                @php
                    $uuid = $question['uuid'];
                    $result = $question['result'];
                    $trueFalse = $question['type'] === 'true_false';
                    $back = \App\Support\AuthReturn::here(request()).'?'.http_build_query(['questao' => $uuid, 'resposta' => $question['chosen'] ?? '']).'#questao-'.$uuid;
                @endphp
                <form id="questao-{{ $uuid }}" method="get" action="{{ url()->current() }}#questao-{{ $uuid }}" class="scroll-mt-24 rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-800 sm:p-6" data-questao="{{ $uuid }}" @if ($guest) data-visitante @endif>
                    <input type="hidden" name="questao" value="{{ $uuid }}">

                    <div class="flex items-center justify-between gap-3 text-sm">
                        @if ($title)
                            <a href="{{ route('public.question', ['law' => $question['law_slug'], 'slug' => $question['slug']]) }}" class="font-bold text-gray-900 hover:underline dark:text-white">Questão {{ $i + 1 }}</a>
                        @else
                            <span class="font-bold text-gray-900 dark:text-white">{{ $trueFalse ? 'Certo ou errado' : 'Múltipla escolha' }}</span>
                        @endif
                        <span class="rounded-md bg-gray-100 px-2 py-1 text-xs font-bold text-gray-600 dark:bg-gray-900 dark:text-gray-300">Estilo {{ $boards[$question['board']] ?? $question['board'] }}</span>
                    </div>

                    @include('public.partials.topics', ['topics' => $question['topics'] ?? [], 'class' => 'mt-3', 'small' => true])

                    @if ($trueFalse)
                        <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">Julgue o item a seguir.</p>
                    @endif
                    <p class="mt-3 whitespace-pre-line leading-relaxed text-gray-900 dark:text-gray-100">{{ $question['statement'] }}</p>

                    <fieldset class="mt-5 space-y-2.5" @disabled($result)>
                        <legend class="sr-only">Sua resposta</legend>
                        @foreach ($question['options'] as $key => $text)
                            @php
                                $state = match (true) {
                                    ! $result => '',
                                    $key === $result['correct_answer'] => 'is-right',
                                    $key === $question['chosen'] => 'is-wrong',
                                    default => 'is-dim',
                                };
                            @endphp
                            <label class="mz-choice questao-opcao text-[15px] leading-snug {{ $state }}">
                                <input type="radio" name="resposta" value="{{ $key }}" class="sr-only" required @checked($question['chosen'] === $key)>
                                @unless ($trueFalse)
                                    <span class="mz-choice-key">{{ $key }}</span>
                                @endunless
                                <span @class(['min-w-0 flex-1', 'font-bold' => $trueFalse])>{{ $text }}</span>
                            </label>
                        @endforeach
                    </fieldset>

                    @if ($result)
                        <div role="status" @class([
                            'mt-5 rounded-2xl p-5',
                            'bg-ok-soft text-ok-ink' => $result['correct'],
                            'bg-bad-soft text-bad-ink' => ! $result['correct'],
                        ])>
                            <p class="flex items-center gap-2.5 text-lg font-bold">
                                <span @class(['grid h-7 w-7 shrink-0 place-items-center rounded-full text-white', 'bg-ok' => $result['correct'], 'bg-bad' => ! $result['correct']])>
                                    @if ($result['correct'])
                                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                                    @else
                                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
                                    @endif
                                </span>
                                {{ $result['correct'] ? 'Você acertou!' : 'Não foi dessa vez' }}
                            </p>
                            <p class="mt-2 font-semibold">Gabarito: {{ $trueFalse ? $question['options'][$result['correct_answer']] ?? $result['correct_answer'] : $result['correct_answer'] }}</p>
                        </div>
                        <div class="mt-4 rounded-2xl border-2 border-gray-200 p-5 dark:border-gray-700">
                            <p class="font-bold text-gray-900 dark:text-white">Comentário</p>
                            <p class="mt-2 whitespace-pre-line leading-relaxed text-gray-800 dark:text-gray-200">{{ $result['explanation'] }}</p>
                            <p class="mt-3 text-sm text-gray-600 dark:text-gray-400"><span class="font-bold">Fundamento:</span> {{ $result['legal_basis'] }}</p>
                        </div>
                        <a href="{{ url()->current() }}#questao-{{ $uuid }}" class="mz-mark mt-4 inline-block font-semibold text-gray-800 dark:text-gray-100">Responder de novo</a>
                    @else
                        <button type="submit" class="mz-btn mz-md mz-second mt-5 w-full sm:w-auto sm:px-10" data-verificar>Verificar</button>

                        @if ($guest)
                            <div data-convite role="status" @class(['mt-5 rounded-2xl bg-brand-soft p-5 text-gray-900 dark:text-white', 'hidden' => ! $question['ask']])>
                                <p class="font-display text-lg font-bold">Crie sua conta para ver o resultado</p>
                                <p class="mt-1 leading-relaxed text-gray-700 dark:text-gray-200">É grátis. Você volta para esta questão com a sua resposta já corrigida, e o comentário do gabarito.</p>
                                <div class="mt-4 flex flex-col items-center gap-4 sm:flex-row">
                                    <a href="{{ route('register', ['voltar' => $back]) }}" rel="nofollow" class="mz-btn mz-md mz-main w-full px-8 sm:w-auto" data-cadastro>Criar conta grátis</a>
                                    <a href="{{ route('login', ['voltar' => $back]) }}" rel="nofollow" class="mz-mark font-semibold" data-entrar>Já tenho conta</a>
                                </div>
                            </div>
                        @endif
                    @endif
                </form>
            @endforeach
        </div>

        @if ($more)
            <p class="mt-6"><a href="{{ $more[1] }}" class="mz-mark font-semibold text-gray-800 dark:text-gray-100">{{ $more[0] }}</a></p>
        @endif
    </section>

    @once
        <script>
            (() => {
                document.querySelectorAll('form[data-questao]').forEach((form) => {
                    const button = form.querySelector('[data-verificar]');
                    if (!button) return;

                    // Verificar só depois de marcar (sem o script, o "required" das opções segura)
                    const chosen = () => form.querySelector('input[name="resposta"]:checked');
                    button.disabled = !chosen();
                    form.addEventListener('change', () => {
                        button.disabled = !chosen();
                        const invite = form.querySelector('[data-convite]');
                        if (invite) invite.classList.add('hidden');
                    });

                    if (!form.hasAttribute('data-visitante')) return;

                    // Quem não entrou: o convite abre aqui mesmo, com a volta para esta questão
                    // já com a resposta marcada
                    form.addEventListener('submit', (event) => {
                        const answer = chosen();
                        if (!answer) return;
                        event.preventDefault();

                        const uuid = form.dataset.questao;
                        const back = `${location.pathname}?questao=${encodeURIComponent(uuid)}&resposta=${encodeURIComponent(answer.value)}#questao-${uuid}`;
                        const invite = form.querySelector('[data-convite]');
                        for (const selector of ['[data-cadastro]', '[data-entrar]']) {
                            const link = invite.querySelector(selector);
                            const url = new URL(link.href);
                            url.searchParams.set('voltar', back);
                            link.href = url.toString();
                        }
                        invite.classList.remove('hidden');
                        invite.scrollIntoView({ block: 'nearest', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
                    });
                });
            })();
        </script>
    @endonce
@endif

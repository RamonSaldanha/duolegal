<?php

namespace App\Http\Controllers;

use App\Services\OnboardingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Onboarding de quem acabou de se cadastrar pelo site: quiz curto que monta a
 * trilha (seleção de legislações), um desafio de verdade, a apresentação do
 * avatar e a oferta de boas-vindas.
 *
 * Só o cadastro web manda para cá. O app tem o mesmo fluxo pela API
 * (Api\V1\OnboardingController), com as mesmas regras (OnboardingService).
 * Contas antigas já têm `onboarding_completed_at` preenchido e são mandadas
 * para o mapa. Nada aqui trava rota do jogo.
 *
 * Prévia: `/boas-vindas?previa=1` abre o onboarding para administradores mesmo
 * já concluído, sem gravar nada (a página não chama as rotas POST).
 */
class OnboardingController extends Controller
{
    /**
     * Sessão de quem se cadastrou no limite de leitura e voltou ao texto sem passar
     * pelo onboarding: o mapa manda para cá na primeira vez que abrir.
     */
    public const PENDING = 'onboarding.pendente';

    public function __construct(private OnboardingService $onboarding) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $user = Auth::user();
        $request->session()->forget(self::PENDING);

        if ($request->boolean('previa') && $user->isAdmin()) {
            return Inertia::render('Onboarding/Index', [
                'legislations' => $this->onboarding->legislations(),
                'challengeDone' => false,
                'yearlyPlan' => $this->onboarding->yearlyPlan(),
                'welcomeOffer' => [
                    'percent_off' => config('subscription.welcome_offer.percent_off'),
                    'expires_at' => now()->addDay()->toIso8601String(),
                ],
                'preview' => true,
            ]);
        }

        if ($this->onboarding->completed($user)) {
            return redirect()->route('play.map');
        }

        return Inertia::render('Onboarding/Index', [
            // Funções: quando a tela da oferta pede só `welcomeOffer` (recarga parcial), o resto
            // nem é calculado e o prazo volta mais rápido
            'legislations' => fn () => $this->onboarding->legislations(),
            'challengeDone' => fn () => $this->onboarding->challengeDone($user),
            'yearlyPlan' => fn () => $this->onboarding->yearlyPlan(),
            'welcomeOffer' => fn () => $this->onboarding->welcomeOffer($user),
            'offerHours' => (int) config('subscription.welcome_offer.hours'),
        ]);
    }

    /**
     * Respostas do quiz + a trilha final. A trilha vai para a mesma seleção que
     * o mapa da web e o app usam, então a personalização vale nos dois.
     */
    public function saveTrail(Request $request): RedirectResponse
    {
        if ($this->onboarding->completed(Auth::user())) {
            return redirect()->route('play.map');
        }

        $this->onboarding->saveTrail(Auth::user(), $request->validate($this->onboarding->trailRules()));

        return back();
    }

    /** O desafio do onboarding conta XP de verdade, uma vez só. */
    public function completeChallenge(): RedirectResponse
    {
        if ($this->onboarding->completed(Auth::user())) {
            return redirect()->route('play.map');
        }

        $this->onboarding->completeChallenge(Auth::user());

        return back();
    }

    /** Liga o relógio das 24h quando a tela da oferta aparece pela primeira vez. */
    public function startOffer(): RedirectResponse
    {
        if ($this->onboarding->completed(Auth::user())) {
            return redirect()->route('play.map');
        }

        $this->onboarding->startOffer(Auth::user());

        return back();
    }

    /**
     * Fim do fluxo. Quem pula antes da oferta não ganha a oferta; quem chega
     * nela segue com as 24h valendo, aceite agora ou não.
     */
    public function finish(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'next' => ['required', Rule::in(['map', 'subscription'])],
        ]);

        $user = Auth::user();
        $this->onboarding->finish($user);

        if ($validated['next'] === 'subscription' && $user->hasWelcomeOffer()) {
            return redirect()->route('subscription.index');
        }

        return redirect()->route('play.map');
    }
}

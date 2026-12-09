<?php

namespace App\Http\Controllers;

use App\Services\PublicLawService;
use App\Services\PublicStudyService;
use Illuminate\Support\Facades\Auth;

/**
 * A landing, em Blade (resources/views/public/home.blade.php): HTML pronto do servidor, sem
 * Vue, para carregar rápido e o Google ler tudo.
 */
class WelcomeController extends Controller
{
    public function index(PublicLawService $lawService, PublicStudyService $studies)
    {
        // Redirecionar usuários logados diretamente para /play
        if (Auth::check()) {
            return redirect()->route('play.map');
        }

        $laws = $lawService->laws();
        $posts = $studies->posts();

        $faqs = [
            ['É grátis?', 'Sim. Você estuda de graça, com uma energia que recarrega com o tempo. O plano Plus dá energia infinita, tira os anúncios e libera todas as legislações, com garantia de 7 dias.'],
            ['Quais leis estão disponíveis?', "Hoje são {$laws->count()} leis, entre elas ".$laws->pluck('title')->take(6)->implode(', ').'. Você escolhe quais entram na sua trilha.'],
            ['Quanto tempo por dia?', 'Uma fase leva poucos minutos. O que mais conta é estudar todo dia: a ofensiva marca os dias seguidos e a revisão traz de volta o que você errou.'],
            ['Funciona no celular?', 'Funciona no navegador do celular e do computador, com o mesmo progresso. Para Android também há um app, em versão beta.'],
            ['De onde vem o texto das leis?', 'Das fontes oficiais, na ordem do código. A página de cada lei traz o link para conferir a versão publicada no Planalto.'],
        ];

        $meta = [
            'title' => 'Memorize Direito: lei seca para concursos e OAB',
            'description' => 'Memorize a lei seca que a banca cobra: complete as lacunas dos artigos, revise o que errou e leia aulas escritas para a prova. '.number_format($lawService->totalArticles(), 0, ',', '.')." artigos de {$laws->count()} leis. Comece grátis.",
            'canonical' => route('home'),
            'json_ld' => [
                '@context' => 'https://schema.org',
                '@graph' => [
                    [
                        '@type' => 'WebSite',
                        'name' => 'Memorize Direito',
                        'url' => route('home'),
                        'inLanguage' => 'pt-BR',
                        'potentialAction' => [
                            '@type' => 'SearchAction',
                            'target' => route('public.search').'?q={search_term_string}',
                            'query-input' => 'required name=search_term_string',
                        ],
                    ],
                    [
                        '@type' => 'FAQPage',
                        'mainEntity' => array_map(fn ($faq) => [
                            '@type' => 'Question',
                            'name' => $faq[0],
                            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq[1]],
                        ], $faqs),
                    ],
                ],
            ],
        ];

        return view('public.home', [
            'meta' => $meta,
            'laws' => $laws,
            'articlesCount' => $lawService->totalArticles(),
            'postsCount' => $posts->count(),
            'latestPosts' => $studies->latest(3, PublicStudyService::TYPE_AULA),
            'faqs' => $faqs,
        ]);
    }
}

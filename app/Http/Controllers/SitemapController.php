<?php

namespace App\Http\Controllers;

use App\Models\Legislation;
use App\Services\PublicLawService;
use App\Services\PublicQuestionService;
use App\Services\PublicStudyService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class SitemapController extends Controller
{
    /**
     * Gera o sitemap principal em XML
     */
    public function index()
    {
        $sitemap = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $sitemap .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        // Sitemap principal das páginas estáticas
        $sitemap .= '  <sitemap>'."\n";
        $sitemap .= '    <loc>'.route('sitemap.main').'</loc>'."\n";
        $sitemap .= '    <lastmod>'.now()->toISOString().'</lastmod>'."\n";
        $sitemap .= '  </sitemap>'."\n";

        // Sitemap das leis
        $sitemap .= '  <sitemap>'."\n";
        $sitemap .= '    <loc>'.route('sitemap.laws').'</loc>'."\n";
        $sitemap .= '    <lastmod>'.now()->toISOString().'</lastmod>'."\n";
        $sitemap .= '  </sitemap>'."\n";

        // Sitemap dos artigos
        $sitemap .= '  <sitemap>'."\n";
        $sitemap .= '    <loc>'.route('sitemap.articles').'</loc>'."\n";
        $sitemap .= '    <lastmod>'.now()->toISOString().'</lastmod>'."\n";
        $sitemap .= '  </sitemap>'."\n";

        // Sitemap dos blocos de cada artigo (incisos, parágrafos, alíneas)
        $sitemap .= '  <sitemap>'."\n";
        $sitemap .= '    <loc>'.route('sitemap.dispositivos').'</loc>'."\n";
        $sitemap .= '    <lastmod>'.now()->toISOString().'</lastmod>'."\n";
        $sitemap .= '  </sitemap>'."\n";

        // Sitemap das aulas e fichamentos
        $sitemap .= '  <sitemap>'."\n";
        $sitemap .= '    <loc>'.route('sitemap.studies').'</loc>'."\n";
        $sitemap .= '    <lastmod>'.now()->toISOString().'</lastmod>'."\n";
        $sitemap .= '  </sitemap>'."\n";

        // Sitemap das questões
        $sitemap .= '  <sitemap>'.'
';
        $sitemap .= '    <loc>'.route('sitemap.questions').'</loc>'.'
';
        $sitemap .= '    <lastmod>'.now()->toISOString().'</lastmod>'.'
';
        $sitemap .= '  </sitemap>'.'
';

        $sitemap .= '</sitemapindex>';

        return response($sitemap, 200, [
            'Content-Type' => 'application/xml',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Sitemap das páginas principais
     */
    public function main()
    {
        $sitemap = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $sitemap .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        // Página inicial
        $sitemap .= $this->addUrl(route('home'), '1.0', 'daily');

        // Páginas públicas principais
        $sitemap .= $this->addUrl(route('public.laws'), '0.9', 'daily');
        $sitemap .= $this->addUrl(route('public.studies'), '0.9', 'daily');
        $sitemap .= $this->addUrl(route('public.questions'), '0.9', 'daily');

        // Páginas legais
        $sitemap .= $this->addUrl(route('privacy-policy'), '0.3', 'monthly');
        $sitemap .= $this->addUrl(route('terms'), '0.3', 'monthly');
        $sitemap .= $this->addUrl(route('cookies'), '0.3', 'monthly');

        $sitemap .= '</urlset>';

        return response($sitemap, 200, [
            'Content-Type' => 'application/xml',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Sitemap das leis (as do mapa, legislations publicadas), com as páginas da lista
     */
    public function laws(PublicLawService $service)
    {
        $sitemap = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $sitemap .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($this->publishedLaws() as $law) {
            $pages = max(1, (int) ceil(count($service->articles($law)) / PublicLawService::ARTICLES_PER_PAGE));
            for ($page = 1; $page <= $pages; $page++) {
                $params = ['slug' => $law->slug] + ($page > 1 ? ['pagina' => $page] : []);
                $sitemap .= $this->addUrl(route('public.law', $params), $page === 1 ? '0.8' : '0.6', 'weekly', $law->updated_at);
            }
        }

        $sitemap .= '</urlset>';

        return response($sitemap, 200, [
            'Content-Type' => 'application/xml',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Sitemap dos artigos: um endereço por artigo de cada lei do mapa
     */
    public function articles(PublicLawService $service)
    {
        $sitemap = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $sitemap .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($this->publishedLaws() as $law) {
            foreach ($service->articles($law) as $article) {
                $url = route('public.article', ['slug' => $law->slug, 'article' => $article['key']]);
                $sitemap .= $this->addUrl($url, '0.7', 'monthly', $law->updated_at);
            }
        }

        $sitemap .= '</urlset>';

        return response($sitemap, 200, [
            'Content-Type' => 'application/xml',
            'Cache-Control' => 'public, max-age=86400', // Cache por 24h para artigos
        ]);
    }

    /**
     * Sitemap dos blocos: a página de cada inciso, parágrafo ou alínea, como o jogo os divide
     * (o caput é a página do artigo, que já está em sitemap-articles). Em cache por um dia.
     */
    public function dispositivos(PublicLawService $service)
    {
        $sitemap = Cache::remember('sitemap-dispositivos', now()->addDay(), function () use ($service) {
            $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
            $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

            foreach ($this->publishedLaws() as $law) {
                foreach ($service->lawDispositivos($law) as [$article, $items]) {
                    foreach ($items as $item) {
                        if ($item['key'] !== null) {
                            $url = route('public.dispositivo', ['slug' => $law->slug, 'article' => $article['key'], 'bloco' => $item['key']]);
                            $xml .= $this->addUrl($url, '0.5', 'monthly', $law->updated_at);
                        }
                    }
                }
            }

            return $xml.'</urlset>';
        });

        return response($sitemap, 200, [
            'Content-Type' => 'application/xml',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /**
     * Sitemap da área de estudos: a página de cada lei (com as páginas da lista) e cada post
     */
    public function studies(PublicStudyService $service)
    {
        $sitemap = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $sitemap .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($service->posts()->groupBy('law_slug') as $slug => $posts) {
            $pages = max(1, (int) ceil($posts->count() / PublicStudyService::PER_PAGE));
            for ($page = 1; $page <= $pages; $page++) {
                $params = ['law' => $slug] + ($page > 1 ? ['pagina' => $page] : []);
                $sitemap .= $this->addUrl(route('public.studies.law', $params), $page === 1 ? '0.7' : '0.5', 'weekly');
            }

            foreach ($posts as $post) {
                $url = route('public.study', ['law' => $slug, 'slug' => $post['slug']]);
                $sitemap .= $this->addUrl($url, '0.7', 'monthly', $post['published_at'] ? Carbon::parse($post['published_at']) : null);
            }
        }

        $sitemap .= '</urlset>';

        return response($sitemap, 200, [
            'Content-Type' => 'application/xml',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Sitemap das questões: a lista de cada lei (com as páginas dela) e cada questão
     */
    public function questions(PublicQuestionService $service)
    {
        $sitemap = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $sitemap .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($service->all()->groupBy('law_slug') as $slug => $questions) {
            $pages = max(1, (int) ceil($questions->count() / PublicQuestionController::PER_PAGE));
            for ($page = 1; $page <= $pages; $page++) {
                $params = ['law' => $slug] + ($page > 1 ? ['pagina' => $page] : []);
                $sitemap .= $this->addUrl(route('public.questions.law', $params), $page === 1 ? '0.7' : '0.5', 'weekly');
            }

            foreach ($questions as $question) {
                $sitemap .= $this->addUrl(route('public.question', ['law' => $slug, 'slug' => $question['slug']]), '0.6', 'monthly');
            }
        }

        $sitemap .= '</urlset>';

        return response($sitemap, 200, [
            'Content-Type' => 'application/xml',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    private function publishedLaws()
    {
        return Legislation::where('status', 'published')->whereNotNull('slug')->orderBy('title')->get();
    }

    /**
     * Helper para adicionar uma URL ao sitemap
     */
    private function addUrl(string $url, string $priority = '0.5', string $changefreq = 'monthly', $lastmod = null): string
    {
        $xml = '  <url>'."\n";
        $xml .= '    <loc>'.htmlspecialchars($url).'</loc>'."\n";
        $xml .= '    <lastmod>'.($lastmod ?? now())->toAtomString().'</lastmod>'."\n";
        $xml .= '    <changefreq>'.$changefreq.'</changefreq>'."\n";
        $xml .= '    <priority>'.$priority.'</priority>'."\n";
        $xml .= '  </url>'."\n";

        return $xml;
    }
}

<?php

// routes\web.php
use App\Http\Controllers\ChallengeController;
use App\Http\Controllers\DisciplineBadgeController;
use App\Http\Controllers\DisciplineProgressController;
use App\Http\Controllers\EmailPreferenceController;
use App\Http\Controllers\GiftController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\PublicProfileController;
use App\Http\Controllers\PublicQuestionController;
use App\Http\Controllers\PublicStudyController;
use App\Http\Controllers\RankingController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StreakController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', [WelcomeController::class, 'index'])->name('home');

// Imagens de badge geradas no admin (públicas: o app as carrega sem token)
Route::get('/discipline-badges/{discipline}/{stars}', [DisciplineBadgeController::class, 'show'])
    ->whereNumber('stars')
    ->name('disciplines.badge');

// === ROTAS PÚBLICAS PARA SEO ===
// Páginas públicas de leis e artigos (sem necessidade de login)
Route::get('/leis', [PublicController::class, 'index'])->name('public.laws');

// Legacy UUID routes with redirect middleware (must come first due to constraints)
Route::get('/leis/{uuid}', [PublicController::class, 'redirectLaw'])
    ->where('uuid', '[0-9a-f-]{36}')
    ->name('public.law.legacy');
Route::get('/leis/{lawUuid}/artigo/{articleUuid}', [PublicController::class, 'redirectArticle'])
    ->where(['lawUuid' => '[0-9a-f-]{36}', 'articleUuid' => '[0-9a-f-]{36}'])
    ->name('public.article.legacy');

// Leis do mapa (legislations.slug) e artigo pelo número ("5", "121-a"). Endereços do
// sistema antigo (artigo/art-5-igualdade) redirecionam no controller
Route::get('/leis/{slug}', [PublicController::class, 'showLaw'])
    ->where('slug', '[a-z0-9-]+')
    ->name('public.law');
Route::get('/leis/{slug}/artigo/{article}', [PublicController::class, 'showArticle'])
    ->where(['slug' => '[a-z0-9-]+', 'article' => '[A-Za-z0-9-]+'])
    ->name('public.article');
// Cada bloco do artigo, como o jogo os divide ("inciso-i", "paragrafo-2-inciso-iii")
Route::get('/leis/{slug}/artigo/{article}/{bloco}', [PublicController::class, 'showDispositivo'])
    ->where(['slug' => '[a-z0-9-]+', 'article' => '[A-Za-z0-9-]+', 'bloco' => '[a-z0-9-]+'])
    ->name('public.dispositivo');
Route::get('/buscar', [PublicController::class, 'search'])->name('public.search');

// Área de estudos: as aulas e os fichamentos publicados, como posts (Blade, com limite de
// leitura para quem não entrou)
Route::get('/estudos', [PublicStudyController::class, 'index'])->name('public.studies');
Route::get('/estudos/{law}', [PublicStudyController::class, 'law'])
    ->where('law', '[a-z0-9-]+')
    ->name('public.studies.law');
Route::get('/estudos/{law}/{slug}', [PublicStudyController::class, 'show'])
    ->where(['law' => '[a-z0-9-]+', 'slug' => '[a-z0-9-]+'])
    ->name('public.study');

// Cada questão das aulas tem página própria, e cada lei a lista das dela
Route::get('/questoes', [PublicQuestionController::class, 'index'])->name('public.questions');
Route::get('/questoes/{law}', [PublicQuestionController::class, 'law'])
    ->where('law', '[a-z0-9-]+')
    ->name('public.questions.law');
Route::get('/questoes/{law}/{slug}', [PublicQuestionController::class, 'show'])
    ->where(['law' => '[a-z0-9-]+', 'slug' => '[a-z0-9-]+'])
    ->name('public.question');

// === ROTAS DO SITEMAP PARA SEO ===
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap.index');
Route::get('/sitemap-main.xml', [SitemapController::class, 'main'])->name('sitemap.main');
Route::get('/sitemap-laws.xml', [SitemapController::class, 'laws'])->name('sitemap.laws');
Route::get('/sitemap-articles.xml', [SitemapController::class, 'articles'])->name('sitemap.articles');
Route::get('/sitemap-dispositivos.xml', [SitemapController::class, 'dispositivos'])->name('sitemap.dispositivos');
Route::get('/sitemap-studies.xml', [SitemapController::class, 'studies'])->name('sitemap.studies');
Route::get('/sitemap-questions.xml', [SitemapController::class, 'questions'])->name('sitemap.questions');

// Rotas das páginas legais
Route::get('/privacy-policy', function () {
    return Inertia::render('PrivacyPolicy');
})->name('privacy-policy');

Route::get('/cookies', function () {
    return Inertia::render('Cookies');
})->name('cookies');

Route::get('/terms', function () {
    return Inertia::render('Terms');
})->name('terms');

Route::get('dashboard', function () {
    return redirect()->route('play.map');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware(['auth'])->group(function () {
    // === ONBOARDING (só o cadastro web manda para cá) ===
    Route::get('/boas-vindas', [OnboardingController::class, 'show'])->name('onboarding.show');
    Route::post('/boas-vindas/trilha', [OnboardingController::class, 'saveTrail'])->name('onboarding.trail');
    Route::post('/boas-vindas/desafio', [OnboardingController::class, 'completeChallenge'])->name('onboarding.challenge');
    Route::post('/boas-vindas/oferta', [OnboardingController::class, 'startOffer'])->name('onboarding.offer');
    Route::post('/boas-vindas/concluir', [OnboardingController::class, 'finish'])->name('onboarding.finish');

    // === ROTAS DE DESAFIOS ===
    // Desafios públicos
    Route::get('/challenges', [ChallengeController::class, 'index'])->name('challenges.index');
    Route::get('/challenges/create', [ChallengeController::class, 'create'])->name('challenges.create');
    Route::post('/challenges', [ChallengeController::class, 'store'])->name('challenges.store');

    // Meus desafios
    Route::get('/my-challenges', [ChallengeController::class, 'myIndex'])->name('challenges.my-index');

    // Detalhes e participação em desafios (usando model binding com uuid)
    Route::get('/challenges/{challenge:uuid}', [ChallengeController::class, 'show'])->name('challenges.show');
    Route::get('/challenges/{challenge:uuid}/edit', [ChallengeController::class, 'edit'])->name('challenges.edit');
    Route::put('/challenges/{challenge:uuid}', [ChallengeController::class, 'update'])->name('challenges.update');
    Route::delete('/challenges/{challenge:uuid}', [ChallengeController::class, 'destroy'])->name('challenges.destroy');

    // Participação nos desafios
    Route::post('/challenges/{challenge:uuid}/join', [ChallengeController::class, 'join'])->name('challenges.join');
    Route::get('/challenges/{challenge:uuid}/map', [ChallengeController::class, 'map'])->name('challenges.map');

    Route::get('/challenges/{challenge:uuid}/phase/{phaseNumber}', [ChallengeController::class, 'phase'])
        ->where('phaseNumber', '[0-9]+')
        ->name('challenges.phase');
    Route::post('/challenges/{challenge:uuid}/progress', [ChallengeController::class, 'saveProgress'])->name('challenges.progress');

    // Rotas de assinatura
    Route::get('/subscription', [SubscriptionController::class, 'index'])->name('subscription.index');
    Route::post('/subscription', [SubscriptionController::class, 'subscribe'])->name('subscription.subscribe');
    Route::post('/subscription/cancel', [SubscriptionController::class, 'cancel'])->name('subscription.cancel');
    Route::post('/subscription/resume', [SubscriptionController::class, 'resume'])->name('subscription.resume');
    Route::post('/subscription/validate-coupon', [SubscriptionController::class, 'validateCoupon'])->name('subscription.validate-coupon');

    // Rota de ranking
    Route::get('/ranking', [RankingController::class, 'index'])->name('ranking.index');

    // Perfil que um usuário vê de outro, aberto pelo ranking
    Route::get('/perfil/{user:uuid}', [PublicProfileController::class, 'show'])->name('profiles.show');

    // Rota de ofensiva (streak)
    Route::get('/ofensiva', [StreakController::class, 'index'])->name('ofensiva.index');

    // Rota de progresso por disciplina
    Route::get('/disciplines', [DisciplineProgressController::class, 'index'])->name('disciplines.index');
});

// === LEMBRETES POR E-MAIL (abrem sem login, pelo link do e-mail) ===
// Presente do lembrete: o uuid do lembrete é a chave.
Route::get('/presente/{reengagementEmail:uuid}', [GiftController::class, 'show'])->name('gift.show');
Route::post('/presente/{reengagementEmail:uuid}', [GiftController::class, 'claim'])
    ->middleware('throttle:10,1')
    ->name('gift.claim');

// Descadastro por link assinado. O POST aceita o "cancelar inscrição" do Gmail (sem CSRF, ver bootstrap/app.php).
Route::middleware('signed:relative')->group(function () {
    Route::get('/emails/sair/{user}', [EmailPreferenceController::class, 'show'])->name('emails.unsubscribe');
    Route::post('/emails/sair/{user}', [EmailPreferenceController::class, 'unsubscribe'])->name('emails.unsubscribe.confirm');
    Route::post('/emails/voltar/{user}', [EmailPreferenceController::class, 'resubscribe'])->name('emails.resubscribe');
});

// Rota para o webhook do Stripe - sem verificação CSRF
Route::post('/stripe/webhook', [\App\Http\Controllers\StripeWebhookController::class, 'handleWebhook'])
    ->middleware(['stripe'])
    ->withoutMiddleware(['web', 'csrf'])
    ->name('cashier.webhook');

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
require __DIR__.'/admin.php';
require __DIR__.'/beta.php';
require __DIR__.'/legado.php';

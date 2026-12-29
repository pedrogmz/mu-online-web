<?php

namespace Tests\Feature;

use App\Models\Administrator;
use App\Models\NewsPost;
use App\Models\WebsiteSetting;
use App\Website\WebsiteSettingsManager;
use Database\Seeders\ContentPageSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Verifies the Spanish website and the branding a deployment sets without an administrator.
 */
final class SpanishWebsiteTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * Confirms every Spanish text exists in English with the same placeholders.
     */
    public function test_spanish_texts_match_the_english_ones(): void
    {
        $englishTexts = Arr::dot(require lang_path('en/ui.php'));
        $spanishTexts = Arr::dot(require lang_path('es/ui.php'));

        foreach ($spanishTexts as $key => $spanishText) {
            $this->assertArrayHasKey($key, $englishTexts);
            $this->assertSame(
                $this->placeholders((string) $englishTexts[$key]),
                $this->placeholders((string) $spanishText),
                $key,
            );
        }
    }

    /**
     * Confirms the public pages of every theme are Spanish and the rest falls back to English.
     */
    #[TestWith(['muonline'])]
    #[TestWith(['aether'])]
    #[TestWith(['devias'])]
    #[TestWith(['noria'])]
    public function test_public_pages_are_shown_in_spanish(string $themeSlug): void
    {
        WebsiteSetting::query()->create(['theme_slug' => $themeSlug]);
        $this->post('/locale/es')->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertSee('lang="es"', false)
            ->assertSee('Empezar a jugar')
            ->assertDontSee('Start playing');
        $this->get('/login')->assertOk()->assertSee('Contraseña');
        $this->get('/rankings')->assertOk()->assertSee('Mejores jugadores');
        $this->get('/events')->assertOk()->assertSee('Eventos y actividades');
        $this->get('/missing-page')->assertNotFound()->assertSee('Página no encontrada');
        $this->assertSame('Save', __('ui.social.save'));
    }

    /**
     * Confirms the starting attributes of the classes are Spanish.
     */
    public function test_class_attributes_are_shown_in_spanish(): void
    {
        WebsiteSetting::query()->create(['theme_slug' => 'noria']);

        $this->withSession(['locale' => 'es'])->get('/')->assertOk()->assertSee('Fuerza')->assertDontSee('Strength');
    }

    /**
     * Confirms the configured first language applies until the visitor chooses another one.
     */
    public function test_configured_language_is_the_first_one(): void
    {
        config()->set('app.locale', 'es');

        $this->get('/')->assertOk()->assertSee('Empezar a jugar');
        $this->post('/locale/en')->assertRedirect();
        $this->get('/')->assertOk()->assertSee('Start playing');
    }

    /**
     * Confirms a deployment sets the brand and the game address, and an administrator can replace both.
     */
    public function test_deployment_sets_the_brand_and_the_game_address(): void
    {
        config()->set('website.brand_title', 'KryonMU');
        config()->set('website.web_client_url', 'https://play.example.com');

        $this->get('/')
            ->assertOk()
            ->assertSee('KryonMU')
            ->assertDontSee('MUONLINE')
            ->assertSee('No download needed.')
            ->assertSeeInOrder(['<h1', 'href="https://play.example.com"', 'Start playing', 'href="'.route('register').'"', 'Create account'], false);

        WebsiteSetting::query()->create([
            'theme_slug' => 'muonline',
            'brand_title' => 'OtherMU',
            'web_client_url' => 'https://other.example.com',
        ]);
        $this->app->make(WebsiteSettingsManager::class)->forget();

        $this->get('/')
            ->assertOk()
            ->assertSee('OtherMU')
            ->assertSee('href="https://other.example.com"', false)
            ->assertDontSee('https://play.example.com');
    }

    /**
     * Confirms every theme and the error page use the deployment images until a logo is uploaded.
     */
    #[TestWith(['muonline'])]
    #[TestWith(['aether'])]
    #[TestWith(['devias'])]
    #[TestWith(['noria'])]
    public function test_deployment_sets_the_logo(string $themeSlug): void
    {
        config()->set('website.logo_path', 'images/brand/kryon-logo.png');
        config()->set('website.share_image_path', 'images/brand/kryon-share.png');
        config()->set('website.icon_path', 'images/brand/kryon-icon.png');
        $setting = WebsiteSetting::query()->create(['theme_slug' => $themeSlug]);

        $this->assertFileExists(public_path('images/brand/kryon-logo.png'));
        $this->assertFileExists(public_path('images/brand/kryon-share.png'));
        $this->assertFileExists(public_path('images/brand/kryon-icon.png'));
        $this->get('/')
            ->assertOk()
            ->assertSee('src="'.asset('images/brand/kryon-logo.png').'"', false)
            ->assertSee('content="'.asset('images/brand/kryon-share.png').'"', false)
            ->assertSee('href="'.asset('images/brand/kryon-icon.png').'"', false);
        $this->get('/missing-page')->assertNotFound()->assertSee('kryon-logo.png');

        $setting->update(['logo_path' => 'website/own-logo.png']);
        $this->app->make(WebsiteSettingsManager::class)->forget();

        $this->get('/')->assertOk()->assertSee('website/own-logo.png')->assertDontSee('kryon-logo.png');
    }

    /**
     * Confirms seeded pages gain their Spanish text, but edited ones are left alone.
     */
    public function test_legal_pages_gain_their_spanish_text(): void
    {
        $this->seed(ContentPageSeeder::class);
        NewsPost::query()->update(['title_es' => null, 'excerpt_es' => null, 'body_es' => null]);
        NewsPost::query()->where('slug', 'terms-of-use')->update(['body_en' => 'Own terms']);

        $this->seed(ContentPageSeeder::class);

        $this->withSession(['locale' => 'es'])
            ->get('/pages/cookies')
            ->assertOk()
            ->assertSee('Política de cookies');
        $this->get('/pages/terms-of-use')->assertOk()->assertSee('Own terms');
    }

    /**
     * Confirms an administrator can write a Spanish article.
     */
    public function test_administrator_can_write_spanish_news(): void
    {
        $this->actingAs(Administrator::factory()->create(), 'admin');
        $this->get(route('admin.news-posts.index'))->assertOk()->assertSee('name="body_es"', false);

        $this->post(route('admin.news-posts.store'), [
            'slug' => 'opening',
            'type' => 'news',
            'title_en' => 'Opening',
            'title_es' => 'Apertura',
            'excerpt_en' => 'We open.',
            'excerpt_es' => 'Abrimos.',
            'body_en' => 'We open today.',
            'body_es' => 'Abrimos hoy.',
            'status' => 'published',
        ])->assertSessionHasNoErrors();

        $this->withSession(['locale' => 'es'])
            ->get('/news/opening')
            ->assertOk()
            ->assertSee('Apertura')
            ->assertSee('Abrimos hoy.');
    }

    /**
     * Lists the placeholders of one text in a stable order.
     *
     * @return list<string>
     */
    private function placeholders(string $text): array
    {
        preg_match_all('/:[a-z_]+/', $text, $matches);
        $placeholders = $matches[0];
        sort($placeholders);

        return $placeholders;
    }
}

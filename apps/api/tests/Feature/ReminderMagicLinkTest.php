<?php

namespace Tests\Feature;

use App\Mail\MenuStaleReminder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Relances J+7 / J+14 : lien magique signé dans l'email (parent #25, ticket #35,
 * ADR-010, TDD : écrits AVANT le code).
 *
 * Le lien envoyé doit être la même URL web signée que `restaurant:link`
 * ({FRONTEND_URL}/fr/r/{slug}?expires=…&signature=…), avec l'expiration
 * du lien magique. Le calendrier et la sélection des restaurants restent
 * ceux du lot fraîcheur.
 */
class ReminderMagicLinkTest extends TestCase
{
    use SeedsTestDatabase;

    private const SLUG = 'le-palais-beninois';

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        Mail::fake();

        DB::table('restaurants')->update(['menu_updated_at' => null]);
    }

    public function test_j7_reminder_contains_a_signed_web_magic_link(): void
    {
        $this->staleSince(self::SLUG, 8);

        Artisan::call('restaurants:remind-stale');

        $link = $this->magicLinkIn($this->sentReminder('rappel', self::SLUG));

        $this->assertStringStartsWith($this->webPrefix(self::SLUG), $link);
        $this->assertNotNull($this->queryParam($link, 'expires'));
        $this->assertNotNull($this->queryParam($link, 'signature'));
        $this->assertStringNotContainsString('/api/v1/r/', $link);

        $this->assertLinkOpensTheRestaurateurScreen($link);
    }

    public function test_j14_urge_contains_a_signed_web_magic_link(): void
    {
        $this->staleSince(self::SLUG, 15);

        Artisan::call('restaurants:remind-stale');

        $link = $this->magicLinkIn($this->sentReminder('relance', self::SLUG));

        $this->assertStringStartsWith($this->webPrefix(self::SLUG), $link);
        $this->assertNotNull($this->queryParam($link, 'expires'));
        $this->assertNotNull($this->queryParam($link, 'signature'));

        $this->assertLinkOpensTheRestaurateurScreen($link);
    }

    public function test_reminder_link_uses_the_magic_link_expiration(): void
    {
        $this->staleSince(self::SLUG, 8);

        $before = now()->getTimestamp();

        Artisan::call('restaurants:remind-stale');

        $link = $this->magicLinkIn($this->sentReminder('rappel', self::SLUG));
        $expires = (int) $this->queryParam($link, 'expires');

        $this->assertSame(
            (int) config('magic_link.days'),
            (int) round(($expires - $before) / 86400),
            'L’expiration de la relance doit être la durée du lien magique.',
        );
    }

    public function test_missing_owner_email_does_not_break_the_reminder_command(): void
    {
        $this->staleSince(self::SLUG, 8);
        $this->staleSince('pasta-paradise', 15);

        $ownerId = DB::table('restaurants')->where('slug', 'pasta-paradise')->value('owner_id');
        $originalEmail = DB::table('users')->where('id', $ownerId)->value('email');

        try {
            DB::table('users')->where('id', $ownerId)->update(['email' => '']);

            $exit = Artisan::call('restaurants:remind-stale');

            $this->assertSame(0, $exit);
            $this->assertSame('Rappels envoyés : 1 ; relances : 0.', trim(Artisan::output()));
            $this->assertSame(1, $this->reminderCount());
            $this->assertSame(self::SLUG, $this->sentReminder('rappel', self::SLUG)->restaurant->slug);
        } finally {
            DB::table('users')->where('id', $ownerId)->update(['email' => $originalEmail]);
        }
    }

    /**
     * Le calendrier et la sélection J+7 / J+14 restent ceux du lot fraîcheur :
     * un menu de 6 jours n'est pas relancé, 12 jours donne un rappel,
     * 15 jours une relance.
     */
    public function test_reminder_calendar_is_unchanged(): void
    {
        $this->staleSince(self::SLUG, 6);
        $this->staleSince('pasta-paradise', 12);
        $this->staleSince('sushis-zen', 15);

        Artisan::call('restaurants:remind-stale');

        $this->assertSame(2, $this->reminderCount());
        $this->sentReminder('rappel', 'pasta-paradise');
        $this->sentReminder('relance', 'sushis-zen');
    }

    private function staleSince(string $slug, int $days): void
    {
        DB::table('restaurants')->where('slug', $slug)
            ->update(['menu_updated_at' => now()->subDays($days)]);
    }

    private function reminderCount(): int
    {
        return Mail::sent(MenuStaleReminder::class)->count();
    }

    private function sentReminder(string $type, string $slug): MenuStaleReminder
    {
        $found = Mail::sent(MenuStaleReminder::class)->first(
            fn (MenuStaleReminder $mail) => $mail->reminderType === $type
                && $mail->restaurant->slug === $slug,
        );

        $this->assertInstanceOf(
            MenuStaleReminder::class,
            $found,
            "Aucun email {$type} trouvé pour {$slug}.",
        );

        return $found;
    }

    /**
     * Extrait le lien de l'ancre « Ouvrir mon espace restaurateur » du HTML
     * rendu, puis retire les entités HTML.
     */
    private function magicLinkIn(MenuStaleReminder $mail): string
    {
        $html = $mail->render();

        $this->assertSame(
            1,
            preg_match('/<a href="([^"]+)">Ouvrir mon espace restaurateur<\/a>/', $html, $matches),
            'L’email doit contenir le lien vers l’espace restaurateur.',
        );

        return html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5);
    }

    /**
     * Le lien web ouvre /fr/r/{slug} et sa signature, transmise par la page,
     * ouvre réellement la lecture signée (écran #34).
     */
    private function assertLinkOpensTheRestaurateurScreen(string $link): void
    {
        $this->assertSame(
            '/fr/r/'.self::SLUG,
            parse_url($link, PHP_URL_PATH),
            'Le lien doit ouvrir l’écran restaurateur, pas une route API.',
        );

        $this->getJson('/api/v1/r/'.self::SLUG.'?'.(string) parse_url($link, PHP_URL_QUERY))
            ->assertOk()
            ->assertJsonPath('restaurant.slug', self::SLUG);
    }

    private function webPrefix(string $slug): string
    {
        return rtrim((string) config('magic_link.web_url'), '/').'/fr/r/'.$slug.'?';
    }

    private function queryParam(string $url, string $key): ?string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query[$key] ?? null;
    }
}

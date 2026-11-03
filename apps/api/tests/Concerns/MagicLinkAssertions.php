<?php

namespace Tests\Concerns;

/**
 * Assertions partagées des liens magiques (tickets #33 et #35, dette #38) :
 * préfixe d'URL web, extraction d'un paramètre de requête et ouverture
 * réelle de la lecture signée. Factorise les ~30 lignes dupliquées entre
 * RestaurateurMagicLinkTest et ReminderMagicLinkTest : le format du lien
 * ne se met à jour qu'à un seul endroit.
 */
trait MagicLinkAssertions
{
    protected function webLinkPrefix(string $slug): string
    {
        return rtrim((string) config('magic_link.web_url'), '/')
            .'/'.trim((string) config('magic_link.web_locale', 'fr'), '/')
            .'/r/'.$slug.'?';
    }

    protected function queryParam(string $url, string $key): ?string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query[$key] ?? null;
    }

    /**
     * La page web transmet expires + signature à l'API : le préfixe prouve
     * que le lien ouvre l'écran (pas une route API) et la requête obtenue
     * ouvre réellement la lecture signée.
     */
    protected function assertWebUrlOpensRead(string $webUrl, string $slug): void
    {
        $this->assertStringStartsWith($this->webLinkPrefix($slug), $webUrl);
        $this->assertNotNull($this->queryParam($webUrl, 'expires'));
        $this->assertNotNull($this->queryParam($webUrl, 'signature'));
        $this->assertStringNotContainsString('/api/v1/r/', $webUrl);

        $this->getJson('/api/v1/r/'.$slug.'?'.(string) parse_url($webUrl, PHP_URL_QUERY))
            ->assertOk()
            ->assertJsonPath('restaurant.slug', $slug);
    }
}

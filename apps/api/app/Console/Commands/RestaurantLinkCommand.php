<?php

namespace App\Console\Commands;

use App\Models\Restaurant;
use App\Services\MagicLinkGenerator;
use Illuminate\Console\Command;

class RestaurantLinkCommand extends Command
{
    protected $signature = 'restaurant:link
        {slug : Slug du restaurant}
        {--days= : Durée de validité en jours (défaut configuré)}';

    protected $description = 'Génère un lien magique signé pour un restaurateur (ADR-010)';

    public function handle(MagicLinkGenerator $links): int
    {
        $slug = $this->argument('slug');
        $restaurant = Restaurant::where('slug', $slug)->first();

        if ($restaurant === null) {
            $this->error("Restaurant introuvable : {$slug}.");

            return self::FAILURE;
        }

        $days = $this->option('days');

        $this->line($links->webUrl(
            $restaurant,
            $links->expiresAt($days === null ? null : (int) $days),
        ));

        return self::SUCCESS;
    }
}

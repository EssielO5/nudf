<?php

namespace App\Console\Commands;

use App\MagicLink\MagicLinkGenerator;
use App\Models\Restaurant;
use Illuminate\Console\Command;

class RestaurantLinkCommand extends Command
{
    protected $signature = 'restaurant:link
        {slug : Slug du restaurant}';

    protected $description = 'Génère un lien magique signé pour un restaurateur (ADR-010, 30 jours via config/magic_link.php)';

    public function handle(MagicLinkGenerator $links): int
    {
        $slug = $this->argument('slug');
        $restaurant = Restaurant::where('slug', $slug)->first();

        if ($restaurant === null) {
            $this->error("Restaurant introuvable : {$slug}.");

            return self::FAILURE;
        }

        $this->line($links->webUrl($restaurant));

        return self::SUCCESS;
    }
}

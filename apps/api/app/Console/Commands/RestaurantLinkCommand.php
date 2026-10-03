<?php

namespace App\Console\Commands;

use App\Models\Restaurant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\URL;

class RestaurantLinkCommand extends Command
{
    protected $signature = 'restaurant:link
        {slug : Slug du restaurant}
        {--days=30 : Durée de validité en jours}';

    protected $description = 'Génère un lien magique signé pour un restaurateur (ADR-010)';

    public function handle(): int
    {
        $slug = $this->argument('slug');

        if (! Restaurant::where('slug', $slug)->exists()) {
            $this->error("Restaurant introuvable : {$slug}.");

            return self::FAILURE;
        }

        $url = URL::signedRoute(
            'api.v1.r.verify',
            ['restaurant' => $slug],
            now()->addDays((int) $this->option('days'))
        );

        $this->line($url);

        return self::SUCCESS;
    }
}

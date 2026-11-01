<?php

namespace App\Console\Commands;

use App\Mail\MenuStaleReminder;
use App\Models\Restaurant;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Mail;

class RemindStaleMenusCommand extends Command
{
    protected $signature = 'restaurants:remind-stale';

    protected $description = 'Relance les restaurateurs aux menus non vérifiés (J+7 rappel, J+14 relance - ADR-010)';

    public function handle(): int
    {
        $reminded = $this->remind(
            Restaurant::with('owner')->whereNotNull('menu_updated_at')
                ->whereBetween('menu_updated_at', [now()->subDays(13), now()->subDays(7)])
                ->get(),
            'rappel'
        );

        $urged = $this->remind(
            Restaurant::with('owner')->whereNotNull('menu_updated_at')
                ->where('menu_updated_at', '<', now()->subDays(14))
                ->get(),
            'relance'
        );

        $this->info("Rappels envoyés : {$reminded} ; relances : {$urged}.");

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, Restaurant>  $restaurants
     */
    private function remind(Collection $restaurants, string $type): int
    {
        $sent = 0;

        foreach ($restaurants as $restaurant) {
            if ($restaurant->owner === null || $restaurant->owner->email === null) {
                continue;
            }

            Mail::to($restaurant->owner->email)->send(new MenuStaleReminder($restaurant, $type));
            $sent++;
        }

        return $sent;
    }
}

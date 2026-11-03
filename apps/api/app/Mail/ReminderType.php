<?php

namespace App\Mail;

/**
 * Cadence de relance des menus non vérifiés (ADR-010) : rappel J+7,
 * relance J+14. Un enum plutôt que des chaînes nues pour qu'une faute
 * de frappe échoue à l'exécution au lieu de passer silencieuse.
 */
enum ReminderType: string
{
    case Rappel = 'rappel';
    case Relance = 'relance';
}

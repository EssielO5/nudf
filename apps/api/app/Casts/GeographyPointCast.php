<?php

declare(strict_types=1);

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Cast custom pour gérer les colonnes geography(Point, 4326) de PostGIS.
 *
 * Le driver PDO PostgreSQL retourne les colonnes geography sous forme de
 * chaîne hexadécimale (EWKB). Pour obtenir des coordonnées exploitables,
 * nous utilisons ST_AsText pour la lecture et un format WKT pour l'écriture.
 */
class GeographyPointCast implements CastsAttributes
{
    /**
     * Cast from the database to the application.
     *
     * @param Model $model
     * @param string $key
     * @param mixed $value The value returned by PDO (hex string for geography)
     * @param array $attributes
     * @return array|null ['lat' => float, 'lng' => float]
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        if (is_null($value)) {
            return null;
        }

        // Si la valeur est déjà du WKT (cas où ST_AsText a été utilisé dans la requête)
        if (is_string($value) && preg_match('/POINT\(([-+]?\d*\.?\d+)\s+([-+]?\d*\.?\d+)\)/i', $value, $matches)) {
            return [
                'lng' => (float) $matches[1],
                'lat' => (float) $matches[2],
            ];
        }

        // Sinon, on traite la valeur hexadécimale EWKB.
        // On demande à PostGIS de convertir la valeur brute via ST_AsText.
        try {
            // On utilise un bind pour éviter les injections et gérer le cast geography.
            $result = DB::select("SELECT ST_AsText(?::geography) as text", [$value]);
            $pointText = $result[0]->text ?? null;

            if ($pointText && preg_match('/POINT\(([-+]?\d*\.?\d+)\s+([-+]?\d*\.?\d+)\)/i', $pointText, $matches)) {
                return [
                    'lng' => (float) $matches[1],
                    'lat' => (float) $matches[2],
                ];
            }
        } catch (\Exception $e) {
            return null;
        }

        return null;
    }

    /**
     * Cast from the application to the database.
     *
     * @param Model $model
     * @param string $key
     * @param mixed $value ['lat' => float, 'lng' => float]
     * @param array $attributes
     * @return string WKT representation
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if (is_null($value)) {
            return null;
        }

        if (is_array($value) && isset($value['lat'], $value['lng'])) {
            // PostGIS order: Longitude, then Latitude.
            return sprintf('POINT(%f %f)', $value['lng'], $value['lat']);
        }

        throw new \InvalidArgumentException("GeographyPointCast expects an array with 'lat' and 'lng' keys.");
    }
}

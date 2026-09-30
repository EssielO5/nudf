<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Lot 0-C (plan_test.md §0.7) : la base DOIT être exécutable et PostGIS correct.
 *
 * Prérequis : base de test dédiée `nudutin_test` (cf. phpunit.xml), créée une fois via :
 *     docker compose exec postgres psql -U nudutin -d postgres -c "CREATE DATABASE nudutin_test;"
 * Le setUp migre (SANS fresh, consigne projet) + seed si vide — rejouable à volonté.
 */
class PostgisProximityTest extends TestCase
{
    private const COTONOU = 'POINT(2.4357 6.3654)'; // lon/lat WGS84.

    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate', ['--force' => true]);

        if (DB::table('restaurants')->count() === 0) {
            Artisan::call('db:seed', ['--force' => true]);
        }
    }

    public function test_postgis_extension_is_available(): void
    {
        $version = DB::selectOne('SELECT postgis_version() AS v')->v;

        $this->assertNotEmpty($version);
    }

    public function test_restaurants_location_is_geography(): void
    {
        // geometry (degrés) au lieu de geography (mètres) = bug silencieux
        // garanti sur la recherche de proximité (audit §1.4, lot 0-C).
        $type = DB::selectOne(
            "SELECT udt_name FROM information_schema.columns WHERE table_name = 'restaurants' AND column_name = 'location'"
        )->udt_name;

        $this->assertSame('geography', $type);
    }

    public function test_st_dwithin_returns_meter_distances(): void
    {
        $rows = DB::select(
            'SELECT slug, ST_Distance(location, ST_GeogFromText(?)) AS m
             FROM restaurants
             WHERE ST_DWithin(location, ST_GeogFromText(?), 5000)
             ORDER BY m',
            [self::COTONOU, self::COTONOU]
        );

        // Les 5 seedés sont dans un rayon de 5 km ; le 1er est au point exact.
        $this->assertCount(5, $rows);
        $this->assertSame('le-palais-beninois', $rows[0]->slug);
        $this->assertEqualsWithDelta(0.0, (float) $rows[0]->m, 0.1);

        // Garde-fou unités : en geometry (degrés), la distance max serait < 1.
        $this->assertGreaterThan(1000, (float) $rows[count($rows) - 1]->m);
    }
}

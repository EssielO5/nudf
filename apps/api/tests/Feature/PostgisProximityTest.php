<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Lot 0-C (plan_test.md §0.7), MAJ #49 (50 restos seedés, 10 dans un rayon de 5 km).
 *
 * Prérequis : base de test dédiée `nudutin_test` (cf. phpunit.xml), créée une fois via :
 *     docker compose exec postgres psql -U nudutin -d postgres -c "CREATE DATABASE nudutin_test;"
 */
class PostgisProximityTest extends TestCase
{
    use SeedsTestDatabase;

    private const COTONOU = 'POINT(2.4357 6.3654)'; // lon/lat WGS84.

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();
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

        // 10 seedés dans un rayon de 5 km (40 hors zone) ; le 1er au point exact.
        $this->assertCount(10, $rows);
        $this->assertSame('le-palais-beninois', $rows[0]->slug);
        $this->assertEqualsWithDelta(0.0, (float) $rows[0]->m, 0.1);

        $distances = array_map(fn ($row) => (float) $row->m, $rows);
        $sorted = $distances;
        sort($sorted);
        $this->assertSame($sorted, $distances);

        // Garde-fou unités : en geometry (degrés), la distance max serait < 1.
        $this->assertGreaterThan(1000, end($distances));
        $this->assertLessThan(5000, end($distances));
    }
}

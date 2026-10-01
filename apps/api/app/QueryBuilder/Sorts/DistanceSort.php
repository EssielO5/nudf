<?php

namespace App\QueryBuilder\Sorts;

use Illuminate\Database\Eloquent\Builder;
use Spatie\QueryBuilder\Sorts\Sort;

class DistanceSort implements Sort
{
    public function __construct(
        private readonly float $longitude,
        private readonly float $latitude,
    ) {}

    public function __invoke(Builder $query, bool $descending, string $property): void
    {
        $direction = $descending ? 'DESC' : 'ASC';
        $point = sprintf('POINT(%F %F)', $this->longitude, $this->latitude);

        $query->orderByRaw('ST_Distance(location, ST_GeogFromText(?)) '.$direction, [$point]);
    }
}

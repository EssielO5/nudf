<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RestaurantStatsRequest extends FormRequest
{
    public const DEFAULT_PERIOD = '7d';

    private const PERIODS = ['today', '7d', '30d'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'period' => ['nullable', Rule::in(self::PERIODS)],
            'restaurant' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9\-]+$/'],
        ];
    }

    public function period(): string
    {
        $period = $this->input('period');

        return is_string($period) && in_array($period, self::PERIODS, true)
            ? $period
            : self::DEFAULT_PERIOD;
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function range(): array
    {
        $timezone = (string) config('analytics.timezone', 'Africa/Porto-Novo');
        $today = CarbonImmutable::now($timezone)->startOfDay();

        return match ($this->period()) {
            'today' => [$today, $today],
            '30d' => [$today->subDays(29), $today],
            default => [$today->subDays(6), $today],
        };
    }
}

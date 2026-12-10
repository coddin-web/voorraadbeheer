<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\LotFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $title
 * @property string|null $make
 * @property string|null $model
 * @property int|null $build_year
 * @property int|null $mileage_km
 * @property int|null $starting_price_cents
 * @property int|null $purchase_price_cents
 * @property CarbonImmutable|null $closes_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Lot extends Model
{
    /** @use HasFactory<LotFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'title',
        'make',
        'model',
        'build_year',
        'mileage_km',
        'starting_price_cents',
        'purchase_price_cents',
        'closes_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'build_year' => 'integer',
            'mileage_km' => 'integer',
            'starting_price_cents' => 'integer',
            'purchase_price_cents' => 'integer',
            'closes_at' => 'immutable_datetime',
        ];
    }
}

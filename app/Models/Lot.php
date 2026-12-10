<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AuctionPlatform;
use Carbon\CarbonImmutable;
use Database\Factories\LotFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property AuctionPlatform|null $platform
 * @property string|null $external_id
 * @property string $title
 * @property string|null $subtitle
 * @property string|null $make
 * @property string|null $model
 * @property int|null $build_year
 * @property int|null $mileage_km
 * @property int|null $starting_price_cents
 * @property int|null $purchase_price_cents
 * @property int|null $original_purchase_price_cents
 * @property string|null $original_currency
 * @property string|null $exchange_rate
 * @property CarbonImmutable|null $exchange_rate_date
 * @property CarbonImmutable|null $closes_at
 * @property CarbonImmutable|null $synced_at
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
        'platform',
        'external_id',
        'title',
        'subtitle',
        'make',
        'model',
        'build_year',
        'mileage_km',
        'starting_price_cents',
        'purchase_price_cents',
        'original_purchase_price_cents',
        'original_currency',
        'exchange_rate',
        'exchange_rate_date',
        'closes_at',
        'synced_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'platform' => AuctionPlatform::class,
            'build_year' => 'integer',
            'mileage_km' => 'integer',
            'starting_price_cents' => 'integer',
            'purchase_price_cents' => 'integer',
            'original_purchase_price_cents' => 'integer',
            'exchange_rate' => 'decimal:8',
            'exchange_rate_date' => 'immutable_date',
            'closes_at' => 'immutable_datetime',
            'synced_at' => 'immutable_datetime',
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FuelType;
use App\Enums\VehicleStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $stock_number
 * @property string $make
 * @property string $model
 * @property int $build_year
 * @property int $mileage_km
 * @property FuelType $fuel_type
 * @property string|null $colour
 * @property int $purchase_price_cents
 * @property int $asking_price_cents
 * @property VehicleStatus $status
 * @property CarbonImmutable $listed_at
 * @property CarbonImmutable|null $sold_at
 * @property CarbonImmutable|null $stale_since
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Branch $branch
 */
final class Vehicle extends Model
{
    /** @use HasFactory<VehicleFactory> */
    use HasFactory;

    /**
     * A vehicle that stays in stock too long ties up money, so it is flagged once it has been
     * listed for longer than this number of days.
     */
    public const int STALE_AFTER_DAYS = 90;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'stock_number',
        'make',
        'model',
        'build_year',
        'mileage_km',
        'fuel_type',
        'colour',
        'purchase_price_cents',
        'asking_price_cents',
        'status',
        'listed_at',
        'sold_at',
        'stale_since',
    ];

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Admins see the stock of every branch; everyone else only sees the branch they work at.
     *
     * @param Builder<self> $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if ($user->isAdmin()) {
            return;
        }

        $query->where('branch_id', $user->branch_id);
    }

    /**
     * Flagging is idempotent: a vehicle that is already flagged keeps its original date.
     *
     * @param Builder<self> $query
     */
    #[Scope]
    protected function staleCandidates(Builder $query, CarbonInterface $now): void
    {
        $query
            ->where('status', VehicleStatus::InStock)
            ->whereNull('stale_since')
            ->where('listed_at', '<', $now->copy()->subDays(self::STALE_AFTER_DAYS));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fuel_type' => FuelType::class,
            'status' => VehicleStatus::class,
            'build_year' => 'integer',
            'mileage_km' => 'integer',
            'purchase_price_cents' => 'integer',
            'asking_price_cents' => 'integer',
            'listed_at' => 'immutable_datetime',
            'sold_at' => 'immutable_datetime',
            'stale_since' => 'immutable_datetime',
        ];
    }
}

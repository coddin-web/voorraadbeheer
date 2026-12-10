<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Resources\Lots\LotResource;
use App\Filament\Resources\Lots\Pages\ListLots;
use App\Filament\Resources\Lots\Pages\ViewLot;
use App\Filament\Resources\Lots\Schemas\LotInfolist;
use App\Filament\Resources\Lots\Tables\LotsTable;
use App\Models\Lot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(LotResource::class)]
#[CoversClass(LotsTable::class)]
#[CoversClass(LotInfolist::class)]
#[CoversClass(ListLots::class)]
#[CoversClass(ViewLot::class)]
final class LotResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->salesperson()->create());
    }

    public function test_the_empty_list_shows_the_empty_state(): void
    {
        $this->get(LotResource::getUrl('index'))
            ->assertOk()
            ->assertSee('Nog geen kavels');
    }

    public function test_a_lot_shows_in_the_list_and_on_the_view_page(): void
    {
        $lot = Lot::factory()->create(['title' => 'Kia Ceed 2019']);

        Livewire::test(ListLots::class)
            ->assertCanSeeTableRecords([$lot]);

        $this->get(LotResource::getUrl('view', ['record' => $lot]))
            ->assertOk()
            ->assertSee('Kia Ceed 2019');
    }

    public function test_the_view_page_shows_the_purchase_price(): void
    {
        $lot = Lot::factory()->create(['purchase_price_cents' => 2_544_600]);

        $this->get(LotResource::getUrl('view', ['record' => $lot]))
            ->assertOk()
            ->assertSee('Inkoopprijs')
            ->assertSee('25.446');
    }

    public function test_lots_cannot_be_created_or_edited(): void
    {
        self::assertFalse(LotResource::hasPage('create'));
        self::assertFalse(LotResource::hasPage('edit'));
        self::assertFalse(Route::has('filament.admin.resources.lots.create'));
        self::assertFalse(Route::has('filament.admin.resources.lots.edit'));
    }
}

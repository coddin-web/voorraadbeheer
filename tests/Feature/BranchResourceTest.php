<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Clusters\Settings\Resources\Branches\BranchResource;
use App\Filament\Clusters\Settings\Resources\Branches\Pages\CreateBranch;
use App\Filament\Clusters\Settings\Resources\Branches\Pages\ListBranches;
use App\Filament\Clusters\Settings\SettingsCluster;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(SettingsCluster::class)]
#[CoversClass(BranchResource::class)]
#[CoversClass(ListBranches::class)]
#[CoversClass(CreateBranch::class)]
final class BranchResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_can_list_branches(): void
    {
        $branches = Branch::factory()->count(2)->create();

        $this->actingAs(User::factory()->admin()->create());

        $this->get(BranchResource::getUrl('index'))->assertOk();
        Livewire::test(ListBranches::class)->assertCanSeeTableRecords($branches);
    }

    public function test_an_admin_can_create_a_branch(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateBranch::class)
            ->fillForm([
                'name' => 'Vestiging West',
                'city' => 'Leiden',
                'code' => 'wst',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        self::assertTrue(Branch::query()->where('code', 'WST')->exists());
    }

    public function test_a_manager_cannot_open_the_settings(): void
    {
        $this->actingAs(User::factory()->manager()->create());

        $this->get(BranchResource::getUrl('index'))->assertForbidden();
        $this->get(BranchResource::getUrl('create'))->assertForbidden();
    }
}

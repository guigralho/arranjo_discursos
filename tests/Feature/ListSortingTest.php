<?php

namespace Tests\Feature;

use App\Models\Speaker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ListSortingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string}>
     */
    public static function listRoutes(): array
    {
        return [
            'speakers' => ['speakers.index'],
            'speeches' => ['speeches.index'],
            'schedules' => ['schedules.index'],
            'bus' => ['bus.index'],
            'passengers' => ['passengers.index'],
        ];
    }

    #[DataProvider('listRoutes')]
    public function test_list_ignores_sql_in_the_sort_parameters(string $routeName): void
    {
        $user = User::factory()->forCongregation('Central')->create();

        $this->actingAs($user)
            ->get(route($routeName, [
                'orderField' => '(select 1 union select 2)',
                'orderDir' => 'desc; drop table users',
            ]))
            ->assertOk();
    }

    public function test_speaker_list_falls_back_to_default_order_when_the_field_is_not_allowed(): void
    {
        $user = User::factory()->forCongregation('Central')->create();
        $first = Speaker::factory()->forCongregation('Central')->create(['name' => 'Bruno']);
        $second = Speaker::factory()->forCongregation('Central')->create(['name' => 'Zé']);

        $this->actingAs($user)
            ->get(route('speakers.index', [
                'orderField' => "(case when speakers.name = 'Zé' then 0 else 1 end)",
                'orderDir' => 'asc',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Speaker/List')
                ->where('list.data.0.id', $first->id)
                ->where('list.data.1.id', $second->id));
    }

    public function test_speaker_list_orders_by_an_allowed_field(): void
    {
        $user = User::factory()->forCongregation('Central')->create();
        Speaker::factory()->forCongregation('Central')->create(['name' => 'Bruno']);
        Speaker::factory()->forCongregation('Central')->create(['name' => 'Zé']);

        $this->actingAs($user)
            ->get(route('speakers.index', ['orderField' => 'name', 'orderDir' => 'desc']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('list.data.0.name', 'Zé')
                ->where('list.data.1.name', 'Bruno'));
    }
}

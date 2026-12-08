<?php

namespace Tests\Unit;

use App\Models\ExpenseCategory;
use App\Models\ExpenseCategoryFolder;
use Tests\TestCase;

class ExpenseCategoryMatchSelectTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->setLocale('fr');
    }

    public function test_groups_foldered_categories_under_folder_titles(): void
    {
        $travel = new ExpenseCategoryFolder(['name' => 'Déplacements']);
        $food = new ExpenseCategoryFolder(['name' => 'Restauration']);

        $toll = (new ExpenseCategory(['name' => 'Péage', 'folder_id' => 1]))->setRelation('folder', $travel);
        $transport = (new ExpenseCategory(['name' => 'Transport', 'folder_id' => 1]))->setRelation('folder', $travel);
        $restaurant = (new ExpenseCategory(['name' => 'Restaurant', 'folder_id' => 2]))->setRelation('folder', $food);
        $telecom = (new ExpenseCategory(['name' => 'Télécommunications', 'folder_id' => null]))->setRelation('folder', null);

        $groups = ExpenseCategory::groupedForMatchSelect(collect([$toll, $transport, $restaurant, $telecom]));

        $this->assertSame(
            ['Déplacements', 'Restauration', 'Sans dossier'],
            $groups->pluck('label')->all()
        );
        $this->assertSame(['Péage', 'Transport'], $groups[0]['categories']->pluck('name')->all());
        $this->assertSame(['Restaurant'], $groups[1]['categories']->pluck('name')->all());
        $this->assertSame(['Télécommunications'], $groups[2]['categories']->pluck('name')->all());
    }

    public function test_unfiled_only_catalog_keeps_categories_optgroup(): void
    {
        $telecom = (new ExpenseCategory(['name' => 'Télécom', 'folder_id' => null]))->setRelation('folder', null);

        $groups = ExpenseCategory::groupedForMatchSelect(collect([$telecom]));

        $this->assertSame(
            [__('messages.expense_categories')],
            $groups->pluck('label')->all()
        );
        $this->assertSame(['Télécom'], $groups[0]['categories']->pluck('name')->all());
    }
}

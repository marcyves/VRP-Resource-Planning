<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class SiblingOrder
{
    public static function next(Builder $query): int
    {
        $max = $query->max('sort_order');

        return $max === null ? 0 : ((int) $max) + 1;
    }

    public static function move(Model $model, Builder $siblingsQuery, string $direction): bool
    {
        $direction = $direction === 'up' ? 'up' : 'down';
        $items = $siblingsQuery->get()->values();

        foreach ($items as $index => $item) {
            if ((int) $item->getAttribute('sort_order') !== $index) {
                $item->update(['sort_order' => $index]);
            }
        }

        $items = $siblingsQuery->get()->values();
        $index = $items->search(fn (Model $item) => $item->getKey() === $model->getKey());

        if ($index === false) {
            return false;
        }

        $swapWith = $direction === 'up' ? $index - 1 : $index + 1;

        if (! isset($items[$swapWith])) {
            return false;
        }

        $current = $items[$index];
        $other = $items[$swapWith];
        $currentOrder = (int) $current->getAttribute('sort_order');
        $otherOrder = (int) $other->getAttribute('sort_order');

        $current->update(['sort_order' => $otherOrder]);
        $other->update(['sort_order' => $currentOrder]);

        return true;
    }
}

<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class Reorder
{
    /**
     * Move an item one place up or down within its ordered siblings and renumber them all. Moving past either end changes nothing.
     *
     * @param  Collection<int, covariant Model>  $ordered
     */
    public static function move(Collection $ordered, Model $item, string $direction): void
    {
        $items = $ordered->values()->all();
        $from = $ordered->values()->search(fn (Model $other) => $other->is($item));
        $to = $from + ($direction === 'up' ? -1 : 1);
        if ($from === false || ! isset($items[$to])) {
            return;
        }

        [$items[$from], $items[$to]] = [$items[$to], $items[$from]];
        foreach ($items as $index => $other) {
            $other->update(['position' => $index + 1]);
        }
    }
}

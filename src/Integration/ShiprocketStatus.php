<?php

declare(strict_types=1);

namespace DropSafe\Integration;

/** Shiprocket's status ids in our words. Ids not listed here change nothing for the customer. */
final class ShiprocketStatus
{
    private const MAP = [
        'in_transit' => [6, 18, 22, 38, 39, 42],
        'out_for_delivery' => [17],
        'ndr' => [21],
        'returning' => [9, 40, 41, 46, 78],
        'rto' => [10, 14],
        'delivered' => [7],
        'lost' => [12, 24, 25, 44, 76, 93],
    ];

    public static function state(int $id): ?string
    {
        foreach (self::MAP as $state => $ids) {
            if (in_array($id, $ids, true)) {
                return $state;
            }
        }

        return null;
    }
}

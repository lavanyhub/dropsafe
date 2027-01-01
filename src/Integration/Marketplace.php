<?php

declare(strict_types=1);

namespace DropSafe\Integration;

/** What every marketplace must be able to do. A new one is one class, and the sync code does not change. */
interface Marketplace
{
    public function name(): string;

    public function isLive(): bool;

    /**
     * Orders that are new or changed since $since.
     *
     * @param list<string> $open our orders from this marketplace that are not shipped yet
     * @return list<array{id:string,state:'open'|'shipped'|'cancelled'|'other',items:array<string,int>,total:int}>
     */
    public function orders(string $since, array $open): array;

    /** @param array<string,int> $units SKU => units to show
     *  @return list<string> the SKUs it accepted */
    public function setStock(array $units): array;
}

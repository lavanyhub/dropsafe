<?php

declare(strict_types=1);

namespace DropSafe\Service;

final class OutOfStock extends \RuntimeException
{
    public function __construct(public readonly int $variantId)
    {
        parent::__construct('That item just sold out.');
    }
}

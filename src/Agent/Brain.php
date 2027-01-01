<?php

declare(strict_types=1);

namespace DropSafe\Agent;

interface Brain
{
    public function name(): string;

    /** Works through the tools and returns a short summary.
     *  @param callable(string,array<string,mixed>):array<mixed> $use */
    public function think(Toolbox $tools, callable $use): string;
}

<?php

namespace App\Data;

/**
 * The products a search found, best match first.
 */
final readonly class ProductMatches
{
    /**
     * @param  list<int>  $ids
     * @param  bool  $isClose  Nothing matched as typed: these are only spelled like it
     */
    public function __construct(
        public array $ids,
        public bool $isClose = false,
    ) {}
}

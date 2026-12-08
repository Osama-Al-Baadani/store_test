<?php

namespace App\Exceptions;

use App\Models\Product;
use RuntimeException;

class InsufficientStockException extends RuntimeException
{
    /** @param array<array{product: Product, requested: int}> $shortfalls */
    public function __construct(public readonly array $shortfalls)
    {
        parent::__construct('Insufficient stock');
    }
}

<?php

namespace App\Support\Formula;

final readonly class NumberNode extends AstNode
{
    public function __construct(
        public float $value,
    ) {}
}

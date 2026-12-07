<?php

namespace App\Support\Formula;

final readonly class StringNode extends AstNode
{
    public function __construct(
        public string $value,
    ) {}
}

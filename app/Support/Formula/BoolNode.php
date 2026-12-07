<?php

namespace App\Support\Formula;

final readonly class BoolNode extends AstNode
{
    public function __construct(
        public bool $value,
    ) {}
}

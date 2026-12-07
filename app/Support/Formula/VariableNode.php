<?php

namespace App\Support\Formula;

final readonly class VariableNode extends AstNode
{
    public function __construct(
        public string $name,
    ) {}

    public function variables(): array
    {
        return [$this->name];
    }
}

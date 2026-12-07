<?php

namespace App\Support\Formula;

final readonly class BinaryNode extends AstNode
{
    public function __construct(
        public string $operator,
        public AstNode $left,
        public AstNode $right,
    ) {}

    public function variables(): array
    {
        return array_values(array_unique([
            ...$this->left->variables(),
            ...$this->right->variables(),
        ]));
    }
}

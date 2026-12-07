<?php

namespace App\Support\Formula;

final readonly class UnaryNode extends AstNode
{
    public function __construct(
        public string $operator,
        public AstNode $operand,
    ) {}

    public function variables(): array
    {
        return $this->operand->variables();
    }
}

<?php

namespace App\Support\Formula;

abstract readonly class AstNode
{
    /**
     * @return array<int, string>
     */
    public function variables(): array
    {
        return [];
    }
}

<?php

/*
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
*/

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

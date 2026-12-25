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

final readonly class CallNode extends AstNode
{
    /**
     * @param  array<int, AstNode>  $arguments
     */
    public function __construct(
        public string $function,
        public array $arguments,
    ) {}

    public function variables(): array
    {
        $vars = [];

        foreach ($this->arguments as $arg) {
            foreach ($arg->variables() as $var) {
                $vars[$var] = $var;
            }
        }

        return array_values($vars);
    }
}

<?php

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

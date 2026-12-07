<?php

namespace App\Support\Formula;

final readonly class FormulaToken
{
    public const TYPE_NUMBER = 'number';

    public const TYPE_STRING = 'string';

    public const TYPE_BOOL = 'bool';

    public const TYPE_IDENT = 'ident';

    public const TYPE_OP = 'op';

    public const TYPE_LPAREN = 'lparen';

    public const TYPE_RPAREN = 'rparen';

    public const TYPE_COMMA = 'comma';

    public const TYPE_EOF = 'eof';

    public function __construct(
        public string $type,
        public mixed $value,
        public int $position,
    ) {}
}

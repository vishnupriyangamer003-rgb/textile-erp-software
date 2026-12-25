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

class FormulaLexer
{
    public const MAX_EXPRESSION_LENGTH = 2000;

    public const MAX_TOKENS = 256;

    public const MAX_STRING_LENGTH = 64;

    /** @var array<int, string> */
    private const FORBIDDEN_CHARS = ['$', '`', ';', '{', '}', '[', ']', '\\', '@', '#', '?', ':'];

    /**
     * @return array<int, FormulaToken>
     *
     * @throws FormulaException
     */
    public function tokenize(string $expression): array
    {
        $trimmed = trim($expression);

        if ($trimmed === '') {
            throw new FormulaException('Formula expression cannot be empty.');
        }

        if (strlen($expression) > self::MAX_EXPRESSION_LENGTH) {
            throw new FormulaException(
                'Formula expression exceeds maximum length of '.self::MAX_EXPRESSION_LENGTH.' characters.',
            );
        }

        foreach (self::FORBIDDEN_CHARS as $forbidden) {
            if (str_contains($expression, $forbidden)) {
                throw new FormulaException('Unsupported character or syntax in expression.');
            }
        }

        $tokens = [];
        $length = strlen($expression);
        $i = 0;

        while ($i < $length) {
            $ch = $expression[$i];

            if (ctype_space($ch)) {
                $i++;

                continue;
            }

            // Two-character operators
            if ($i + 1 < $length) {
                $pair = $ch.$expression[$i + 1];

                if (in_array($pair, ['||', '&&', '==', '!=', '<=', '>='], true)) {
                    $tokens[] = new FormulaToken(FormulaToken::TYPE_OP, $pair, $i);
                    $this->assertTokenLimit($tokens);
                    $i += 2;

                    continue;
                }
            }

            // String literals (comparison only)
            if ($ch === "'" || $ch === '"') {
                $quote = $ch;
                $start = $i;
                $i++;
                $str = '';
                $closed = false;

                while ($i < $length) {
                    if ($expression[$i] === $quote) {
                        $closed = true;
                        $i++;

                        break;
                    }

                    $str .= $expression[$i];
                    $i++;

                    if (strlen($str) > self::MAX_STRING_LENGTH) {
                        throw new FormulaException(
                            'String literal exceeds maximum length of '.self::MAX_STRING_LENGTH.' characters.',
                        );
                    }
                }

                if (! $closed) {
                    throw new FormulaException("Unterminated string literal at position {$start}.");
                }

                $tokens[] = new FormulaToken(FormulaToken::TYPE_STRING, $str, $start);
                $this->assertTokenLimit($tokens);

                continue;
            }

            // Numeric literals
            if (ctype_digit($ch)) {
                $start = $i;
                $hasDot = false;

                while ($i < $length && (ctype_digit($expression[$i]) || $expression[$i] === '.')) {
                    if ($expression[$i] === '.') {
                        if ($hasDot) {
                            throw new FormulaException("Malformed number literal at position {$start}.");
                        }

                        $hasDot = true;
                    }

                    $i++;
                }

                $rawNum = substr($expression, $start, $i - $start);

                if (str_ends_with($rawNum, '.')) {
                    throw new FormulaException("Malformed number literal at position {$start}.");
                }

                $tokens[] = new FormulaToken(FormulaToken::TYPE_NUMBER, (float) $rawNum, $start);
                $this->assertTokenLimit($tokens);

                continue;
            }

            // Identifiers & keywords
            if (ctype_alpha($ch) || $ch === '_') {
                $start = $i;

                while ($i < $length && (ctype_alnum($expression[$i]) || $expression[$i] === '_')) {
                    $i++;
                }

                $ident = substr($expression, $start, $i - $start);
                $upper = strtoupper($ident);

                $tokens[] = match ($upper) {
                    'TRUE' => new FormulaToken(FormulaToken::TYPE_BOOL, true, $start),
                    'FALSE' => new FormulaToken(FormulaToken::TYPE_BOOL, false, $start),
                    'AND', 'OR', 'NOT' => new FormulaToken(FormulaToken::TYPE_OP, $upper, $start),
                    default => new FormulaToken(FormulaToken::TYPE_IDENT, $ident, $start),
                };

                $this->assertTokenLimit($tokens);

                continue;
            }

            // Single-character operators and delimiters
            $singleToken = match ($ch) {
                '(' => new FormulaToken(FormulaToken::TYPE_LPAREN, '(', $i),
                ')' => new FormulaToken(FormulaToken::TYPE_RPAREN, ')', $i),
                ',' => new FormulaToken(FormulaToken::TYPE_COMMA, ',', $i),
                '+', '-', '*', '/', '%', '^', '<', '>', '!' => new FormulaToken(FormulaToken::TYPE_OP, $ch, $i),
                default => null,
            };

            if ($singleToken === null) {
                throw new FormulaException("Unsupported character or syntax in expression at position {$i}.");
            }

            $tokens[] = $singleToken;
            $this->assertTokenLimit($tokens);
            $i++;
        }

        $tokens[] = new FormulaToken(FormulaToken::TYPE_EOF, null, $length);

        return $tokens;
    }

    /**
     * @param  array<int, FormulaToken>  $tokens
     */
    private function assertTokenLimit(array $tokens): void
    {
        if (count($tokens) > self::MAX_TOKENS) {
            throw new FormulaException(
                'Formula expression exceeds maximum token limit of '.self::MAX_TOKENS.'.',
            );
        }
    }
}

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

class FormulaParser
{
    public const MAX_AST_DEPTH = 32;

    public const MAX_AST_NODES = 256;

    /** @var array<string, array{min: int, max: int}> */
    public const ALLOWED_FUNCTIONS = [
        'ROUND' => ['min' => 1, 'max' => 2],
        'CEIL' => ['min' => 1, 'max' => 1],
        'FLOOR' => ['min' => 1, 'max' => 1],
        'ABS' => ['min' => 1, 'max' => 1],
        'MIN' => ['min' => 2, 'max' => 16],
        'MAX' => ['min' => 2, 'max' => 16],
        'IF' => ['min' => 3, 'max' => 3],
    ];

    /** @var array<int, FormulaToken> */
    private array $tokens = [];

    private int $cursor = 0;

    private int $nodeCount = 0;

    public function __construct(
        private readonly FormulaLexer $lexer = new FormulaLexer,
    ) {}

    /**
     * @throws FormulaException
     */
    public function parse(string $expression): AstNode
    {
        $this->tokens = $this->lexer->tokenize($expression);
        $this->cursor = 0;
        $this->nodeCount = 0;

        $ast = $this->parseOr(1);

        $current = $this->current();

        if ($current->type !== FormulaToken::TYPE_EOF) {
            throw new FormulaException("Unexpected token '{$current->value}' at position {$current->position}.");
        }

        return $ast;
    }

    /**
     * @return array<int, string>
     *
     * @throws FormulaException
     */
    public function extractVariables(string $expression): array
    {
        return $this->parse($expression)->variables();
    }

    private function parseOr(int $depth): AstNode
    {
        $this->guardDepth($depth);
        $left = $this->parseAnd($depth + 1);

        while ($this->isOp(['OR', '||'])) {
            $op = (string) $this->advance()->value;
            $right = $this->parseAnd($depth + 1);
            $left = $this->makeNode(new BinaryNode($op === '||' ? 'OR' : $op, $left, $right));
        }

        return $left;
    }

    private function parseAnd(int $depth): AstNode
    {
        $this->guardDepth($depth);
        $left = $this->parseLogicalNot($depth + 1);

        while ($this->isOp(['AND', '&&'])) {
            $op = (string) $this->advance()->value;
            $right = $this->parseLogicalNot($depth + 1);
            $left = $this->makeNode(new BinaryNode($op === '&&' ? 'AND' : $op, $left, $right));
        }

        return $left;
    }

    private function parseLogicalNot(int $depth): AstNode
    {
        $this->guardDepth($depth);

        if ($this->isOp(['NOT', '!'])) {
            $this->advance();
            $operand = $this->parseLogicalNot($depth + 1);

            return $this->makeNode(new UnaryNode('NOT', $operand));
        }

        return $this->parseComparison($depth + 1);
    }

    private function parseComparison(int $depth): AstNode
    {
        $this->guardDepth($depth);
        $left = $this->parseAdditive($depth + 1);

        while ($this->isOp(['==', '!=', '<', '<=', '>', '>='])) {
            $op = (string) $this->advance()->value;
            $right = $this->parseAdditive($depth + 1);
            $left = $this->makeNode(new BinaryNode($op, $left, $right));
        }

        return $left;
    }

    private function parseAdditive(int $depth): AstNode
    {
        $this->guardDepth($depth);
        $left = $this->parseMultiplicative($depth + 1);

        while ($this->isOp(['+', '-'])) {
            $op = (string) $this->advance()->value;
            $right = $this->parseMultiplicative($depth + 1);
            $left = $this->makeNode(new BinaryNode($op, $left, $right));
        }

        return $left;
    }

    private function parseMultiplicative(int $depth): AstNode
    {
        $this->guardDepth($depth);
        $left = $this->parseUnaryArithmetic($depth + 1);

        while ($this->isOp(['*', '/', '%'])) {
            $op = (string) $this->advance()->value;
            $right = $this->parseUnaryArithmetic($depth + 1);
            $left = $this->makeNode(new BinaryNode($op, $left, $right));
        }

        return $left;
    }

    private function parseUnaryArithmetic(int $depth): AstNode
    {
        $this->guardDepth($depth);

        if ($this->isOp(['+', '-'])) {
            $op = (string) $this->advance()->value;
            $operand = $this->parseUnaryArithmetic($depth + 1);

            return $this->makeNode(new UnaryNode($op, $operand));
        }

        return $this->parsePower($depth + 1);
    }

    private function parsePower(int $depth): AstNode
    {
        $this->guardDepth($depth);
        $left = $this->parsePrimary($depth + 1);

        if ($this->isOp(['^'])) {
            $this->advance();
            $right = $this->parseUnaryArithmetic($depth + 1);

            return $this->makeNode(new BinaryNode('^', $left, $right));
        }

        return $left;
    }

    private function parsePrimary(int $depth): AstNode
    {
        $this->guardDepth($depth);
        $token = $this->current();

        if ($token->type === FormulaToken::TYPE_NUMBER) {
            $this->advance();

            return $this->makeNode(new NumberNode((float) $token->value));
        }

        if ($token->type === FormulaToken::TYPE_STRING) {
            $this->advance();

            return $this->makeNode(new StringNode((string) $token->value));
        }

        if ($token->type === FormulaToken::TYPE_BOOL) {
            $this->advance();

            return $this->makeNode(new BoolNode((bool) $token->value));
        }

        if ($token->type === FormulaToken::TYPE_IDENT) {
            $ident = (string) $token->value;
            $this->advance();

            if ($this->current()->type === FormulaToken::TYPE_LPAREN) {
                return $this->parseFunctionCall($ident, $depth + 1);
            }

            return $this->makeNode(new VariableNode($ident));
        }

        if ($token->type === FormulaToken::TYPE_LPAREN) {
            $this->advance();
            $inner = $this->parseOr($depth + 1);

            if ($this->current()->type !== FormulaToken::TYPE_RPAREN) {
                throw new FormulaException("Expected ')' at position {$this->current()->position}.");
            }

            $this->advance();

            return $inner;
        }

        throw new FormulaException("Unexpected token at position {$token->position}.");
    }

    private function parseFunctionCall(string $rawName, int $depth): AstNode
    {
        $this->guardDepth($depth);
        $name = strtoupper($rawName);

        if (! array_key_exists($name, self::ALLOWED_FUNCTIONS)) {
            throw new FormulaException("Function '{$rawName}' is not allowed in formulas.");
        }

        // Consume '('
        $this->advance();

        $args = [];

        if ($this->current()->type === FormulaToken::TYPE_RPAREN) {
            throw new FormulaException("Function '{$name}' requires arguments.");
        }

        while (true) {
            $args[] = $this->parseOr($depth + 1);

            if ($this->current()->type === FormulaToken::TYPE_COMMA) {
                $this->advance();

                continue;
            }

            if ($this->current()->type === FormulaToken::TYPE_RPAREN) {
                $this->advance();

                break;
            }

            throw new FormulaException("Expected ',' or ')' in call to '{$name}' at position {$this->current()->position}.");
        }

        $limits = self::ALLOWED_FUNCTIONS[$name];
        $argc = count($args);

        if ($argc < $limits['min'] || $argc > $limits['max']) {
            throw new FormulaException(
                "Function '{$name}' expects {$limits['min']}..{$limits['max']} argument(s), got {$argc}.",
            );
        }

        return $this->makeNode(new CallNode($name, $args));
    }

    private function current(): FormulaToken
    {
        return $this->tokens[$this->cursor] ?? new FormulaToken(FormulaToken::TYPE_EOF, null, 0);
    }

    private function advance(): FormulaToken
    {
        $tok = $this->current();
        $this->cursor++;

        return $tok;
    }

    /**
     * @param  array<int, string>  $ops
     */
    private function isOp(array $ops): bool
    {
        $tok = $this->current();

        return $tok->type === FormulaToken::TYPE_OP && in_array($tok->value, $ops, true);
    }

    private function guardDepth(int $depth): void
    {
        if ($depth > self::MAX_AST_DEPTH) {
            throw new FormulaException(
                'Formula expression exceeds maximum nesting depth of '.self::MAX_AST_DEPTH.'.',
            );
        }
    }

    private function makeNode(AstNode $node): AstNode
    {
        $this->nodeCount++;

        if ($this->nodeCount > self::MAX_AST_NODES) {
            throw new FormulaException(
                'Formula expression exceeds maximum AST node limit of '.self::MAX_AST_NODES.'.',
            );
        }

        return $node;
    }
}

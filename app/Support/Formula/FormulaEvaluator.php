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

class FormulaEvaluator
{
    public const MAX_EXPONENT = 20;

    /**
     * @param  array<string, int|float|bool|string>  $variables
     *
     * @throws FormulaException
     */
    public function evaluate(AstNode $node, array $variables, bool $requireNumericRoot = true): int|float|bool|string
    {
        $result = $this->evalNode($node, $variables);

        if ($requireNumericRoot) {
            if (! $this->isNumericValue($result)) {
                throw new FormulaException('Formula expression must evaluate to a numeric value.');
            }

            $floatVal = (float) $result;

            if (! is_finite($floatVal)) {
                throw new FormulaException('Formula produced a non-finite result.');
            }

            return $floatVal;
        }

        return $result;
    }

    /**
     * @param  array<string, int|float|bool|string>  $variables
     */
    private function evalNode(AstNode $node, array $variables): int|float|bool|string
    {
        if ($node instanceof NumberNode || $node instanceof StringNode || $node instanceof BoolNode) {
            return $node->value;
        }

        if ($node instanceof VariableNode) {
            if (! array_key_exists($node->name, $variables)) {
                throw new FormulaException("Unknown variable '{$node->name}'.");
            }

            return $variables[$node->name];
        }

        if ($node instanceof UnaryNode) {
            $operand = $this->evalNode($node->operand, $variables);

            return match ($node->operator) {
                'NOT' => ! $this->toBool($operand),
                '+' => $this->requireNumber($operand, '+'),
                '-' => -$this->requireNumber($operand, '-'),
                default => throw new FormulaException("Unsupported unary operator '{$node->operator}'."),
            };
        }

        if ($node instanceof BinaryNode) {
            return $this->evalBinary($node, $variables);
        }

        if ($node instanceof CallNode) {
            return $this->evalCall($node, $variables);
        }

        throw new FormulaException('Unsupported AST node.');
    }

    /**
     * @param  array<string, int|float|bool|string>  $variables
     */
    private function evalBinary(BinaryNode $node, array $variables): int|float|bool
    {
        // Short-circuiting logical operators
        if ($node->operator === 'OR') {
            $left = $this->evalNode($node->left, $variables);

            if ($this->toBool($left)) {
                return true;
            }

            return $this->toBool($this->evalNode($node->right, $variables));
        }

        if ($node->operator === 'AND') {
            $left = $this->evalNode($node->left, $variables);

            if (! $this->toBool($left)) {
                return false;
            }

            return $this->toBool($this->evalNode($node->right, $variables));
        }

        $left = $this->evalNode($node->left, $variables);
        $right = $this->evalNode($node->right, $variables);

        if (in_array($node->operator, ['==', '!='], true)) {
            $equal = $this->compareEqual($left, $right);

            return $node->operator === '==' ? $equal : ! $equal;
        }

        if (in_array($node->operator, ['<', '<=', '>', '>='], true)) {
            $l = $this->requireNumber($left, $node->operator);
            $r = $this->requireNumber($right, $node->operator);

            return match ($node->operator) {
                '<' => $l < $r,
                '<=' => $l <= $r,
                '>' => $l > $r,
                '>=' => $l >= $r,
            };
        }

        $l = $this->requireNumber($left, $node->operator);
        $r = $this->requireNumber($right, $node->operator);

        $value = match ($node->operator) {
            '+' => $l + $r,
            '-' => $l - $r,
            '*' => $l * $r,
            '/' => $this->safeDivide($l, $r),
            '%' => $this->safeModulo($l, $r),
            '^' => $this->safePower($l, $r),
            default => throw new FormulaException("Unsupported binary operator '{$node->operator}'."),
        };

        if (! is_finite($value)) {
            throw new FormulaException('Formula produced a non-finite result.');
        }

        return $value;
    }

    /**
     * @param  array<string, int|float|bool|string>  $variables
     */
    private function evalCall(CallNode $node, array $variables): int|float|bool|string
    {
        if ($node->function === 'IF') {
            $condition = $this->evalNode($node->arguments[0], $variables);

            return $this->toBool($condition)
                ? $this->evalNode($node->arguments[1], $variables)
                : $this->evalNode($node->arguments[2], $variables);
        }

        $evaluatedArgs = array_map(
            fn (AstNode $arg): float => $this->requireNumber($this->evalNode($arg, $variables), $node->function),
            $node->arguments,
        );

        $result = match ($node->function) {
            'ROUND' => $this->evalRound($evaluatedArgs),
            'CEIL' => ceil($evaluatedArgs[0]),
            'FLOOR' => floor($evaluatedArgs[0]),
            'ABS' => abs($evaluatedArgs[0]),
            'MIN' => min(...$evaluatedArgs),
            'MAX' => max(...$evaluatedArgs),
            default => throw new FormulaException("Function '{$node->function}' is not allowed in formulas."),
        };

        if (! is_finite($result)) {
            throw new FormulaException('Formula produced a non-finite result.');
        }

        return $result;
    }

    /**
     * @param  array<int, float>  $args
     */
    private function evalRound(array $args): float
    {
        $decimals = 0;

        if (isset($args[1])) {
            $rawDecimals = $args[1];

            if (abs($rawDecimals - round($rawDecimals)) > 1e-9 || $rawDecimals < 0 || $rawDecimals > 6) {
                throw new FormulaException('ROUND() precision argument must be an integer between 0 and 6.');
            }

            $decimals = (int) round($rawDecimals);
        }

        return round($args[0], $decimals, PHP_ROUND_HALF_UP);
    }

    private function safeDivide(float $left, float $right): float
    {
        if (abs($right) < 1e-12) {
            throw new FormulaException('Division by zero in formula expression.');
        }

        return $left / $right;
    }

    private function safeModulo(float $left, float $right): float
    {
        if (abs($right) < 1e-12) {
            throw new FormulaException('Modulo by zero in formula expression.');
        }

        return fmod($left, $right);
    }

    private function safePower(float $left, float $right): float
    {
        if (abs($right) > self::MAX_EXPONENT) {
            throw new FormulaException(
                'Exponent exceeds maximum allowed bound of '.self::MAX_EXPONENT.'.',
            );
        }

        $result = $left ** $right;

        if (! is_finite($result)) {
            throw new FormulaException('Formula produced a non-finite result.');
        }

        return $result;
    }

    private function compareEqual(int|float|bool|string $left, int|float|bool|string $right): bool
    {
        if (is_string($left) || is_string($right)) {
            if (! (is_string($left) && is_string($right))) {
                throw new FormulaException('Cannot compare string and non-string values.');
            }

            return $left === $right;
        }

        if (is_bool($left) || is_bool($right)) {
            if (! (is_bool($left) && is_bool($right))) {
                throw new FormulaException('Cannot compare boolean and numeric values.');
            }

            return $left === $right;
        }

        return abs((float) $left - (float) $right) < 1e-9;
    }

    private function isNumericValue(mixed $value): bool
    {
        return is_int($value) || is_float($value);
    }

    private function requireNumber(mixed $value, string $context): float
    {
        if (! $this->isNumericValue($value)) {
            throw new FormulaException("Operator or function '{$context}' requires numeric operands.");
        }

        $float = (float) $value;

        if (! is_finite($float)) {
            throw new FormulaException('Formula produced a non-finite result.');
        }

        return $float;
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            return $value !== '' && strtolower($value) !== 'false' && $value !== '0';
        }

        return abs((float) $value) >= 1e-12;
    }
}

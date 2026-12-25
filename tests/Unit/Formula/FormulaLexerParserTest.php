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

namespace Tests\Unit\Formula;

use App\Support\Formula\FormulaEvaluator;
use App\Support\Formula\FormulaException;
use App\Support\Formula\FormulaLexer;
use App\Support\Formula\FormulaParser;
use PHPUnit\Framework\TestCase;

class FormulaLexerParserTest extends TestCase
{
    private FormulaParser $parser;

    private FormulaEvaluator $evaluator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parser = new FormulaParser(new FormulaLexer);
        $this->evaluator = new FormulaEvaluator;
    }

    public function test_evaluates_arithmetic_and_operator_precedence(): void
    {
        $this->assertEqualsWithDelta(14.0, $this->eval('2 + 3 * 4'), 1e-6);
        $this->assertEqualsWithDelta(20.0, $this->eval('(2 + 3) * 4'), 1e-6);
        $this->assertEqualsWithDelta(-4.0, $this->eval('-2 ^ 2'), 1e-6);
        $this->assertEqualsWithDelta(512.0, $this->eval('2 ^ 3 ^ 2'), 1e-6);
        $this->assertEqualsWithDelta(2.0, $this->eval('17 % 5'), 1e-6);
        $this->assertEqualsWithDelta(27.0, $this->eval('(length * width * gsm) / 1000', [
            'length' => 100.0,
            'width' => 1.5,
            'gsm' => 180.0,
        ]), 1e-6);
    }

    public function test_evaluates_comparisons_logical_operators_and_whitelisted_functions(): void
    {
        $this->assertTrue($this->eval("size == 'M' AND gsm >= 150", ['size' => 'M', 'gsm' => 180.0], false));
        $this->assertFalse($this->eval("size != 'M' || NOT (gsm > 100)", ['size' => 'M', 'gsm' => 180.0], false));
        $this->assertEqualsWithDelta(3.14, $this->eval('ROUND(3.14159, 2)'), 1e-6);
        $this->assertEqualsWithDelta(4.0, $this->eval('CEIL(3.1)'), 1e-6);
        $this->assertEqualsWithDelta(3.0, $this->eval('FLOOR(3.9)'), 1e-6);
        $this->assertEqualsWithDelta(5.5, $this->eval('ABS(-5.5)'), 1e-6);
        $this->assertEqualsWithDelta(2.0, $this->eval('MIN(9, 2, 5)'), 1e-6);
        $this->assertEqualsWithDelta(9.0, $this->eval('MAX(9, 2, 5)'), 1e-6);
    }

    public function test_if_and_logical_operators_short_circuit(): void
    {
        // Should not evaluate division by zero in untaken branch
        $this->assertEqualsWithDelta(0.0, $this->eval('IF(x > 0, 10 / x, 0)', ['x' => 0.0]), 1e-6);
        $this->assertTrue($this->eval('TRUE OR (10 / x == 1)', ['x' => 0.0], false));
        $this->assertFalse($this->eval('FALSE && (10 / x == 1)', ['x' => 0.0], false));
    }

    public function test_rejects_unsafe_functions_and_forbidden_syntax(): void
    {
        $forbiddenExpressions = [
            'eval("1+1")',
            'system("ls")',
            'exec("whoami")',
            'shell_exec("id")',
            'phpinfo()',
            'sqrt(16)',
            '$pieces * 2',
            'pieces; return 1',
            '`whoami`',
            '{pieces}',
            'pieces[0]',
            'a \\ b',
            '@pieces',
            'pieces # comment',
            'x > 1 ? 2 : 3',
        ];

        foreach ($forbiddenExpressions as $expr) {
            try {
                $this->parser->parse($expr);
                $this->fail("Expected FormulaException for unsafe expression: {$expr}");
            } catch (FormulaException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_rejects_invalid_function_arity_and_round_decimals(): void
    {
        $this->expectException(FormulaException::class);
        $this->parser->parse('IF(TRUE, 1)');
    }

    public function test_rejects_round_decimals_above_six(): void
    {
        $ast = $this->parser->parse('ROUND(1.2345678, 7)');
        $this->expectException(FormulaException::class);
        $this->evaluator->evaluate($ast, []);
    }

    public function test_rejects_excess_expression_length_tokens_and_depth(): void
    {
        // Excess length
        try {
            $this->parser->parse(str_repeat('1+', 1005).'1');
            $this->fail('Expected FormulaException for excess expression length.');
        } catch (FormulaException) {
            $this->addToAssertionCount(1);
        }

        // Excess depth (> 32)
        $deep = str_repeat('(', 40).'1'.str_repeat(')', 40);

        try {
            $this->parser->parse($deep);
            $this->fail('Expected FormulaException for excess AST depth.');
        } catch (FormulaException) {
            $this->addToAssertionCount(1);
        }

        // Excess tokens (> 256)
        $manyTokens = implode(' + ', array_fill(0, 140, '1'));

        try {
            $this->parser->parse($manyTokens);
            $this->fail('Expected FormulaException for excess token count.');
        } catch (FormulaException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_runtime_guards_catch_unknown_var_div_zero_exponent_and_type_errors(): void
    {
        $cases = [
            ['expr' => 'unknown_var * 2', 'vars' => []],
            ['expr' => '10 / 0', 'vars' => []],
            ['expr' => '10 % 0', 'vars' => []],
            ['expr' => '2 ^ 21', 'vars' => []],
            ['expr' => '2 ^ -21', 'vars' => []],
            ['expr' => '(-2) ^ 0.5', 'vars' => []],
            ['expr' => "'M' + 1", 'vars' => []],
            ['expr' => "'M' < 'L'", 'vars' => []],
            ['expr' => "'M'", 'vars' => []],
        ];

        foreach ($cases as $case) {
            try {
                $ast = $this->parser->parse($case['expr']);
                $this->evaluator->evaluate($ast, $case['vars']);
                $this->fail("Expected FormulaException for runtime guard: {$case['expr']}");
            } catch (FormulaException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * @param  array<string, int|float|bool|string>  $vars
     */
    private function eval(string $expression, array $vars = [], bool $requireNumeric = true): int|float|bool|string
    {
        $ast = $this->parser->parse($expression);

        return $this->evaluator->evaluate($ast, $vars, $requireNumeric);
    }
}

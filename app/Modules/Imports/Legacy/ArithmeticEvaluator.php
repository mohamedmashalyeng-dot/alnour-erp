<?php

namespace App\Modules\Imports\Legacy;

/**
 * Evaluates the plain arithmetic the shop typed into cells ("=105+280", "=24+20+24+18") without eval():
 * numbers, + - * /, parentheses. Anything else returns null.
 */
class ArithmeticEvaluator
{
    private array $tokens = [];

    private int $pos = 0;

    public static function evaluate(string $expr): ?float
    {
        $self = new self();
        if (! preg_match_all('/\d+(?:\.\d+)?|[+\-*\/()]/', str_replace(' ', '', $expr), $m) || implode('', $m[0]) !== str_replace(' ', '', $expr)) {
            return null;
        }
        $self->tokens = $m[0];
        try {
            $v = $self->expr();
        } catch (\Throwable) {
            return null;
        }

        return $self->pos === count($self->tokens) && is_finite($v) ? $v : null;
    }

    private function expr(): float
    {
        $v = $this->term();
        while (in_array($this->peek(), ['+', '-'], true)) {
            $op = $this->tokens[$this->pos++];
            $v = $op === '+' ? $v + $this->term() : $v - $this->term();
        }

        return $v;
    }

    private function term(): float
    {
        $v = $this->factor();
        while (in_array($this->peek(), ['*', '/'], true)) {
            $op = $this->tokens[$this->pos++];
            $r = $this->factor();
            if ($op === '/' && $r == 0) {
                throw new \DivisionByZeroError();
            }
            $v = $op === '*' ? $v * $r : $v / $r;
        }

        return $v;
    }

    private function factor(): float
    {
        $t = $this->tokens[$this->pos++] ?? throw new \UnexpectedValueException();
        if ($t === '-') {
            return -$this->factor();
        }
        if ($t === '+') {
            return $this->factor();
        }
        if ($t === '(') {
            $v = $this->expr();
            if (($this->tokens[$this->pos++] ?? null) !== ')') {
                throw new \UnexpectedValueException();
            }

            return $v;
        }
        if (! is_numeric($t)) {
            throw new \UnexpectedValueException();
        }

        return (float) $t;
    }

    private function peek(): ?string
    {
        return $this->tokens[$this->pos] ?? null;
    }
}

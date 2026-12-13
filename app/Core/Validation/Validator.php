<?php

declare(strict_types=1);

namespace App\Core\Validation;

use InvalidArgumentException;

/**
 * Lightweight rule-based request validator with no external dependencies.
 */
final class Validator
{
    /**
     * Validates input data against rules and returns only validated fields.
     *
     * @param array<string, mixed> $data
     * @param array<string, string|string[]> $rules
     * @param array<string, string> $messages
     * @return array<string, mixed>
     */
    public static function validate(array $data, array $rules, array $messages = []): array
    {
        $errors = [];
        $validated = [];

        foreach ($rules as $field => $fieldRules) {
            $parsedRules = self::parseRules($fieldRules);
            $exists = array_key_exists($field, $data);
            $value = $data[$field] ?? null;
            $isRequired = in_array('required', $parsedRules, true);
            $isNullable = in_array('nullable', $parsedRules, true);
            $isNumericContext = in_array('int', $parsedRules, true)
                || in_array('integer', $parsedRules, true)
                || in_array('numeric', $parsedRules, true);

            if ($isRequired && self::isEmpty($value)) {
                $errors[$field][] = self::resolveMessage($field, 'required', $messages, "{$field} is required.");
                continue;
            }

            if (!$exists || ($isNullable && ($value === null || $value === ''))) {
                if ($exists) {
                    $validated[$field] = $value;
                }
                continue;
            }

            if (!$isRequired && self::isEmpty($value)) {
                $validated[$field] = $value;
                continue;
            }

            $fieldFailed = false;
            foreach ($parsedRules as $rule) {
                if ($rule === 'required' || $rule === 'nullable') {
                    continue;
                }

                [$ruleName, $param] = self::splitRule($rule);
                $error = self::checkRule($field, $value, $ruleName, $param, $isNumericContext, $messages);

                if ($error !== null) {
                    $errors[$field][] = $error;
                    $fieldFailed = true;
                }
            }

            if (!$fieldFailed) {
                $validated[$field] = $value;
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $validated;
    }

    /**
     * @param string|string[] $rules
     * @return string[]
     */
    private static function parseRules(string|array $rules): array
    {
        if (is_string($rules)) {
            $parts = explode('|', $rules);
            return array_values(array_filter(array_map('trim', $parts), static fn (string $r): bool => $r !== ''));
        }

        return array_values(array_filter(array_map('trim', $rules), static fn (string $r): bool => $r !== ''));
    }

    /**
     * @return array{0: string, 1: ?string}
     */
    private static function splitRule(string $rule): array
    {
        $pos = strpos($rule, ':');
        if ($pos === false) {
            return [$rule, null];
        }

        return [substr($rule, 0, $pos), substr($rule, $pos + 1)];
    }

    /**
     * @param array<string, string> $messages
     */
    private static function checkRule(
        string $field,
        mixed $value,
        string $ruleName,
        ?string $param,
        bool $isNumericContext,
        array $messages
    ): ?string {
        return match ($ruleName) {
            'string' => is_string($value)
                ? null
                : self::resolveMessage($field, $ruleName, $messages, "{$field} must be a string."),

            'int', 'integer' => (is_int($value) || (is_string($value) && filter_var($value, FILTER_VALIDATE_INT) !== false))
                ? null
                : self::resolveMessage($field, $ruleName, $messages, "{$field} must be an integer."),

            'numeric' => is_numeric($value)
                ? null
                : self::resolveMessage($field, $ruleName, $messages, "{$field} must be numeric."),

            'bool', 'boolean' => self::isBooleanLike($value)
                ? null
                : self::resolveMessage($field, $ruleName, $messages, "{$field} must be a boolean."),

            'array' => is_array($value)
                ? null
                : self::resolveMessage($field, $ruleName, $messages, "{$field} must be an array."),

            'email' => (is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false)
                ? null
                : self::resolveMessage($field, $ruleName, $messages, "{$field} must be a valid email address."),

            'min' => self::checkMin($field, $value, $param, $isNumericContext, $messages),

            'max' => self::checkMax($field, $value, $param, $isNumericContext, $messages),

            'between' => self::checkBetween($field, $value, $param, $isNumericContext, $messages),

            'in' => self::checkIn($field, $value, $param, $messages),

            'regex' => self::checkRegex($field, $value, $param, $messages),

            default => throw new InvalidArgumentException("Unknown validation rule: {$ruleName}"),
        };
    }

    /**
     * @param array<string, string> $messages
     */
    private static function checkMin(
        string $field,
        mixed $value,
        ?string $param,
        bool $isNumericContext,
        array $messages
    ): ?string {
        if ($param === null || !is_numeric($param)) {
            throw new InvalidArgumentException("Validation rule 'min' requires a numeric parameter.");
        }

        $min = (float) $param;
        $size = self::measureSize($value, $isNumericContext);
        if ($size === null || $size < $min) {
            $unit = is_string($value) && !$isNumericContext ? ' characters' : '';
            return self::resolveMessage($field, 'min', $messages, "{$field} must be at least {$param}{$unit}.");
        }

        return null;
    }

    /**
     * @param array<string, string> $messages
     */
    private static function checkMax(
        string $field,
        mixed $value,
        ?string $param,
        bool $isNumericContext,
        array $messages
    ): ?string {
        if ($param === null || !is_numeric($param)) {
            throw new InvalidArgumentException("Validation rule 'max' requires a numeric parameter.");
        }

        $max = (float) $param;
        $size = self::measureSize($value, $isNumericContext);
        if ($size === null || $size > $max) {
            $unit = is_string($value) && !$isNumericContext ? ' characters' : '';
            return self::resolveMessage($field, 'max', $messages, "{$field} must be at most {$param}{$unit}.");
        }

        return null;
    }

    /**
     * @param array<string, string> $messages
     */
    private static function checkBetween(
        string $field,
        mixed $value,
        ?string $param,
        bool $isNumericContext,
        array $messages
    ): ?string {
        if ($param === null || !str_contains($param, ',')) {
            throw new InvalidArgumentException("Validation rule 'between' requires 'min,max' parameters.");
        }

        [$minStr, $maxStr] = explode(',', $param, 2);
        if (!is_numeric($minStr) || !is_numeric($maxStr)) {
            throw new InvalidArgumentException("Validation rule 'between' requires numeric parameters.");
        }

        $size = self::measureSize($value, $isNumericContext);
        if ($size === null || $size < (float) $minStr || $size > (float) $maxStr) {
            return self::resolveMessage($field, 'between', $messages, "{$field} must be between {$minStr} and {$maxStr}.");
        }

        return null;
    }

    /**
     * @param array<string, string> $messages
     */
    private static function checkIn(string $field, mixed $value, ?string $param, array $messages): ?string
    {
        if ($param === null || $param === '') {
            throw new InvalidArgumentException("Validation rule 'in' requires a comma-separated list.");
        }

        $allowed = array_map('trim', explode(',', $param));
        if (!is_scalar($value) || !in_array((string) $value, $allowed, true)) {
            return self::resolveMessage($field, 'in', $messages, "{$field} must be one of: " . implode(', ', $allowed) . '.');
        }

        return null;
    }

    /**
     * @param array<string, string> $messages
     */
    private static function checkRegex(string $field, mixed $value, ?string $param, array $messages): ?string
    {
        if ($param === null || $param === '') {
            throw new InvalidArgumentException("Validation rule 'regex' requires a pattern.");
        }

        if (!is_scalar($value) || @preg_match($param, (string) $value) !== 1) {
            return self::resolveMessage($field, 'regex', $messages, "{$field} format is invalid.");
        }

        return null;
    }

    private static function measureSize(mixed $value, bool $isNumericContext): int|float|null
    {
        if ($isNumericContext || is_int($value) || is_float($value)) {
            return is_numeric($value) ? (float) $value : null;
        }
        if (is_string($value)) {
            return mb_strlen($value);
        }
        if (is_array($value)) {
            return count($value);
        }

        return null;
    }

    private static function isBooleanLike(mixed $value): bool
    {
        return is_bool($value)
            || in_array($value, [0, 1, '0', '1', 'true', 'false'], true);
    }

    private static function isEmpty(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }
        if (is_string($value)) {
            return trim($value) === '';
        }
        if (is_array($value)) {
            return $value === [];
        }

        return false;
    }

    /**
     * @param array<string, string> $messages
     */
    private static function resolveMessage(
        string $field,
        string $ruleName,
        array $messages,
        string $default
    ): string {
        return $messages["{$field}.{$ruleName}"] ?? $messages[$field] ?? $default;
    }
}

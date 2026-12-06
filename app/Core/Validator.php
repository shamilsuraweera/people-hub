<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Rules (pipe separated): required, email, date, numeric, min:n, max:n, in:a,b, int
 */
final class Validator
{
    /** @return array<string,string> field => first error message */
    public static function check(array $data, array $rules): array
    {
        $errors = [];
        foreach ($rules as $field => $ruleStr) {
            $value = $data[$field] ?? null;
            $value = is_string($value) ? trim($value) : $value;
            $empty = $value === null || $value === '';
            $label = ucfirst(str_replace('_', ' ', $field));
            foreach (explode('|', $ruleStr) as $rule) {
                [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
                if ($name === 'required' && $empty) {
                    $errors[$field] = "$label is required.";
                    break;
                }
                if ($empty) {
                    continue; // optional and blank
                }
                $msg = match ($name) {
                    'email'   => filter_var($value, FILTER_VALIDATE_EMAIL) ? null : "$label must be a valid email.",
                    'date'    => self::isDate((string) $value) ? null : "$label must be a valid date (YYYY-MM-DD).",
                    'numeric' => is_numeric($value) ? null : "$label must be a number.",
                    'int'     => filter_var($value, FILTER_VALIDATE_INT) !== false ? null : "$label must be a whole number.",
                    'min'     => is_numeric($value) && (float) $value >= (float) $arg ? null : "$label must be at least $arg.",
                    'max'     => mb_strlen((string) $value) <= (int) $arg ? null : "$label must be at most $arg characters.",
                    'in'      => in_array($value, explode(',', (string) $arg), true) ? null : "$label has an invalid value.",
                    default   => null,
                };
                if ($msg !== null) {
                    $errors[$field] = $msg;
                    break;
                }
            }
        }
        return $errors;
    }

    public static function isDate(string $v): bool
    {
        $d = \DateTime::createFromFormat('Y-m-d', $v);
        return $d !== false && $d->format('Y-m-d') === $v;
    }
}

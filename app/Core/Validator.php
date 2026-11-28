<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Fluent input validator.
 *
 * $validator = Validator::make($data, [
 *     'email' => 'required|email|max:190',
 *     'employee_number' => 'required|max:50|unique:employees,employee_number,NULL,id,organization_id,5',
 * ]);
 */
final class Validator
{
    private array $errors = [];

    private function __construct(
        private readonly array $data,
        private readonly array $rules,
        private readonly array $labels = []
    ) {
    }

    public static function make(array $data, array $rules, array $labels = []): self
    {
        return new self($data, $rules, $labels);
    }

    public function fails(): bool
    {
        $this->run();
        return $this->errors !== [];
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function firstError(): ?string
    {
        foreach ($this->errors as $messages) {
            return $messages[0] ?? null;
        }
        return null;
    }

    private function label(string $field): string
    {
        return $this->labels[$field] ?? ucwords(str_replace('_', ' ', $field));
    }

    private function value(string $field): mixed
    {
        if (!array_key_exists($field, $this->data)) {
            return null;
        }
        return $this->data[$field];
    }

    private function run(): void
    {
        $this->errors = [];
        foreach ($this->rules as $field => $ruleString) {
            $rules = is_array($ruleString) ? $ruleString : explode('|', $ruleString);
            $value = $this->value($field);
            $isEmpty = $value === null || $value === '' || $value === [];
            $hasRequired = false;

            foreach ($rules as $rule) {
                [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);
                $name = trim($name);
                if ($name === 'required') {
                    $hasRequired = true;
                    if ($isEmpty) {
                        $this->errors[$field][] = $this->label($field) . ' is required.';
                    }
                    continue;
                }
                if ($isEmpty && !in_array($name, ['sometimes', 'nullable', 'required_if', 'required_with'], true)) {
                    continue;
                }

                switch ($name) {
                    case 'sometimes':
                    case 'nullable':
                        break;
                    case 'email':
                        if (!filter_var((string)$value, FILTER_VALIDATE_EMAIL)) {
                            $this->errors[$field][] = $this->label($field) . ' must be a valid email address.';
                        }
                        break;
                    case 'min':
                        if (mb_strlen((string)$value) < (int)$param) {
                            $this->errors[$field][] = $this->label($field) . " must be at least {$param} characters.";
                        }
                        break;
                    case 'max':
                        if (mb_strlen((string)$value) > (int)$param) {
                            $this->errors[$field][] = $this->label($field) . " must not exceed {$param} characters.";
                        }
                        break;
                    case 'numeric':
                        if (!is_numeric($value)) {
                            $this->errors[$field][] = $this->label($field) . ' must be a number.';
                        }
                        break;
                    case 'integer':
                        if (filter_var($value, FILTER_VALIDATE_INT) === false) {
                            $this->errors[$field][] = $this->label($field) . ' must be a whole number.';
                        }
                        break;
                    case 'gte':
                        if (!is_numeric($value) || (float)$value < (float)$param) {
                            $this->errors[$field][] = $this->label($field) . " must be greater than or equal to {$param}.";
                        }
                        break;
                    case 'gt':
                        if (!is_numeric($value) || (float)$value <= (float)$param) {
                            $this->errors[$field][] = $this->label($field) . " must be greater than {$param}.";
                        }
                        break;
                    case 'lte':
                        if (!is_numeric($value) || (float)$value > (float)$param) {
                            $this->errors[$field][] = $this->label($field) . " must be less than or equal to {$param}.";
                        }
                        break;
                    case 'in':
                        $allowed = explode(',', (string)$param);
                        if (!in_array((string)$value, $allowed, true)) {
                            $this->errors[$field][] = $this->label($field) . ' has an invalid value.';
                        }
                        break;
                    case 'date':
                        if (\App\Helpers\parse_date((string)$value) === null) {
                            $this->errors[$field][] = $this->label($field) . ' must be a valid date (YYYY-MM-DD).';
                        }
                        break;
                    case 'time':
                        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', (string)$value)) {
                            $this->errors[$field][] = $this->label($field) . ' must be a valid time (HH:MM).';
                        }
                        break;
                    case 'regex':
                        if (!preg_match($param, (string)$value)) {
                            $this->errors[$field][] = $this->label($field) . ' format is invalid.';
                        }
                        break;
                    case 'confirmed':
                        if ($value !== ($this->data[$field . '_confirmation'] ?? null)) {
                            $this->errors[$field][] = $this->label($field) . ' confirmation does not match.';
                        }
                        break;
                    case 'required_if':
                        [$other, $val] = array_pad(explode(',', (string)$param, 2), 2, null);
                        if (($this->data[$other] ?? null) === $val && $isEmpty) {
                            $this->errors[$field][] = $this->label($field) . ' is required.';
                        }
                        break;
                    case 'unique':
                        $this->validateUnique($field, $value, $param, $isEmpty);
                        break;
                    case 'exists':
                        $this->validateExists($field, $value, $param, $isEmpty);
                        break;
                }
            }
            if ($hasRequired === false && $isEmpty && in_array('required_if', array_map(fn($r) => explode(':', $r)[0], $rules), true)) {
                // handled above
            }
        }
    }

    private function validateUnique(string $field, mixed $value, ?string $param, bool $isEmpty): void
    {
        if ($isEmpty || $param === null) {
            return;
        }
        // unique:table,column,ignoreId,ignoreColumn,whereCol,whereVal,...
        $parts = explode(',', $param);
        $table = $parts[0];
        $column = $parts[1] ?? $field;
        $ignoreId = $parts[2] ?? null;
        $ignoreCol = $parts[3] ?? 'id';
        $sql = "SELECT COUNT(*) c FROM `{$table}` WHERE `{$column}` = ?";
        $params = [$value];
        if ($ignoreId !== null && $ignoreId !== 'NULL') {
            $sql .= " AND `{$ignoreCol}` != ?";
            $params[] = $ignoreId;
        }
        // Additional where pairs.
        for ($i = 4; $i + 1 < count($parts); $i += 2) {
            $sql .= " AND `{$parts[$i]}` = ?";
            $params[] = $parts[$i + 1];
        }
        if ((int)Database::scalar($sql, $params) > 0) {
            $this->errors[$field][] = $this->label($field) . ' is already in use.';
        }
    }

    private function validateExists(string $field, mixed $value, ?string $param, bool $isEmpty): void
    {
        if ($isEmpty || $param === null) {
            return;
        }
        // exists:table,column,whereCol,whereVal,...
        $parts = explode(',', $param);
        $table = $parts[0];
        $column = $parts[1] ?? 'id';
        $sql = "SELECT COUNT(*) c FROM `{$table}` WHERE `{$column}` = ?";
        $params = [$value];
        for ($i = 2; $i + 1 < count($parts); $i += 2) {
            $sql .= " AND `{$parts[$i]}` = ?";
            $params[] = $parts[$i + 1];
        }
        if ((int)Database::scalar($sql, $params) === 0) {
            $this->errors[$field][] = $this->label($field) . ' is invalid or does not exist.';
        }
    }
}

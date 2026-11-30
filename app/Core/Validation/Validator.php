<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Validation;

use AtlasTorrent\Core\Exceptions\ValidationException;

/**
 * Validation côté serveur.
 *
 * La validation client est une commodité d'interface ; celle-ci fait foi
 * (SECURITY.md). Les règles s'écrivent en chaîne : "required|min:3|max:32".
 */
final class Validator
{
    /** @var array<string, array<int, string>> */
    private array $errors = [];

    /** @var array<string, mixed> */
    private array $validated = [];

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $rules
     * @param array<string, string> $messages Surcharges, indexées "champ.règle".
     */
    public function __construct(
        private readonly array $data,
        private readonly array $rules,
        private readonly array $messages = [],
    ) {
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $rules
     * @param array<string, string> $messages
     */
    public static function make(array $data, array $rules, array $messages = []): self
    {
        return new self($data, $rules, $messages);
    }

    public function passes(): bool
    {
        $this->errors = [];
        $this->validated = [];

        foreach ($this->rules as $field => $ruleset) {
            $this->validateField($field, explode('|', $ruleset));
        }

        return $this->errors === [];
    }

    public function fails(): bool
    {
        return !$this->passes();
    }

    /**
     * @return array<string, mixed>
     * @throws ValidationException
     */
    public function validate(): array
    {
        if ($this->fails()) {
            throw new ValidationException($this->errors);
        }

        return $this->validated;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * @param array<int, string> $ruleset
     */
    private function validateField(string $field, array $ruleset): void
    {
        $value = $this->data;
        foreach (explode('.', $field) as $segment) {
            $value = is_array($value) ? ($value[$segment] ?? null) : null;
        }
        $isPresent = $value !== null && $value !== '';

        if (!$isPresent && !in_array('required', $ruleset, true)) {
            // Champ optionnel non renseigné : rien à valider, rien à retenir.
            if (in_array('nullable', $ruleset, true)) {
                $this->store($field, null);
            }

            return;
        }

        foreach ($ruleset as $rule) {
            if ($rule === '' || $rule === 'nullable') {
                continue;
            }

            [$name, $parameter] = array_pad(explode(':', $rule, 2), 2, null);

            // "confirmed" vise par convention le champ suffixé _confirmation.
            if ($name === 'confirmed' && $parameter === null) {
                $parameter = $field . '_confirmation';
            }

            if (!Rules::check($name, $value, $parameter, $this->data)) {
                $this->addError($field, $name, $parameter);

                return;
            }
        }

        $this->store($field, $value);
    }

    private function store(string $field, mixed $value): void
    {
        $target = &$this->validated;
        foreach (explode('.', $field) as $segment) {
            $target = &$target[$segment];
        }
        $target = $value;
    }

    private function addError(string $field, string $rule, ?string $parameter): void
    {
        $this->errors[$field][] = $this->messages["{$field}.{$rule}"]
            ?? Rules::message($rule, $field, $parameter);
    }
}

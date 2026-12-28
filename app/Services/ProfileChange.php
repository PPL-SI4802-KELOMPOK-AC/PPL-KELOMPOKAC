<?php

namespace App\Services;

use App\Models\User;

final readonly class ProfileChange
{
    public function __construct(
        public string $action,
        private array $before,
        private array $after,
        private ?User $staff = null,
    ) {}

    public function differences(): array
    {
        $changes = [];
        foreach (array_unique([...array_keys($this->before), ...array_keys($this->after)]) as $field) {
            if (($this->before[$field] ?? null) !== ($this->after[$field] ?? null)) {
                $changes[$field] = ['before' => $this->before[$field] ?? null, 'after' => $this->after[$field] ?? null];
            }
        }

        return $changes;
    }

    public function subject(string $profileName): array
    {
        return ['subject_id' => $this->staff?->id, 'subject_name' => $this->staff?->name ?? $profileName];
    }
}

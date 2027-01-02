<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Binding;

use KaririCode\DependencyInjection\Exception\BindingException;

/**
 * Binding storage with an explicit override policy and a tag index.
 *
 * Preconditions: set() refuses an id that is already bound (3100); replace()
 * is the explicit override. After freeze() every write throws 3102. find()
 * returns null for an unknown id (E-036).
 *
 * Thread-safety: written during boot, read afterwards; not safe for concurrent
 * writes.
 *
 * Side effects: set(), replace(), remove() and freeze() change the registry.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Binding\Binding;
 * use KaririCode\DependencyInjection\Core\Binding\BindingRegistry;
 *
 * interface Mailer {}
 * final class SmtpMailer implements Mailer {}
 *
 * $registry = new BindingRegistry();
 * $registry->set(new Binding(Mailer::class, SmtpMailer::class, tags: ['mail']));
 *
 * assert($registry->find(Mailer::class)?->concrete === SmtpMailer::class);
 * assert($registry->tagged('mail') === [Mailer::class]);
 * ```
 *
 * References: ARFA 1.3 P1; Spec V4.3.3 §9.3 (E-036); ADR-003.
 *
 * @since 4.0.0
 *
 * @api
 */
final class BindingRegistry
{
    /** @var array<string, Binding> */
    private array $bindings = [];

    /** @var array<string, array<string, true>> tag → set of service ids */
    private array $tagIndex = [];

    private bool $frozen = false;

    // ── Read ─────────────────────────────────────────────────────────────

    public function find(string $id): ?Binding
    {
        return $this->bindings[$id] ?? null;
    }

    public function has(string $id): bool
    {
        return isset($this->bindings[$id]);
    }

    /** @return array<string, Binding> */
    public function all(): array
    {
        return $this->bindings;
    }

    /** @return list<string> Service ids in registration order. */
    public function tagged(string $tag): array
    {
        return array_map(\strval(...), array_keys($this->tagIndex[$tag] ?? []));
    }

    /** @return list<string> */
    public function allTags(): array
    {
        return array_map(\strval(...), array_keys($this->tagIndex));
    }

    public function count(): int
    {
        return \count($this->bindings);
    }

    public function isFrozen(): bool
    {
        return $this->frozen;
    }

    // ── Write ────────────────────────────────────────────────────────────

    public function set(Binding $binding): void
    {
        $this->guardFrozen($binding->id);

        if (isset($this->bindings[$binding->id])) {
            throw BindingException::duplicateBinding($binding->id);
        }

        $this->store($binding);
    }

    public function replace(Binding $binding): void
    {
        $this->guardFrozen($binding->id);
        // Written again, an entry stays where it is: only the tags that the new binding lacks are taken out.
        $this->unindex($binding->id, $binding->tags);
        $this->store($binding);
    }

    public function remove(string $id): void
    {
        $this->guardFrozen($id);
        $this->unindex($id);
        unset($this->bindings[$id]);
    }

    public function freeze(): void
    {
        $this->frozen = true;
    }

    // ── Internals ────────────────────────────────────────────────────────

    private function store(Binding $binding): void
    {
        $this->bindings[$binding->id] = $binding;

        foreach ($binding->tags as $tag) {
            $this->tagIndex[$tag][$binding->id] = true;
        }
    }

    /** @param list<string> $kept The tags in which the id keeps its place. */
    private function unindex(string $id, array $kept = []): void
    {
        foreach (array_diff($this->bindings[$id]->tags ?? [], $kept) as $tag) {
            unset($this->tagIndex[$tag][$id]);

            if ([] === $this->tagIndex[$tag]) {
                unset($this->tagIndex[$tag]);
            }
        }
    }

    private function guardFrozen(string $id): void
    {
        if ($this->frozen) {
            throw BindingException::frozenContainer($id);
        }
    }
}

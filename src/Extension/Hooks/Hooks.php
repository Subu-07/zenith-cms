<?php

declare(strict_types=1);

namespace Zenith\Extension\Hooks;

use ZiraPHP\Interfaces\Events\ListenerRegistryInterface;

/**
 * The way plugins and themes change what Zenith does.
 *
 * - Events: on(PostSaved::class, fn (PostSaved $e) => ...) runs code when
 *   something happens. Events are PSR-14 events, dispatched by the domain
 *   services; see Zenith\Domain\*\Event.
 * - Filters: addFilter(Filter::POST_META, fn (string $html, array $post) => ...)
 *   changes a value before Zenith uses it, such as HTML on the site. Each
 *   callback gets the current value (and the filter's arguments) and returns
 *   the new value. Filter names are listed in Filter.
 *
 * Higher priority runs first; equal priority runs in the order added.
 */
final class Hooks
{
    /** @var array<string, array<int, list<callable>>> */
    private array $filters = [];

    public function __construct(private readonly ListenerRegistryInterface $listeners)
    {
    }

    /**
     * Run $listener when an event of $eventClass (or a subclass) is dispatched.
     *
     * @param class-string $eventClass
     */
    public function on(string $eventClass, callable $listener, int $priority = 0): void
    {
        $this->listeners->listen($eventClass, $listener, $priority);
    }

    public function addFilter(string $filter, callable $callback, int $priority = 0): void
    {
        $this->filters[$filter][$priority][] = $callback;
    }

    public function hasFilter(string $filter): bool
    {
        return isset($this->filters[$filter]);
    }

    /** Pass $value through every callback of $filter and return the result. */
    public function applyFilters(string $filter, mixed $value, mixed ...$arguments): mixed
    {
        $byPriority = $this->filters[$filter] ?? [];
        krsort($byPriority);
        foreach ($byPriority as $callbacks) {
            foreach ($callbacks as $callback) {
                $value = $callback($value, ...$arguments);
            }
        }

        return $value;
    }
}

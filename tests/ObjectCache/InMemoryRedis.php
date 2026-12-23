<?php

declare(strict_types=1);

namespace SymPress\Framework\Tests\ObjectCache;

/**
 * Minimal phpredis stand-in for the native Redis object-cache adapter.
 */
final class InMemoryRedis
{
    /** @var array<string, string> */
    public array $values = [];

    public int $reads = 0;

    public int $writeTrips = 0;

    private ?InMemoryRedis $pipelined = null;

    /** @var list<mixed> */
    private array $replies = [];

    public function pipeline(): self
    {
        $pipeline = new self();
        $pipeline->pipelined = $this;

        return $pipeline;
    }

    /** @return list<mixed> */
    public function exec(): array
    {
        if ($this->pipelined !== null) {
            // The commands of a pipeline share one round trip.
            $this->pipelined->writeTrips -= count($this->replies) - 1;
        }

        return $this->replies;
    }

    public function set(string $key, string $value, mixed ...$arguments): self|bool
    {
        if ($this->pipelined !== null) {
            return $this->queue($this->pipelined->set($key, $value, ...$arguments));
        }

        $this->writeTrips++;
        $options = is_array($arguments[0] ?? null) ? $arguments[0] : $arguments;
        $normalized = array_map('strtolower', array_map('strval', $options));

        if (in_array('nx', $normalized, true) && array_key_exists($key, $this->values)) {
            return false;
        }

        if (in_array('xx', $normalized, true) && !array_key_exists($key, $this->values)) {
            return false;
        }

        $this->values[$key] = $value;

        return true;
    }

    public function setex(string $key, int $ttl, string $value): self|bool
    {
        if ($this->pipelined !== null) {
            return $this->queue($this->pipelined->setex($key, $ttl, $value));
        }

        $this->writeTrips++;
        $this->values[$key] = $value;

        return true;
    }

    public function get(string $key): string|false
    {
        $this->reads++;

        return $this->values[$key] ?? false;
    }

    /**
     * @param array<int, string> $keys
     * @return array<int, string|false>
     */
    public function mget(array $keys): array
    {
        $this->reads++;

        return array_map(fn (string $key): string|false => $this->values[$key] ?? false, $keys);
    }

    /**
     * @param string|array<int, string> $keys
     */
    public function del(string|array $keys): self|int
    {
        if ($this->pipelined !== null) {
            return $this->queue($this->pipelined->del($keys));
        }

        $this->writeTrips++;
        $count = 0;

        foreach ((array) $keys as $key) {
            if (array_key_exists($key, $this->values)) {
                unset($this->values[$key]);
                $count++;
            }
        }

        return $count;
    }

    /**
     * Returns all matches in one batch, like a phpredis SCAN over a small keyspace.
     *
     * @param-out int $iterator
     * @return array<int, string>|false
     */
    public function scan(?int &$iterator, string $pattern, int $count = 0): array|false
    {
        if ($iterator === 0) {
            return false;
        }

        $iterator = 0;

        return array_values(array_filter(array_keys($this->values), static fn (string $key): bool => fnmatch($pattern, $key)));
    }

    /**
     * @param array<int, string> $keys
     */
    public function unlink(array $keys): int
    {
        return (int) $this->del($keys);
    }

    private function queue(mixed $reply): self
    {
        $this->replies[] = $reply;

        return $this;
    }
}

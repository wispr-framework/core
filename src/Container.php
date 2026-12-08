<?php

declare(strict_types=1);

namespace Wispr;

/**
 * Minimal autowiring: resolve a class and its constructor dependencies by type.
 * No bindings file, no service definitions. A singleton per class per request.
 */
final class Container
{
    /** @var array<string, object> */
    private array $instances = [];

    /** @var array<string, string> interface => implementation */
    private array $bindings = [];

    /**
     * Binds an interface to an implementation. This is what makes hexagonal
     * possible: the age of a handler never decides which adapter it gets.
     *
     * @param class-string $abstract
     * @param class-string $concrete
     */
    public function bind(string $abstract, string $concrete): void
    {
        $this->bindings[$abstract] = $concrete;
    }

    /**
     * @param string|null $abstract registers the instance under an interface it
     *                              implements, which is how an app swaps an
     *                              adapter without touching the container code
     */
    public function set(object $instance, ?string $abstract = null): void
    {
        $this->instances[$abstract ?? $instance::class] = $instance;
    }

    public function has(string $class): bool
    {
        return isset($this->instances[$class]) || isset($this->bindings[$class]);
    }

    public function get(string $class): object
    {
        // An explicit instance wins, for the abstract and for the concrete.
        if (isset($this->instances[$class])) {
            return $this->instances[$class];
        }

        $class = $this->bindings[$class] ?? $class;

        if (isset($this->instances[$class])) {
            return $this->instances[$class];
        }

        if (!class_exists($class)) {
            throw new \RuntimeException("Cannot instantiate {$class}: no such class.");
        }

        $reflection = new \ReflectionClass($class);

        if (!$reflection->isInstantiable()) {
            throw new \RuntimeException("Cannot instantiate {$class}.");
        }

        $constructor = $reflection->getConstructor();

        if ($constructor === null) {
            return $this->instances[$class] = new $class();
        }

        $arguments = [];

        foreach ($constructor->getParameters() as $parameter) {
            $type = $parameter->getType();

            if (!$type instanceof \ReflectionNamedType || $type->isBuiltin()) {
                throw new \RuntimeException(sprintf(
                    'Cannot autowire %s::__construct($%s): a class-typed parameter is required.',
                    $class,
                    $parameter->getName(),
                ));
            }

            $arguments[] = $this->get($type->getName());
        }

        return $this->instances[$class] = $reflection->newInstanceArgs($arguments);
    }
}

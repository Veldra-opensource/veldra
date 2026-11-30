<?php

declare(strict_types=1);

namespace AtlasTorrent\Core;

use AtlasTorrent\Core\Exceptions\ContainerException;
use Closure;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * Conteneur d'injection de dépendances avec autowiring.
 *
 * L'injection est la règle du projet (ARCHITECTURE.md) : aucune classe ne doit
 * instancier ses propres dépendances ni recourir à des singletons globaux.
 */
final class Container
{
    /** @var array<string, Closure> */
    private array $bindings = [];

    /** @var array<string, object> */
    private array $instances = [];

    /** @var array<string, true> */
    private array $shared = [];

    /** @var array<string, true> Chaînes en cours de résolution, pour détecter les cycles. */
    private array $resolving = [];

    public function bind(string $id, Closure $factory): void
    {
        $this->bindings[$id] = $factory;
        unset($this->instances[$id], $this->shared[$id]);
    }

    public function singleton(string $id, Closure $factory): void
    {
        $this->bindings[$id] = $factory;
        $this->shared[$id] = true;
        unset($this->instances[$id]);
    }

    public function instance(string $id, object $instance): void
    {
        $this->instances[$id] = $instance;
        $this->shared[$id] = true;
    }

    public function has(string $id): bool
    {
        return isset($this->bindings[$id]) || isset($this->instances[$id]) || class_exists($id);
    }

    /**
     * @template T of object
     * @param class-string<T>|string $id
     * @param array<string, mixed> $parameters Valeurs forcées, par nom de paramètre.
     * @return T|object
     */
    public function make(string $id, array $parameters = []): object
    {
        if (isset($this->instances[$id]) && $parameters === []) {
            return $this->instances[$id];
        }

        if (isset($this->resolving[$id])) {
            throw new ContainerException("Dépendance circulaire détectée sur {$id}.");
        }

        $this->resolving[$id] = true;

        try {
            $object = isset($this->bindings[$id])
                ? ($this->bindings[$id])($this, $parameters)
                : $this->build($id, $parameters);
        } finally {
            unset($this->resolving[$id]);
        }

        if (isset($this->shared[$id]) && $parameters === []) {
            $this->instances[$id] = $object;
        }

        return $object;
    }

    /**
     * Appelle une méthode en résolvant ses dépendances.
     *
     * @param array<string, mixed> $parameters
     */
    public function call(object $target, string $method, array $parameters = []): mixed
    {
        $reflection = new ReflectionClass($target);

        if (!$reflection->hasMethod($method)) {
            throw new ContainerException(
                sprintf('La méthode %s::%s() est introuvable.', $target::class, $method)
            );
        }

        $arguments = $this->resolveParameters(
            $reflection->getMethod($method)->getParameters(),
            $parameters
        );

        return $target->{$method}(...$arguments);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function build(string $class, array $parameters): object
    {
        if (interface_exists($class)) {
            throw new ContainerException(
                "Aucune implémentation liée pour l'interface {$class}. "
                . 'Déclarez-la dans bootstrap/app.php.'
            );
        }

        if (!class_exists($class)) {
            throw new ContainerException("La classe {$class} est introuvable.");
        }

        $reflection = new ReflectionClass($class);

        if (!$reflection->isInstantiable()) {
            throw new ContainerException("La classe {$class} n'est pas instanciable.");
        }

        $constructor = $reflection->getConstructor();

        if ($constructor === null) {
            return new $class();
        }

        return $reflection->newInstanceArgs(
            $this->resolveParameters($constructor->getParameters(), $parameters)
        );
    }

    /**
     * @param array<ReflectionParameter> $definitions
     * @param array<string, mixed> $provided
     * @return array<int, mixed>
     */
    private function resolveParameters(array $definitions, array $provided): array
    {
        $arguments = [];

        foreach ($definitions as $definition) {
            $name = $definition->getName();

            if (array_key_exists($name, $provided)) {
                $arguments[] = $provided[$name];
                continue;
            }

            $type = $definition->getType();

            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $arguments[] = $this->make($type->getName());
                continue;
            }

            if ($definition->isDefaultValueAvailable()) {
                $arguments[] = $definition->getDefaultValue();
                continue;
            }

            if ($definition->allowsNull()) {
                $arguments[] = null;
                continue;
            }

            throw new ContainerException("Impossible de résoudre le paramètre \${$name}.");
        }

        return $arguments;
    }
}

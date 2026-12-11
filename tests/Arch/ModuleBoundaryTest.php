<?php

declare(strict_types=1);

/*
 * The module rule (GEMINI.md, "Modular Monolith"): modules communicate only
 * through Application Services and Domain Events, never through direct model
 * access.
 *
 * So a module may name only these parts of another module:
 *   - Application\Services   the services it offers
 *   - Application\Contracts  interfaces it offers
 *   - Application\Data       the plain data its services return
 *   - Domain\Events          the events it raises
 * Modules\Shared is the shared kernel: every module may use it, and it uses
 * no other module.
 *
 * The events, data and services another module uses must not hand out
 * models either, or the rule could be met in name only.
 */

const MODULE_ALLOWED_PARTS = ['Application\\Services\\', 'Application\\Contracts\\', 'Application\\Data\\', 'Domain\\Events\\'];

/**
 * Every Modules\... name each module's files use from another module.
 *
 * @return array<string, list<string>> file => names
 */
function crossModuleReferences(): array
{
    $root = dirname(__DIR__, 2).'/Modules';
    $found = [];

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $path = $file->getPathname();
        $module = explode('/', substr($path, strlen($root) + 1))[0];

        preg_match_all('/Modules\\\\([A-Z][A-Za-z0-9]*)\\\\([A-Za-z0-9_\\\\]*)/', (string) file_get_contents($path), $matches, PREG_SET_ORDER);
        foreach ($matches as [$name, $target]) {
            if ($target !== $module && $target !== 'Shared') {
                $found[substr($path, strlen(dirname($root)) + 1)][] = $name;
            }
        }
    }

    return array_map(fn (array $names) => array_values(array_unique($names)), $found);
}

function isAllowedCrossModuleName(string $name): bool
{
    $rest = (string) preg_replace('/^Modules\\\\[A-Za-z0-9]+\\\\/', '', $name);

    foreach (MODULE_ALLOWED_PARTS as $part) {
        if (str_starts_with($rest, $part)) {
            return true;
        }
    }

    return false;
}

function isModelType(string $class): bool
{
    return preg_match('/^Modules\\\\[A-Za-z0-9]+\\\\Domain\\\\Models\\\\/', ltrim($class, '\\')) === 1;
}

/**
 * @return list<string> class names in a type, unions and nullables included
 */
function typeClassNames(?ReflectionType $type): array
{
    if ($type === null) {
        return [];
    }
    if ($type instanceof ReflectionNamedType) {
        return $type->isBuiltin() ? [] : [$type->getName()];
    }
    if ($type instanceof ReflectionUnionType || $type instanceof ReflectionIntersectionType) {
        return array_merge(...array_map(fn (ReflectionType $t) => typeClassNames($t), $type->getTypes()));
    }

    return [];
}

it('lets modules use only each other\'s services, contracts, data and events', function () {
    $broken = [];
    foreach (crossModuleReferences() as $file => $names) {
        if (str_starts_with($file, 'Modules/Shared/')) {
            // The shared kernel uses no other module at all.
            $bad = $names;
        } else {
            $bad = array_values(array_filter($names, fn (string $name) => ! isAllowedCrossModuleName($name)));
        }
        if ($bad !== []) {
            $broken[] = $file.': '.implode(', ', $bad);
        }
    }

    expect($broken)->toBe([], "These files reach into other modules:\n".implode("\n", $broken));
});

it('keeps models out of the services, data and events that modules share', function () {
    $leaks = [];
    $shared = array_unique(array_merge(...array_values(crossModuleReferences())));

    foreach ($shared as $class) {
        if (! isAllowedCrossModuleName($class) || ! class_exists($class) && ! interface_exists($class)) {
            continue;
        }
        $reflection = new ReflectionClass($class);

        foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            foreach (typeClassNames($property->getType()) as $type) {
                if (isModelType($type)) {
                    $leaks[] = "{$class}::\${$property->getName()} is a {$type}";
                }
            }
        }

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() !== $class) {
                continue;
            }
            $types = typeClassNames($method->getReturnType());
            foreach ($method->getParameters() as $parameter) {
                $types = array_merge($types, typeClassNames($parameter->getType()));
            }
            foreach ($types as $type) {
                if (isModelType($type)) {
                    $leaks[] = "{$class}::{$method->getName()}() takes or returns a {$type}";
                }
            }
        }
    }

    expect(array_values(array_unique($leaks)))->toBe([], "These shared classes hand out models:\n".implode("\n", $leaks));
});

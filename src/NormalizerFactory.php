<?php

declare(strict_types=1);

/*
 * This file is part of package ang3/php-etl-normalizer-transformer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\ETL\Bridge\Normalizer;

use Ang3\Component\Normalizer\Exception\InvalidParameterException;
use Ang3\Component\Normalizer\NormalizerInterface;

/**
 * Builds a normalizer from options, the way a configuration gives them: the keys are the parameters of the constructor in
 * snake case ("decimal_separator" for $decimalSeparator), and the enum parameters take their backed values ("half_up" for
 * Rounding::HalfUp).
 *
 * The strict types of this file make a parameter of the wrong type an error instead of a silent conversion.
 */
final class NormalizerFactory
{
    /**
     * @template T of NormalizerInterface
     *
     * @param class-string<T>         $class
     * @param array<array-key, mixed> $options
     *
     * @return T
     *
     * @throws InvalidParameterException when an option is unknown or invalid; the parameter and the path are in snake case
     */
    public static function create(string $class, array $options = []): NormalizerInterface
    {
        $parameters = [];

        foreach ((new \ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $parameters[$parameter->getName()] = $parameter;
        }

        $arguments = [];

        foreach ($options as $option => $value) {
            $option = (string) $option;
            $parameter = $parameters[self::camelCase($option)] ?? throw new InvalidParameterException($option, sprintf('The option "%s" does not exist.', $option));
            $arguments[$parameter->getName()] = self::convert($parameter, $option, $value);
        }

        try {
            return new $class(...$arguments);
        } catch (InvalidParameterException $e) {
            throw new InvalidParameterException(self::snakeCase($e->parameter()), $e->getMessage(), self::snakeCase($e->path()), $e);
        } catch (\TypeError $e) {
            throw new InvalidParameterException('', $e->getMessage(), previous: $e);
        }
    }

    public static function camelCase(string $name): string
    {
        return lcfirst(str_replace('_', '', ucwords($name, '_')));
    }

    public static function snakeCase(string $name): string
    {
        return strtolower((string) preg_replace('/(?<=[a-z0-9])[A-Z]/', '_$0', $name));
    }

    /**
     * Converts the backed value of an enum parameter to its case.
     *
     * @throws InvalidParameterException
     */
    private static function convert(\ReflectionParameter $parameter, string $option, mixed $value): mixed
    {
        $enum = self::enumClass($parameter);

        if (null === $enum || !(\is_string($value) || \is_int($value))) {
            return $value;
        }

        return $enum::tryFrom($value) ?? throw new InvalidParameterException($option, sprintf('The value must be one of "%s".', implode('", "', array_map(static fn (\BackedEnum $case): string => (string) $case->value, $enum::cases()))));
    }

    /**
     * @return class-string<\BackedEnum>|null
     */
    public static function enumClass(\ReflectionParameter $parameter): ?string
    {
        $type = $parameter->getType();

        if (!$type instanceof \ReflectionNamedType || $type->isBuiltin()) {
            return null;
        }

        $class = $type->getName();

        return is_subclass_of($class, \BackedEnum::class) ? $class : null;
    }
}

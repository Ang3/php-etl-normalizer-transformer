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

        // By option name, as the describer names them: "strip_html_tags" for $stripHTMLTags
        foreach ((new \ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $parameters[self::snakeCase($parameter->getName())] = $parameter;
        }

        $arguments = [];

        foreach ($options as $option => $value) {
            $option = (string) $option;
            $parameter = $parameters[$option] ?? throw new InvalidParameterException($option, sprintf('The option "%s" does not exist.', $option));
            $arguments[$parameter->getName()] = self::convert($parameter, $option, $value);
        }

        try {
            return new $class(...$arguments);
        } catch (InvalidParameterException $e) {
            // Only the parameter is renamed in the path: the keys of a map ("replacements.MyKey") are kept
            $option = self::snakeCase($e->parameter());
            $message = (string) preg_replace('/^Invalid parameter "[^"]*": /', '', $e->getMessage());

            throw new InvalidParameterException($option, $message, $option.substr($e->path(), \strlen($e->parameter())), $e);
        } catch (\TypeError $e) {
            // "...(): Argument #13 ($minorUnits) must be of type ?int, string given"
            preg_match('/\(\$(\w+)\) must be of type (\S+), (\S+) given/', $e->getMessage(), $matches);
            $option = self::snakeCase($matches[1] ?? '');

            throw new InvalidParameterException($option, isset($matches[2], $matches[3]) ? sprintf('Expected a value of type "%s", got "%s".', $matches[2], $matches[3]) : $e->getMessage(), previous: $e);
        }
    }

    public static function snakeCase(string $name): string
    {
        // "decimalSeparator" gives "decimal_separator", "stripHTMLTags" gives "strip_html_tags"
        return strtolower((string) preg_replace(['/(?<=[a-z0-9])(?=[A-Z])/', '/(?<=[A-Z])(?=[A-Z][a-z])/'], '_', $name));
    }

    /**
     * Converts the backed value of an enum parameter to its case.
     *
     * @throws InvalidParameterException
     */
    private static function convert(\ReflectionParameter $parameter, string $option, mixed $value): mixed
    {
        $listEnum = self::listEnumClass($parameter);

        // A list of enums ("list<PhoneType>"): each item
        if (null !== $listEnum && \is_array($value)) {
            return array_map(
                static fn (int|string $index, mixed $item): mixed => self::toCase($listEnum, $item, $option, sprintf('%s[%s]', $option, $index)),
                array_keys($value),
                array_values($value),
            );
        }

        $enum = self::enumClass($parameter);

        return null === $enum ? $value : self::toCase($enum, $value, $option, $option);
    }

    /**
     * @param class-string<\BackedEnum> $enum
     *
     * @throws InvalidParameterException
     */
    private static function toCase(string $enum, mixed $value, string $option, string $path): mixed
    {
        if (!(\is_string($value) || \is_int($value))) {
            return $value;
        }

        return $enum::tryFrom($value) ?? throw new InvalidParameterException($option, sprintf('The value must be one of "%s".', implode('", "', array_map(static fn (\BackedEnum $case): string => (string) $case->value, $enum::cases()))), $path);
    }

    /**
     * The enum of the items of a list parameter, from its PHPDoc ("@param list<PhoneType> $types"). The name is resolved
     * as a fully qualified name, then through the imports of the file of the class, then in its namespace.
     *
     * @return class-string<\BackedEnum>|null
     */
    public static function listEnumClass(\ReflectionParameter $parameter): ?string
    {
        $function = $parameter->getDeclaringFunction();
        $class = $parameter->getDeclaringClass();

        if (null === $class || 1 !== preg_match('/@param\s+(?:list|array)<(?:[^,<>]+,\s*)?([\\\\\w]+)>(?:\|null)?\s+\$'.preg_quote($parameter->getName(), '/').'\b/', (string) $function->getDocComment(), $matches)) {
            return null;
        }

        $name = $matches[1];
        $candidates = [ltrim($name, '\\')];
        $file = $class->getFileName();

        if (!str_starts_with($name, '\\') && false !== $file && preg_match_all('/^use\s+([\\\\\w]+)(?:\s+as\s+(\w+))?;/m', (string) file_get_contents($file), $imports, \PREG_SET_ORDER) > 0) {
            foreach ($imports as $import) {
                $alias = $import[2] ?? '';
                $alias = '' !== $alias ? $alias : substr((string) strrchr('\\'.$import[1], '\\'), 1);

                if ($alias === $name) {
                    $candidates[] = $import[1];
                }
            }
        }

        $candidates[] = $class->getNamespaceName().'\\'.$name;

        foreach ($candidates as $candidate) {
            if (is_subclass_of($candidate, \BackedEnum::class)) {
                return $candidate;
            }
        }

        return null;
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

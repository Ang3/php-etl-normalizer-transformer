<?php

/*
 * This file is part of package ang3/php-etl-normalizer-transformer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\ETL\Bridge\Normalizer;

use Ang3\Component\ETL\Options\OptionDefinition;
use Ang3\Component\ETL\Options\OptionType;
use Ang3\Component\Normalizer\NormalizerInterface;

/**
 * Describes the options of a normalizer from its constructor: one option per parameter, in snake case, typed from the
 * PHP type and the PHPDoc of the parameter (list<string>, array<string, string>...), the enums becoming strings limited
 * to their backed values.
 *
 * The metadata of each option give the name of the parameter ("parameter") and, for an enum, its class ("enum").
 */
final class NormalizerDescriber
{
    private const SCALAR_TYPES = ['string' => OptionType::String, 'int' => OptionType::Int, 'float' => OptionType::Float, 'bool' => OptionType::Bool];

    /**
     * @param class-string<NormalizerInterface> $class
     *
     * @return list<OptionDefinition>
     */
    public static function describe(string $class): array
    {
        $constructor = (new \ReflectionClass($class))->getConstructor();

        if (null === $constructor) {
            return [];
        }

        $docTypes = self::docTypes((string) $constructor->getDocComment());

        return array_map(
            static fn (\ReflectionParameter $parameter): OptionDefinition => self::describeParameter($parameter, $docTypes[$parameter->getName()] ?? null),
            $constructor->getParameters(),
        );
    }

    private static function describeParameter(\ReflectionParameter $parameter, ?string $docType): OptionDefinition
    {
        $enum = NormalizerFactory::enumClass($parameter);
        [$type, $itemType] = null !== $enum
            ? ['int' === (string) (new \ReflectionEnum($enum))->getBackingType() ? OptionType::Int : OptionType::String, null]
            : self::type($parameter->getType(), $docType);
        $required = !$parameter->isDefaultValueAvailable();
        $default = $required ? null : $parameter->getDefaultValue();

        return new OptionDefinition(
            name: NormalizerFactory::snakeCase($parameter->getName()),
            type: $type,
            required: $required,
            default: $default instanceof \BackedEnum ? $default->value : $default,
            nullable: $parameter->allowsNull() && OptionType::Mixed !== $type,
            allowedValues: null === $enum ? [] : array_map(static fn (\BackedEnum $case): int|string => $case->value, $enum::cases()),
            itemType: $itemType,
            metadata: array_filter(['parameter' => $parameter->getName(), 'enum' => $enum]),
        );
    }

    /**
     * @return array{OptionType, OptionType|null}
     */
    private static function type(?\ReflectionType $type, ?string $docType): array
    {
        if ($type instanceof \ReflectionUnionType) {
            $names = array_map(static fn (\ReflectionType $item): string => $item instanceof \ReflectionNamedType ? $item->getName() : '', $type->getTypes());
            $names = array_values(array_diff($names, ['null']));
            sort($names);

            return [['float', 'int'] === $names ? OptionType::Number : OptionType::Mixed, null];
        }

        if (!$type instanceof \ReflectionNamedType) {
            return [OptionType::Mixed, null];
        }

        if ('array' !== $type->getName()) {
            return [self::SCALAR_TYPES[$type->getName()] ?? OptionType::Mixed, null];
        }

        // list<string>, array<string, string>, array<array-key, mixed>...
        if (null !== $docType && 1 === preg_match('/^(list|array)<(?:[^,<>]+,\s*)?([a-z]+)>(\|null)?$/', $docType, $matches)) {
            return ['list' === $matches[1] ? OptionType::List : OptionType::Map, self::SCALAR_TYPES[$matches[2]] ?? null];
        }

        return [OptionType::Map, null];
    }

    /**
     * @return array<string, string> the PHPDoc types by parameter
     */
    private static function docTypes(string $docComment): array
    {
        preg_match_all('/@param\s+((?:[^\s<]|<[^>]*>)+)\s+\$(\w+)/', $docComment, $matches, \PREG_SET_ORDER);

        return array_column($matches, 1, 2);
    }
}

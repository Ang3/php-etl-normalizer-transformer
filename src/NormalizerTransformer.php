<?php

/*
 * This file is part of package ang3/php-etl-normalizer-transformer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\ETL\Bridge\Normalizer;

use Ang3\Component\ETL\Contract\ContextInterface;
use Ang3\Component\ETL\Contract\Enum\EtlErrorCode;
use Ang3\Component\ETL\Contract\FieldTransformerInterface;
use Ang3\Component\ETL\Exception\InvalidFieldValueException;
use Ang3\Component\ETL\Exception\UnsupportedFieldValueException;
use Ang3\Component\ETL\Metadata\FieldMetadata;
use Ang3\Component\ETL\Options\OptionDefinition;
use Ang3\Component\ETL\Options\OptionsSchema;
use Ang3\Component\ETL\Options\OptionType;
use Ang3\Component\Normalizer\Exception\InvalidParameterException;
use Ang3\Component\Normalizer\Exception\NormalizationException;
use Ang3\Component\Normalizer\Exception\UnsupportedValueException;
use Ang3\Component\Normalizer\NormalizerInterface;

/**
 * A normalizer as a named transformer.
 *
 * The options of the step are the parameters of the constructor of the normalizer, in snake case (see
 * NormalizerDescriber); they are checked before the first row, the normalizer itself included. The normalizer is built
 * once per set of options.
 *
 * "parameters_from_fields" gives parameters read on each row, e.g. {"currency": "currency_code"}: the value of another
 * field (a processed field, else a raw input column), when it is filled, replaces the option. The normalizers are then
 * built once per distinct set of parameters, within a bounded cache.
 *
 * The errors of the normalizer become validation errors of the field: the code of the engine when it knows it
 * ("invalid_date"...), else "invalid_field_value" with the code of the normalizer in the "normalizer_code" detail.
 */
final class NormalizerTransformer implements FieldTransformerInterface
{
    public const PARAMETERS_FROM_FIELDS = 'parameters_from_fields';

    /**
     * Beyond this number of normalizers built for a transformer, the cache is cleared: the memory stays constant.
     */
    private const MAX_NORMALIZERS = 64;

    private ?OptionsSchema $optionsSchema = null;

    /**
     * @var array<string, NormalizerInterface>
     */
    private array $normalizers = [];

    /**
     * @param class-string<NormalizerInterface> $class
     */
    public function __construct(private readonly string $name, private readonly string $class)
    {
        if (!is_subclass_of($class, NormalizerInterface::class)) {
            throw new \InvalidArgumentException(sprintf('The class "%s" is not a normalizer.', $class));
        }
    }

    public function name(): string
    {
        return $this->name;
    }

    /**
     * @return class-string<NormalizerInterface>
     */
    public function normalizerClass(): string
    {
        return $this->class;
    }

    public function optionsSchema(): OptionsSchema
    {
        return $this->optionsSchema ??= (new OptionsSchema(
            ...NormalizerDescriber::describe($this->class),
            ...[new OptionDefinition(self::PARAMETERS_FROM_FIELDS, OptionType::Map, default: [], itemType: OptionType::String)],
        ))->withValidator($this->validate(...));
    }

    public function transform(mixed $value, array $options, FieldMetadata $field, ContextInterface $context): mixed
    {
        if (null === $value) {
            return null;
        }

        $parameters = $this->parameters($options, $context);

        try {
            $normalizer = $this->normalizer($parameters);
        } catch (InvalidParameterException $e) {
            // A parameter read on the row is invalid
            throw new InvalidFieldValueException(field: $field, value: $value, details: ['transformer' => $this->name, 'reason' => 'invalid_parameter', 'parameter' => $e->path()], message: sprintf('The value of field "%s" cannot be normalized: %s', $field->reference, $e->getMessage()), previous: $e);
        }

        try {
            return $normalizer->normalize($value);
        } catch (UnsupportedValueException $e) {
            throw new UnsupportedFieldValueException($field, $value, (string) ($e->details()['expected'] ?? 'a supported value'), previous: $e);
        } catch (NormalizationException $e) {
            $code = EtlErrorCode::tryFrom($e->errorCode());

            throw new InvalidFieldValueException(field: $field, value: $value, errorCode: $code ?? EtlErrorCode::InvalidFieldValue, details: ['transformer' => $this->name] + (null === $code ? ['normalizer_code' => $e->errorCode()] : []) + $e->details(), message: sprintf('The value of field "%s" is invalid: %s', $field->reference, $e->getMessage()), previous: $e);
        }
    }

    /**
     * Checks the options with the normalizer itself, before the first row.
     *
     * @param array<string, mixed> $options
     *
     * @return array<string, string>
     */
    private function validate(array $options): array
    {
        $fromFields = $this->fromFields($options);

        foreach (array_keys($fromFields) as $parameter) {
            if (!\array_key_exists($parameter, $options)) {
                return [self::PARAMETERS_FROM_FIELDS.'.'.$parameter => sprintf('The option "%s" does not exist.', $parameter)];
            }
        }

        // The options are the parameters of the rows where the fields are empty: they must be valid too
        try {
            $this->normalizer($this->parameters($options));
        } catch (InvalidParameterException $e) {
            return [$e->path() => $e->getMessage()];
        }

        return [];
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @throws InvalidParameterException
     */
    private function normalizer(array $parameters): NormalizerInterface
    {
        $key = serialize($parameters);

        if (isset($this->normalizers[$key])) {
            return $this->normalizers[$key];
        }

        if (\count($this->normalizers) >= self::MAX_NORMALIZERS) {
            $this->normalizers = [];
        }

        return $this->normalizers[$key] = NormalizerFactory::create($this->class, $parameters);
    }

    /**
     * The parameters of the normalizer: the options, completed with the values read on the row.
     *
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function parameters(array $options, ?ContextInterface $context = null): array
    {
        $fromFields = $this->fromFields($options);
        unset($options[self::PARAMETERS_FROM_FIELDS]);

        if (null !== $context) {
            foreach ($fromFields as $parameter => $field) {
                $value = $context->get($field);

                if (null !== $value && (!\is_string($value) || '' !== trim($value))) {
                    $options[$parameter] = $this->coerce($parameter, \is_string($value) ? trim($value) : $value);
                }
            }
        }

        return $options;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, string>
     */
    private function fromFields(array $options): array
    {
        $fromFields = $options[self::PARAMETERS_FROM_FIELDS] ?? [];

        return \is_array($fromFields) ? array_filter(array_map(static fn (mixed $field): string => \is_string($field) ? $field : '', array_combine(array_map('strval', array_keys($fromFields)), $fromFields))) : [];
    }

    /**
     * Converts a value read on a row (usually a string) to the type of the option: "2" to 2, "yes" to true, "a, b" to a
     * list. A value which cannot be converted is kept as is, and rejected by the normalizer with the name of the
     * parameter.
     */
    private function coerce(string $parameter, mixed $value): mixed
    {
        if (!\is_string($value) || !$this->optionsSchema()->has($parameter)) {
            return $value;
        }

        return match ($this->optionsSchema()->get($parameter)->type) {
            OptionType::Int => 1 === preg_match('/^[+-]?\d+$/', $value) ? (int) $value : $value,
            OptionType::Float, OptionType::Number => is_numeric(str_replace(',', '.', $value)) ? +str_replace(',', '.', $value) : $value,
            OptionType::Bool => match (strtolower($value)) {
                '1', 'true', 'yes', 'y', 'on', 'oui', 'o' => true,
                '0', 'false', 'no', 'n', 'off', 'non' => false,
                default => $value,
            },
            OptionType::List => array_values(array_filter(array_map('trim', explode(',', $value)), static fn (string $item): bool => '' !== $item)),
            default => $value,
        };
    }
}

<?php

/*
 * This file is part of package ang3/php-etl-normalizer-transformer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\ETL\Bridge\Normalizer\Tests;

use Ang3\Component\ETL\Bridge\Normalizer\NormalizerDescriber;
use Ang3\Component\ETL\Bridge\Normalizer\NormalizerFactory;
use Ang3\Component\ETL\Bridge\Normalizer\NormalizerTransformer;
use Ang3\Component\ETL\Bridge\Normalizer\NormalizerTransformers;
use Ang3\Component\ETL\Bridge\Normalizer\Tests\Fixtures\CodeNormalizer;
use Ang3\Component\ETL\Bridge\Normalizer\Tests\Fixtures\Level;
use Ang3\Component\ETL\Bridge\Normalizer\Tests\Fixtures\TagNormalizer;
use Ang3\Component\ETL\Configuration\ConfigurationViolationCode;
use Ang3\Component\ETL\Dataset\Dataset;
use Ang3\Component\ETL\Exception\InvalidConfigurationException;
use Ang3\Component\ETL\Metadata\ComponentMetadata;
use Ang3\Component\ETL\Metadata\FieldMetadata;
use Ang3\Component\ETL\Metadata\FieldSourceMetadata;
use Ang3\Component\ETL\Options\OptionType;
use Ang3\Component\ETL\Pipeline\PipelineBuilder;
use Ang3\Component\ETL\Result\EtlReport;
use Ang3\Component\ETL\Result\ProcessedRow;
use Ang3\Component\ETL\Writer\CallbackWriter;
use Ang3\Component\Normalizer\Date\DateNormalizer;
use Ang3\Component\Normalizer\Exception\InvalidParameterException;
use Ang3\Component\Normalizer\Number\NumberNormalizer;
use PHPUnit\Framework\TestCase;

final class NormalizerTransformerTest extends TestCase
{
    /**
     * @var list<array<string, mixed>>
     */
    private array $outputs = [];

    public function testOptionsAreDescribedFromTheConstructor(): void
    {
        $options = [];

        foreach (NormalizerDescriber::describe(NumberNormalizer::class) as $definition) {
            $options[$definition->name] = $definition;
        }

        self::assertSame('decimal_separator', $options['decimal_separator']->name);
        self::assertSame(OptionType::String, $options['decimal_separator']->type);
        self::assertSame('.', $options['decimal_separator']->default);
        self::assertSame(['.', ',', 'auto'], $options['decimal_separator']->allowedValues);
        self::assertSame(['parameter' => 'decimalSeparator', 'enum' => \Ang3\Component\Normalizer\Number\DecimalSeparator::class], $options['decimal_separator']->metadata);

        self::assertSame(OptionType::List, $options['thousands_separators']->type);
        self::assertSame(OptionType::String, $options['thousands_separators']->itemType);
        self::assertSame([], $options['strip_characters']->default);
        self::assertSame(OptionType::Int, $options['minor_units']->type);
        self::assertTrue($options['minor_units']->nullable);
        self::assertSame(OptionType::Number, $options['min']->type);
        self::assertFalse($options['allow_negative']->required);

        $date = [];

        foreach (NormalizerDescriber::describe(DateNormalizer::class) as $definition) {
            $date[$definition->name] = $definition;
        }

        self::assertSame(OptionType::Map, $date['replacements']->type);
        self::assertSame(OptionType::String, $date['replacements']->itemType);
    }

    public function testEveryGenericNormalizerIsDescribedConsistently(): void
    {
        $required = ['case' => ['mode' => 'upper'], 'keep_characters' => ['keep' => 'digits'], 'truncate' => ['max_length' => 3], 'pad' => ['length' => 3], 'replace' => ['replacements' => ['a' => 'b']], 'regex_extract' => ['pattern' => '/a/'], 'regex_replace' => ['pattern' => '/a/'], 'map' => ['map' => ['a' => 'b']]];

        foreach (NormalizerTransformers::create(NormalizerTransformers::GENERIC) as $transformer) {
            // The defaults satisfy the described types, and the normalizer accepts them
            $options = $transformer->optionsSchema()->resolve($required[$transformer->name()] ?? []);

            self::assertArrayHasKey('parameters_from_fields', $options);
            self::assertNull($transformer->transform(null, $options, new FieldMetadata('a'), $this->createStub(\Ang3\Component\ETL\Contract\ContextInterface::class)) ?? null);
        }
    }

    public function testNormalizersAreBuiltFromOptions(): void
    {
        $normalizer = NormalizerFactory::create(NumberNormalizer::class, ['decimal_separator' => ',', 'rounding' => 'half_up', 'precision' => 1]);

        // "half_up" becomes Rounding::HalfUp: 12.35 is rounded up
        self::assertSame(12.4, $normalizer->normalize('12,35'));
        self::assertSame(12.3, NormalizerFactory::create(NumberNormalizer::class, ['decimal_separator' => ',', 'rounding' => 'down', 'precision' => 1])->normalize('12,35'));

        foreach ([
            [['unknown' => 1], 'unknown'],
            [['rounding' => 'ceil'], 'rounding'],
            [['min' => 10, 'max' => 1], 'max'],
            [['thousands_separators' => ['.', 2]], 'thousands_separators[1]'],
        ] as [$options, $path]) {
            try {
                NormalizerFactory::create(NumberNormalizer::class, $options);
                self::fail('The options were expected to be invalid.');
            } catch (InvalidParameterException $exception) {
                self::assertSame($path, $exception->path());
            }
        }
    }

    public function testInAPipeline(): void
    {
        $report = $this->process([
            new FieldMetadata('weight', new FieldSourceMetadata('Poids'), steps: [
                new ComponentMetadata('clean'),
                new ComponentMetadata('number', ['decimal_separator' => ',', 'strip_characters' => ['kg'], 'minor_units' => 2, 'rounding' => 'half_up']),
            ]),
            new FieldMetadata('date', new FieldSourceMetadata('Date'), steps: [new ComponentMetadata('date', ['formats' => ['d/m/Y'], 'output' => 'string', 'output_format' => 'Y-m-d'])]),
        ], [
            ['Poids' => ' 1 234,567 kg ', 'Date' => '15/01/2024'],
            ['Poids' => 'abc', 'Date' => '31/02/2024'],
        ]);

        self::assertFalse($report->hasFatalError());
        self::assertSame(1, $report->validRows());
        self::assertSame([['weight' => 123457, 'date' => '2024-01-15']], $this->outputs);
        self::assertSame(['invalid_number' => 1, 'invalid_date' => 1], $report->errorCountsByCode());

        $error = $report->sampleErrors()[0];
        self::assertSame('number', $error->errorParameters['transformer']);
        self::assertSame('a number', $error->errorParameters['expected']);
        self::assertStringStartsWith('The value of field "weight" is invalid: ', $error->message);
    }

    public function testTheOptionsAreCheckedBeforeTheFirstRow(): void
    {
        $report = $this->process([
            new FieldMetadata('a', steps: [new ComponentMetadata('number', ['rounding' => 'ceil', 'unknown' => 1])]),
            new FieldMetadata('b', steps: [new ComponentMetadata('number', ['min' => 10, 'max' => 1])]),
            new FieldMetadata('c', steps: [new ComponentMetadata('date', ['formats' => ['d/m/Y', 42]])]),
            new FieldMetadata('d', steps: [new ComponentMetadata('pad')]),
        ], [['a' => '1']]);

        self::assertTrue($report->hasFatalError());
        self::assertSame([], $this->outputs);
        self::assertSame(
            [
                ['fields[0].steps[0].options.unknown', ConfigurationViolationCode::UnknownOption],
                ['fields[0].steps[0].options.rounding', ConfigurationViolationCode::InvalidOptionValue],
                ['fields[1].steps[0].options.max', ConfigurationViolationCode::InvalidOptionValue],
                ['fields[2].steps[0].options.formats[1]', ConfigurationViolationCode::InvalidOptionType],
                ['fields[3].steps[0].options.length', ConfigurationViolationCode::MissingOption],
            ],
            array_map(static fn ($violation): array => [$violation->path, $violation->code], $report->configurationViolations()),
        );
    }

    public function testParametersFromFields(): void
    {
        $report = $this->process([
            new FieldMetadata('separator', new FieldSourceMetadata('Separator')),
            new FieldMetadata('amount', new FieldSourceMetadata('Amount'), steps: [
                new ComponentMetadata('number', ['decimal_separator' => '.', 'parameters_from_fields' => ['decimal_separator' => 'separator']]),
            ]),
        ], [
            ['Separator' => ',', 'Amount' => '12,5'],
            ['Separator' => '', 'Amount' => '12.5'],
            ['Separator' => ';', 'Amount' => '12;5'],
        ]);

        self::assertSame(2, $report->validRows());
        self::assertSame([['separator' => ',', 'amount' => 12.5], ['separator' => '', 'amount' => 12.5]], $this->outputs);
        self::assertSame('invalid_parameter', $report->sampleErrors()[0]->errorParameters['reason']);
        self::assertSame('decimal_separator', $report->sampleErrors()[0]->errorParameters['parameter']);

        $this->expectException(InvalidConfigurationException::class);
        (new NormalizerTransformer('number', NumberNormalizer::class))->optionsSchema()->resolve(['parameters_from_fields' => ['unknown' => 'a']]);
    }

    public function testParametersWithAcronymsAndIntEnums(): void
    {
        $options = [];

        foreach (NormalizerDescriber::describe(TagNormalizer::class) as $definition) {
            $options[$definition->name] = $definition;
        }

        self::assertSame(['strip_html_tags', 'level', 'repeat', 'levels'], array_keys($options));
        self::assertSame(OptionType::Int, $options['level']->type);
        self::assertSame([1, 2], $options['level']->allowedValues);
        self::assertSame(Level::class, $options['level']->enum);
        // A list of enums, from the PHPDoc
        self::assertSame(OptionType::List, $options['levels']->type);
        self::assertSame(Level::class, $options['levels']->enum);
        self::assertSame(OptionType::Int, $options['levels']->itemType);

        $transformer = new NormalizerTransformer('tag', TagNormalizer::class);
        $resolved = $transformer->optionsSchema()->resolve(['strip_html_tags' => false, 'level' => 2, 'levels' => [1, 2]]);
        self::assertSame(Level::High, $resolved['level']);
        self::assertSame([Level::Low, Level::High], $resolved['levels']);
        self::assertSame('<b>a</b>212', $transformer->transform('<b>a</b>', $resolved, new FieldMetadata('a'), $this->createStub(\Ang3\Component\ETL\Contract\ContextInterface::class)));

        try {
            $transformer->optionsSchema()->resolve(['levels' => [1, 3]]);
            self::fail('The options were expected to be invalid.');
        } catch (InvalidConfigurationException $exception) {
            self::assertSame('levels[1]', $exception->violations()[0]->path);
        }

        // Built outside of the engine: the backed values of the items are converted
        self::assertSame('a112', NormalizerFactory::create(TagNormalizer::class, ['levels' => [1, 2]])->normalize('a'));
    }

    public function testErrorMessagesAndPaths(): void
    {
        try {
            NormalizerFactory::create(NumberNormalizer::class, ['minor_units' => -1]);
            self::fail('An exception was expected.');
        } catch (InvalidParameterException $exception) {
            self::assertSame('minor_units', $exception->path());
            self::assertSame('Invalid parameter "minor_units": The minor units must be a positive integer.', $exception->getMessage());
        }

        try {
            NormalizerFactory::create(NumberNormalizer::class, ['minor_units' => '2']);
            self::fail('An exception was expected.');
        } catch (InvalidParameterException $exception) {
            self::assertSame('minor_units', $exception->parameter());
            self::assertSame('Invalid parameter "minor_units": Expected a value of type "?int", got "string".', $exception->getMessage());
        }
    }

    public function testParametersFromFieldsAreTypedAndTheOptionsChecked(): void
    {
        $report = $this->process([
            new FieldMetadata('times', new FieldSourceMetadata('Times')),
            new FieldMetadata('tag', new FieldSourceMetadata('Tag'), steps: [
                new ComponentMetadata('tag', ['parameters_from_fields' => ['repeat' => 'times']]),
            ]),
        ], [
            ['Times' => '2', 'Tag' => 'a'],
            ['Times' => '', 'Tag' => 'b'],
            ['Times' => '3', 'Tag' => null],
            ['Times' => '0', 'Tag' => 'c'],
        ], ['tag' => TagNormalizer::class]);

        self::assertSame([['times' => '2', 'tag' => 'a1a1'], ['times' => '', 'tag' => 'b1'], ['times' => '3', 'tag' => null]], $this->outputs);
        self::assertSame('repeat', $report->sampleErrors()[0]->errorParameters['parameter']);

        // The options are the fallback of the empty fields: checked before the first row
        $this->expectException(InvalidConfigurationException::class);
        (new NormalizerTransformer('tag', TagNormalizer::class))->optionsSchema()->resolve(['repeat' => 0, 'parameters_from_fields' => ['repeat' => 'times']]);
    }

    public function testUnknownCodesAndUnsupportedValues(): void
    {
        $report = $this->process([
            new FieldMetadata('code', new FieldSourceMetadata('Code'), steps: [new ComponentMetadata('code')]),
        ], [['Code' => 'bad'], ['Code' => ['an', 'array']]], ['code' => CodeNormalizer::class]);

        self::assertSame(['invalid_field_value' => 1, 'unsupported_field_value' => 1], $report->errorCountsByCode());
        self::assertSame('invalid_code', $report->sampleErrors()[0]->errorParameters['normalizer_code']);
        self::assertSame('unknown_code', $report->sampleErrors()[0]->errorParameters['reason']);
    }

    public function testRegistration(): void
    {
        $builder = NormalizerTransformers::register(PipelineBuilder::create(), ['number' => CodeNormalizer::class]);

        self::assertCount(\count(NormalizerTransformers::GENERIC), array_filter(
            $builder->getTransformers()->all(),
            static fn ($transformer): bool => $transformer instanceof NormalizerTransformer,
        ));

        $number = $builder->getTransformers()->get('number');
        self::assertInstanceOf(NormalizerTransformer::class, $number);
        self::assertSame(CodeNormalizer::class, $number->normalizerClass(), 'A given normalizer replaces a generic one');
        self::assertTrue($builder->getTransformers()->has('template'), 'The transformers of the engine are kept');

        $this->expectException(\InvalidArgumentException::class);
        new NormalizerTransformer('date', \stdClass::class); // @phpstan-ignore argument.type
    }

    /**
     * @param list<FieldMetadata>                                                         $fields
     * @param list<array<string, mixed>>                                                  $rows
     * @param array<string, class-string<\Ang3\Component\Normalizer\NormalizerInterface>> $normalizers
     */
    private function process(array $fields, array $rows, array $normalizers = []): EtlReport
    {
        $this->outputs = [];
        $builder = PipelineBuilder::create()->writer(new CallbackWriter(function (ProcessedRow $row): void {
            if ($row->isValid()) {
                $this->outputs[] = $row->output->all();
            }
        }));

        return NormalizerTransformers::register($builder, $normalizers)->buildEngine()->process(Dataset::fromArrays($fields, $rows));
    }
}

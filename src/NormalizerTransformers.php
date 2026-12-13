<?php

/*
 * This file is part of package ang3/php-etl-normalizer-transformer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\ETL\Bridge\Normalizer;

use Ang3\Component\ETL\Pipeline\PipelineBuilder;
use Ang3\Component\Normalizer\Ascii\AsciiNormalizer;
use Ang3\Component\Normalizer\Bic\BicNormalizer;
use Ang3\Component\Normalizer\Boolean\BooleanNormalizer;
use Ang3\Component\Normalizer\Casing\CaseNormalizer;
use Ang3\Component\Normalizer\Clean\CleanNormalizer;
use Ang3\Component\Normalizer\Date\DateNormalizer;
use Ang3\Component\Normalizer\Email\EmailNormalizer;
use Ang3\Component\Normalizer\Hash\HashNormalizer;
use Ang3\Component\Normalizer\Iban\IbanNormalizer;
use Ang3\Component\Normalizer\Json\JsonNormalizer;
use Ang3\Component\Normalizer\KeepCharacters\KeepCharactersNormalizer;
use Ang3\Component\Normalizer\Map\MapNormalizer;
use Ang3\Component\Normalizer\NormalizerInterface;
use Ang3\Component\Normalizer\Number\NumberNormalizer;
use Ang3\Component\Normalizer\Pad\PadNormalizer;
use Ang3\Component\Normalizer\Regex\RegexExtractNormalizer;
use Ang3\Component\Normalizer\Regex\RegexReplaceNormalizer;
use Ang3\Component\Normalizer\Replace\ReplaceNormalizer;
use Ang3\Component\Normalizer\Split\SplitNormalizer;
use Ang3\Component\Normalizer\Truncate\TruncateNormalizer;
use Ang3\Component\Normalizer\Url\UrlNormalizer;
use Ang3\Component\Normalizer\Uuid\UuidNormalizer;

/**
 * Names of the generic normalizers of ang3/php-normalizer, and registration of normalizers on a pipeline builder.
 */
final class NormalizerTransformers
{
    /**
     * @var array<string, class-string<NormalizerInterface>>
     */
    public const GENERIC = [
        'clean' => CleanNormalizer::class,
        'case' => CaseNormalizer::class,
        'ascii' => AsciiNormalizer::class,
        'keep_characters' => KeepCharactersNormalizer::class,
        'truncate' => TruncateNormalizer::class,
        'pad' => PadNormalizer::class,
        'replace' => ReplaceNormalizer::class,
        'regex_extract' => RegexExtractNormalizer::class,
        'regex_replace' => RegexReplaceNormalizer::class,
        'map' => MapNormalizer::class,
        'split' => SplitNormalizer::class,
        'number' => NumberNormalizer::class,
        'boolean' => BooleanNormalizer::class,
        'date' => DateNormalizer::class,
        'email' => EmailNormalizer::class,
        'iban' => IbanNormalizer::class,
        'bic' => BicNormalizer::class,
        'url' => UrlNormalizer::class,
        'uuid' => UuidNormalizer::class,
        'json' => JsonNormalizer::class,
        'hash' => HashNormalizer::class,
    ];

    /**
     * @param array<string, class-string<NormalizerInterface>> $normalizers normalizers by name
     *
     * @return list<NormalizerTransformer>
     */
    public static function create(array $normalizers): array
    {
        return array_map(
            static fn (string $name, string $class): NormalizerTransformer => new NormalizerTransformer($name, $class),
            array_keys($normalizers),
            array_values($normalizers),
        );
    }

    /**
     * Registers the generic normalizers, then the given ones (which may replace a generic one of the same name).
     *
     * @param array<string, class-string<NormalizerInterface>> $normalizers other normalizers by name, e.g.
     *                                                                      ["phone" => PhoneNormalizer::class]
     */
    public static function register(PipelineBuilder $builder, array $normalizers = [], bool $generic = true): PipelineBuilder
    {
        foreach (self::create(array_replace($generic ? self::GENERIC : [], $normalizers)) as $transformer) {
            $builder->addTransformer($transformer);
        }

        return $builder;
    }
}

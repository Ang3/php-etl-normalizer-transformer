<?php

/*
 * This file is part of package ang3/php-etl-normalizer-transformer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\ETL\Bridge\Normalizer\Tests\Fixtures;

use Ang3\Component\Normalizer\AbstractNormalizer;

/**
 * A normalizer with an acronym in a parameter, an int-backed enum and an int parameter.
 */
final class TagNormalizer extends AbstractNormalizer
{
    /**
     * @param list<Level> $levels
     */
    public function __construct(
        private readonly bool $stripHTMLTags = true,
        private readonly Level $level = Level::Low,
        private readonly int $repeat = 1,
        private readonly array $levels = [],
    ) {
        self::check($repeat > 0, 'repeat', 'The repetition must be positive.');
    }

    public function normalize(mixed $value): mixed
    {
        $string = $this->stringify($value);

        $levels = implode('', array_map(static fn (Level $level): string => (string) $level->value, $this->levels));

        return str_repeat(($this->stripHTMLTags ? strip_tags($string) : $string).$this->level->value, $this->repeat).$levels;
    }
}

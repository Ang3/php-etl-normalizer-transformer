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
 * A normalizer with an error code unknown to the engine.
 */
final class CodeNormalizer extends AbstractNormalizer
{
    public function normalize(mixed $value): mixed
    {
        $code = $this->stringify($value);

        if ('bad' === $code) {
            throw $this->invalid($value, 'invalid_code', 'The code is invalid.', ['reason' => 'unknown_code']);
        }

        return $code;
    }
}

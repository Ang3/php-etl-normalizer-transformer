PHP ETL — Normalizer transformers
=================================

[![CI](https://github.com/Ang3/php-etl-normalizer-transformer/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Ang3/php-etl-normalizer-transformer/actions/workflows/ci.yml)
[![PHP Version Require](https://poser.pugx.org/ang3/php-etl-normalizer-transformer/require/php)](https://packagist.org/packages/ang3/php-etl-normalizer-transformer)
[![Latest Stable Version](https://poser.pugx.org/ang3/php-etl-normalizer-transformer/v/stable)](https://packagist.org/packages/ang3/php-etl-normalizer-transformer)
[![Latest Unstable Version](https://poser.pugx.org/ang3/php-etl-normalizer-transformer/v/unstable)](https://packagist.org/packages/ang3/php-etl-normalizer-transformer)
[![Total Downloads](https://poser.pugx.org/ang3/php-etl-normalizer-transformer/downloads)](https://packagist.org/packages/ang3/php-etl-normalizer-transformer)
[![License](https://poser.pugx.org/ang3/php-etl-normalizer-transformer/license)](https://packagist.org/packages/ang3/php-etl-normalizer-transformer)

The [normalizers](https://github.com/Ang3/php-normalizer) as transformers of the
[PHP ETL Engine](https://github.com/Ang3/php-etl-engine): any normalizer becomes a named step, configured with options
described from its constructor and checked before the first row.

Installation
------------

```bash
composer require ang3/php-etl-normalizer-transformer
```

Requires PHP >= 8.2.

Usage
-----

```php
use Ang3\Component\ETL\Bridge\Normalizer\NormalizerTransformers;
use Ang3\Component\ETL\Metadata\ComponentMetadata;
use Ang3\Component\ETL\Pipeline\PipelineBuilder;
use Ang3\Component\Normalizer\Phone\PhoneNormalizer;

// The generic normalizers (clean, number, date, email, iban...), plus others by name
$builder = NormalizerTransformers::register(PipelineBuilder::create()->writer($writer), ['phone' => PhoneNormalizer::class]);

// The options of a step are the parameters of the constructor, in snake case
steps: [
    new ComponentMetadata('clean'),
    new ComponentMetadata('number', ['decimal_separator' => ',', 'minor_units' => 2, 'rounding' => 'half_up']),
],
```

Documentation
-------------

  * 🇬🇧 [English](docs/en/index.md)
  * 🇫🇷 [Français](docs/fr/index.md)

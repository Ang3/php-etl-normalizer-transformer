# Normalizer transformers

> 🇫🇷 [Version française](../fr/index.md)

## Registration

`NormalizerTransformer` makes a normalizer a named transformer: `new NormalizerTransformer('phone', PhoneNormalizer::class)`.

`NormalizerTransformers::register($builder, $normalizers)` registers the generic normalizers of ang3/php-normalizer under
their usual names, then the given ones (a given name replaces a generic one):

| Name                                     | Normalizer                 |
|------------------------------------------|----------------------------|
| `clean`, `case`, `ascii`, `keep_characters`, `truncate`, `pad`, `replace` | Text |
| `regex_extract`, `regex_replace`, `split`, `map` | Patterns, parts, correspondence tables |
| `number`, `boolean`, `date`              | Numbers, booleans, dates   |
| `email`, `iban`, `bic`, `url`, `uuid`    | Identifiers                |
| `json`, `hash`                           | Encodings                  |

Pass `generic: false` to register the given normalizers only. `NormalizerTransformers::GENERIC` lists the generic names
and classes.

## Options

The options of a step are the **parameters of the constructor** of the normalizer:

- in snake case: `decimal_separator` for `$decimalSeparator`;
- the enums take their backed values: `half_up` for `Rounding::HalfUp` (an int for an int-backed enum), and so do
  the items of a list of enums (`list<PhoneType>` in the PHPDoc: `["mobile", "fixed_line"]`); they are resolved as
  cases;
- the types come from the PHP types and the PHPDoc (`list<string>`, `array<string, string>`...); the defaults, from the
  constructor.

`NormalizerDescriber::describe($class)` gives these option definitions; their metadata hold the name of the parameter
(`parameter`) and the class of an enum (`enum`) — e.g. to build a configuration form.

The options are checked **before the first row**, including by the normalizer itself: a violation is located by its
path, e.g. `fields[2].steps[0].options.formats[1]`. The normalizer is built once per set of options.

`NormalizerFactory::create($class, $options)` builds a normalizer from such options, outside of a pipeline.

## Parameters read on the rows

`parameters_from_fields` gives parameters read on each row: the value of another field (a processed field, else a raw
input column), when it is filled, replaces the option.

```php
// The currency of each amount is given by the "Currency" column; EUR when it is empty
new ComponentMetadata('money', ['currency' => 'EUR', 'parameters_from_fields' => ['currency' => 'Currency']]),
```

The value read on a row is converted to the type of the option: `"2"` for an int, `"yes"`/`"oui"`/`"1"` for a bool, `"a, b"`
for a list. The options themselves remain the parameters of the rows where the field is empty: they are checked before
the first row too, and a required parameter must be given as an option even when it is read on the rows.

The normalizers are then built once per distinct set of parameters, within a bounded cache. An invalid parameter read
on a row makes the row invalid (`invalid_field_value`, with the `invalid_parameter` reason and the `parameter`); a null
value is returned as null without reading the parameters.

## Errors

The errors of a normalizer become validation errors of the field:

- with the code of the engine when it knows it (`invalid_number`, `invalid_date`, `invalid_email`, `invalid_iban`...);
- else with `invalid_field_value` and the code of the normalizer in the `normalizer_code` detail;
- the details of the normalizer (`reason`, `expected`...) are kept, with the `transformer` name;
- an unsupported value (an array given to a text normalizer) is an `unsupported_field_value` error.

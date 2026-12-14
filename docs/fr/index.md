# Transformers de normaliseurs

> 🇬🇧 [English version](../en/index.md)

## Enregistrement

`NormalizerTransformer` fait d'un normaliseur un transformer nommé : `new NormalizerTransformer('phone', PhoneNormalizer::class)`.

`NormalizerTransformers::register($builder, $normalizers)` enregistre les normaliseurs génériques de ang3/php-normalizer
sous leurs noms habituels, puis ceux donnés (un nom donné remplace un normaliseur générique) :

| Nom                                      | Normaliseur                 |
|------------------------------------------|-----------------------------|
| `clean`, `case`, `ascii`, `keep_characters`, `truncate`, `pad`, `replace` | Texte |
| `regex_extract`, `regex_replace`, `split`, `map` | Motifs, parties, tables de correspondance |
| `number`, `boolean`, `date`              | Nombres, booléens, dates    |
| `email`, `iban`, `bic`, `url`, `uuid`    | Identifiants                |
| `json`, `hash`                           | Encodages                   |

Passez `generic: false` pour n'enregistrer que les normaliseurs donnés. `NormalizerTransformers::GENERIC` liste les noms et
les classes des normaliseurs génériques.

## Options

Les options d'une étape sont les **paramètres du constructeur** du normaliseur :

- en snake case : `decimal_separator` pour `$decimalSeparator` ;
- les enums prennent leurs valeurs : `half_up` pour `Rounding::HalfUp` (un entier pour un enum à valeurs entières), de
  même que les éléments d'une liste d'enums (`list<PhoneType>` dans la PHPDoc : `["mobile", "fixed_line"]`) ; ils sont
  résolus en cases ;
- les types viennent des types PHP et de la PHPDoc (`list<string>`, `array<string, string>`…) ; les valeurs par défaut,
  du constructeur.

`NormalizerDescriber::describe($class)` donne ces définitions d'options ; leurs métadonnées contiennent le nom du
paramètre (`parameter`) et la classe d'un enum (`enum`) — par exemple pour construire un formulaire de configuration.

Les options sont contrôlées **avant la première ligne**, y compris par le normaliseur lui-même : une violation est située
par son chemin, par exemple `fields[2].steps[0].options.formats[1]`. Le normaliseur est construit une fois par jeu
d'options.

`NormalizerFactory::create($class, $options)` construit un normaliseur à partir de telles options, hors d'un pipeline.

## Paramètres lus sur les lignes

`parameters_from_fields` donne des paramètres lus sur chaque ligne : la valeur d'un autre champ (un champ traité, sinon une
colonne brute de l'entrée), quand elle est renseignée, remplace l'option.

```php
// La devise de chaque montant est donnée par la colonne "Devise" ; EUR quand elle est vide
new ComponentMetadata('money', ['currency' => 'EUR', 'parameters_from_fields' => ['currency' => 'Devise']]),
```

La valeur lue sur une ligne est convertie dans le type de l'option : `"2"` pour un entier, `"yes"`/`"oui"`/`"1"` pour un
booléen, `"a, b"` pour une liste. Les options restent les paramètres des lignes où le champ est vide : elles sont donc
contrôlées elles aussi avant la première ligne, et un paramètre obligatoire doit être donné en option même s'il est lu
sur les lignes.

Les normaliseurs sont alors construits une fois par jeu de paramètres distinct, dans un cache borné. Un paramètre
invalide lu sur une ligne rend la ligne invalide (`invalid_field_value`, avec le motif `invalid_parameter` et le
`parameter`) ; une valeur nulle est renvoyée telle quelle, sans lire les paramètres.

## Erreurs

Les erreurs d'un normaliseur deviennent des erreurs de validation du champ :

- avec le code du moteur quand il le connaît (`invalid_number`, `invalid_date`, `invalid_email`, `invalid_iban`…) ;
- sinon avec `invalid_field_value` et le code du normaliseur dans le détail `normalizer_code` ;
- les détails du normaliseur (`reason`, `expected`…) sont conservés, avec le nom du `transformer` ;
- une valeur non supportée (un tableau donné à un normaliseur de texte) est une erreur `unsupported_field_value`.

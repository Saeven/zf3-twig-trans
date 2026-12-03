# Laminas Twig Translations: `{% trans %}` for Laminas MVC and ZfcTwig

[![PHPUnit](https://github.com/Saeven/zf3-twig-trans/actions/workflows/phpunit-task.yml/badge.svg)](https://github.com/Saeven/zf3-twig-trans/actions/workflows/phpunit-task.yml)
[![Latest Version](https://poser.pugx.org/saeven/zf3-twig-trans/v)](https://packagist.org/packages/saeven/zf3-twig-trans)
[![Total Downloads](https://poser.pugx.org/saeven/zf3-twig-trans/downloads)](https://packagist.org/packages/saeven/zf3-twig-trans)
[![License](https://poser.pugx.org/saeven/zf3-twig-trans/license)](https://packagist.org/packages/saeven/zf3-twig-trans)

**Translate Twig templates in Laminas.** This Laminas MVC module adds a `{% trans %}` tag to Twig templates rendered
by [ZfcTwig](https://github.com/kokspflanze/ZfcTwig). The tag reads the same gettext `.po`/`.mo` translation files as
the Laminas translator (`MvcTranslator`, from `laminas-i18n` and `laminas-mvc-i18n`). Your controllers, services,
forms and Twig views then share one set of translations.

Use it if you are:

- adding i18n and localization to a Laminas application that renders its views with Twig
- looking for a Laminas equivalent of Symfony's `{% trans %}` tag
- migrating a Zend Framework 3 (ZF3) application to Laminas. This package began as `zf3-twig-trans` and keeps
  that Composer name.

```twig
{% trans %}Home{% endtrans %}
{% trans from "errors" %}Sorry, something went wrong.{% endtrans %}
```

Features:

- Singular, plural, and inline translations
- Variable interpolation (`{{ name }}`)
- Per-tag text domains (`from "domain"`) and per-template defaults (`{% trans_default_domain %}`)
- Translator notes (`{% notes %}`) that are compiled into the template as comments

Based on the i18n extension from the [Twig-extensions](https://github.com/twigphp/Twig-extensions) project, which is now discontinued.

## Requirements

| Dependency                                        | Version                    |
|---------------------------------------------------|----------------------------|
| PHP                                               | 8.1, 8.2, 8.3, 8.4         |
| `ext-gettext`, `ext-intl`                         | any                        |
| Twig                                              | ^3.11                      |
| [kokspflanze/zfc-twig](https://github.com/kokspflanze/ZfcTwig) | ^4.0.1        |
| laminas/laminas-mvc                               | ^3.6                       |
| laminas/laminas-mvc-i18n                          | 1.7 – 1.9                  |

The module calls PHP's native gettext functions, so each locale you serve must also be installed on the
server (for example, `locale -a` should list `fr_CA.utf8`).

## Installation

```bash
composer require saeven/zf3-twig-trans
```

Enable the modules in `config/application.config.php` (or `modules.config.php`), with ZfcTwig loaded before this module:

```php
'modules' => [
    // ...
    'Laminas\I18n',
    'Laminas\Mvc\I18n',
    'ZfcTwig',
    'CirclicalTwigTrans',
],
```

> **Note:** This module aliases the `translator` service to `MvcTranslator`. If your application already defines a `translator` alias, remove it.

## Configuration

### 1. Organize your language files for gettext

gettext requires a `<locale>/LC_MESSAGES/<domain>.mo` layout. The file name is the text domain:

```
module/Application/language/
├── en_US/
│   └── LC_MESSAGES/
│       ├── application.po
│       └── application.mo
└── fr_CA/
    └── LC_MESSAGES/
        ├── application.po
        └── application.mo
```

The `.mo` files are what gets loaded at runtime. The `.po` files are sources that you compile with `msgfmt` (or a tool like Poedit).

### 2. Register each text domain with the translator

Add one `translation_file_patterns` entry per text domain in each module's config. `%s` in the pattern is replaced by the locale.

```php
'translator' => [
    'translation_file_patterns' => [
        [
            'type'        => 'gettext',
            'base_dir'    => __DIR__ . '/../language',
            'pattern'     => '%s/LC_MESSAGES/application.mo',
            'text_domain' => 'application',
        ],
    ],
],
```

The module reads this config at startup and calls `bindtextdomain()` for each entry. Two rules apply:

- **Every entry must set `text_domain`.** A missing one throws a `RuntimeException`.
- **Each text domain can appear only once.** The Laminas translator lets several `.mo` files share a domain, but
  gettext does not, so a duplicate also throws a `RuntimeException`. Naming each domain after its module avoids
  collisions.

### 3. Set the locale

Set the locale on the translator during bootstrap, for example in your `Application\Module`:

```php
use Laminas\Mvc\MvcEvent;

public function onBootstrap(MvcEvent $e): void
{
    $translator = $e->getApplication()->getServiceManager()->get('translator');
    $translator
        ->setLocale('fr_CA')
        ->setFallbackLocale('en_US');

    // Optional: the domain used by {% trans %} when no domain is specified
    textdomain('application');
}
```

When Twig loads the extension, it sets `LANG` and `LC_MESSAGES` from the translator's locale.

## Usage in templates

### Basic translation

```twig
{% trans %}Home{% endtrans %}
```

Inline form, for short strings:

```twig
{% trans "A 404 error occurred" %}
```

### Variables

Variables in the body become `%name%` placeholders in the message ID:

```twig
{% trans %}The apple has a {{ color }} color.{% endtrans %}
```

The matching `.po` entry:

```po
msgid "The apple has a %color% color."
msgstr "La pomme est de couleur %color%."
```

Only plain variable references are allowed (`{{ color }}`, not `{{ color|upper }}` or `{{ fruit.color }}`).
Assign anything more complex to a variable with `{% set %}` before the `trans` tag.

### Plurals

Put the singular form first, then `{% plural <count> %}` and the plural form. Inside the block, `{{ count }}` holds the count:

```twig
{% trans %}
    There is one bird.
{% plural birds %}
    There are {{ count }} birds.
{% endtrans %}
```

### Text domains

Choose a domain for a single tag with `from`:

```twig
{% trans from "errors" %}Sorry{% endtrans %}

{% trans from "errors" %}
    There is one error.
{% plural errorCount %}
    There are {{ count }} errors.
{% endtrans %}
```

Or set a default domain for every `trans` tag in a template:

```twig
{% trans_default_domain "errors" %}

{% trans %}Sorry{% endtrans %}
```

Domain resolution order:

1. The tag's `from "domain"`
2. The template's `{% trans_default_domain %}`
3. PHP's current gettext domain, set with `textdomain()` (gettext's default is `messages`)

Inside a `from` block, tags such as `{% set %}` or `{% apply %}` are not allowed in the body. Filters on variables are
accepted, but they are not applied: the raw variable value is substituted.

### Notes for translators

Add context for translators with `{% notes %}`. Notes have no effect on the rendered output.

```twig
{% trans %}
    Hello User!
{% notes %}
    Shown in the greeting area of the dashboard.
{% endtrans %}
```

## Usage in PHP

Controllers and services keep using the Laminas translator, with the same catalogs:

```php
/** @var \Laminas\Mvc\I18n\Translator $translator */
$translator = $container->get('translator');

$translator->translate('Home', 'application');
$translator->translate('Sorry', 'errors');

$count = 422;
sprintf($translator->translatePlural('There is one bird', 'There are %d birds', $count, 'application'), $count);
```

## Troubleshooting

- **Strings render untranslated.** Check that the locale is installed on the system (`locale -a`) and that the `.mo`
  files were recompiled after you edited the `.po`. gettext caches catalogs per process, so restart PHP-FPM after
  updating `.mo` files.
- **Plain `{% trans %}` tags are untranslated but `from` tags work.** With no domain specified, gettext uses its current
  domain. Call `textdomain()` during bootstrap or add `{% trans_default_domain %}` to the template.
- **`RuntimeException` about a domain configured more than once.** Give each `translation_file_patterns` entry a unique `text_domain`.

## Development

```bash
composer install
vendor/bin/phpunit
composer cs        # coding standard (phpcs)
```

CI runs the test suite on PHP 8.1 through 8.4.

## License

MIT. Issues and pull requests are welcome on [GitHub](https://github.com/Saeven/zf3-twig-trans/issues).

One entry per symptom: the message or behavior, its cause, and the fix.

- [Composer reports a missing `gd`, `zip` or `xmlreader` extension](#composer-reports-a-missing-gd-zip-or-xmlreader-extension)
- [Fixed](#fixed)

## Composer reports a missing `gd`, `zip` or `xmlreader` extension

`composer require uams-web/aether-campus-wayfinding` or `composer install` stops with:

```text
Your lock file does not contain a compatible set of packages. Please run composer update.
  - phpoffice/phpspreadsheet 5.13.0 requires ext-gd * -> it is missing from your system. Install or enable PHP's gd extension.
```

or the same line naming another extension that library requires, such as `ext-zip`.

**Cause:** the add-ons this one requires bring in a spreadsheet library that needs those three PHP extensions, and the PHP that runs Composer does not have one of them enabled. The PHP that ships on a Windows machine often lacks `gd` and `zip`.

**Fix:** enable the extension named in the message in the `php.ini` that `php --ini` reports (on Windows, uncomment `extension=gd` or `extension=zip`), then run the command again.

## Fixed

Problems fixed in a release stay here, with the release that fixed them, instead of being deleted.

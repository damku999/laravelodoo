# Laravel Odoo

Read and write Odoo ERP records from Laravel or plain PHP, with the JSON-2 API of Odoo 19 and later, or XML-RPC.

[![Version](https://img.shields.io/packagist/v/adapt-it/laravelodoo.svg?style=flat-square)](https://packagist.org/packages/adapt-it/laravelodoo)
[![Downloads](https://img.shields.io/packagist/dt/adapt-it/laravelodoo.svg?style=flat-square)](https://packagist.org/packages/adapt-it/laravelodoo)
[![Stars](https://img.shields.io/github/stars/damku999/laravelodoo?style=flat-square&label=stars)](https://github.com/damku999/laravelodoo)
![Laravel](https://img.shields.io/badge/Laravel-6%20to%2013-ff2d20?style=flat-square)
![PHP](https://img.shields.io/badge/PHP-%5E5.6%7C%5E7.0%7C%5E8.0-777bb4?style=flat-square)

**[Open the interactive guide](https://damku999.github.io/laravelodoo/)** to pick your Laravel version and copy the matching steps.

## Why this package

The original stops at Laravel 8 and PHP 7. We connect newer Laravel projects to Odoo, so we updated it and added things its users had asked for.

| | Edujugon/laradoo | This package |
|---|---|---|
| Laravel versions | Up to 8 | 6 to 13 tested |
| PHP 8 | No | Yes |
| Odoo JSON-2 API with API keys | No | Yes, for Odoo 19 and later |
| Large tables | Page through them by hand | `chunk()` |
| Create many records | One call each | `createMany()` |
| Sort records | No | `orderBy()` |
| Read one record | Search first, then take it from the list | `find()` and `first()` |
| Several Odoo servers | Set the details by hand each time | Named `connections` in the config |
| Translated values | Pass the context by hand in `call()` | `context()` |
| `php artisan config:cache` | `env()` values in the config become empty | Works |

For Laravel 5 projects on PHP 7 or older, the original is the tested choice.

## Versions

| Laravel | PHP that Laravel supports | This package |
|---|---|---|
| 13 | 8.3 to 8.5 | Tested on PHP 8.5 |
| 12 | 8.2 to 8.5 | Tested on PHP 8.4 |
| 11 | 8.2 to 8.4 | Tested on PHP 8.2 |
| 10 | 8.1 to 8.3 | Tested on PHP 8.1 |
| 9 | 8.0 to 8.2 | Tested on PHP 8.0 |
| 8 | 7.3 to 8.1 | Tested on PHP 7.4 |
| 7 | 7.2 to 8.0 | Tested on PHP 7.4 |
| 6 | 7.2 to 8.0 | Tested on PHP 7.4 |

Package PHP requirement: `^5.6|^7.0|^8.0`. Tests run against a small fake Odoo server, not a real one. Its JSON-2 rules follow the Odoo 19 source code. Laravel 5.1 to 5.8 is allowed but not tested.

## Setup

### 1. Install

PHP 8 no longer ships the `xmlrpc` extension, so a PHP replacement is installed with the package.

```bash
composer require adapt-it/laravelodoo
```

### 2. Register the provider (only if package discovery is off) (Laravel 11 to 13)

```php
// bootstrap/providers.php
return [
    App\Providers\AppServiceProvider::class,
    AdaptIT\LaravelOdoo\Providers\OdooServiceProvider::class,
];
```

### 3. Register the provider (only if package discovery is off) (Laravel 6 to 10)

```php
// config/app.php
'providers' => [
    // ...
    AdaptIT\LaravelOdoo\Providers\OdooServiceProvider::class,
],
```

### 4. Publish the config

```bash
php artisan vendor:publish --provider="AdaptIT\LaravelOdoo\Providers\OdooServiceProvider" --tag="config"
```

### 5. Odoo 19 and later: set an API key

In Odoo, open Preferences, Account Security, New API Key. A key lasts three months at most, so plan to replace it. With a key set, the package uses the JSON-2 API and needs no username or password. On odoo.com, the API needs the Custom plan.

```env
ODOO_HOST=https://my-company.odoo.com
ODOO_DB=my-company
ODOO_API_KEY=your-key
```

### 6. Odoo 18 and older: set a username and password

This uses XML-RPC. Use `xmlrpc` as the suffix for Odoo 7 and older. If you published the config before version 1.2, publish it again to read these variables.

```env
ODOO_HOST=https://odoo.example.com
ODOO_DB=my-db
ODOO_USERNAME=me@example.com
ODOO_PASSWORD=your-password
ODOO_API_SUFFIX=xmlrpc/2
```

## Usage

<details>
<summary><strong>Use it without Laravel</strong></summary>

Works in any PHP project with Composer. All methods on this page are the same.

```php
require 'vendor/autoload.php';

$odoo = new \AdaptIT\LaravelOdoo\Odoo([
    'host'    => 'https://my-company.odoo.com',
    'db'      => 'my-company',
    'api-key' => getenv('ODOO_API_KEY'),
]);

foreach ($odoo->fields('name', 'email')->limit(10)->get('res.partner') as $partner) {
    echo $partner['name'], PHP_EOL;
}
```

</details>

<details>
<summary><strong>Sync a large table</strong></summary>

Reads the records in groups, ordered by id. Return `false` to stop.

```php
$odoo->where('is_company', true)->fields('name', 'email')
    ->chunk('res.partner', 500, function ($partners) {
        foreach ($partners as $partner) {
            Customer::updateOrCreate(['odoo_id' => $partner['id']], ['name' => $partner['name']]);
        }
    });
```

</details>

<details>
<summary><strong>Create an order and confirm it</strong></summary>

`[0, 0, [...]]` is how Odoo adds a line to a new record. Each call is saved on its own, so a failed confirmation leaves a draft order.

```php
$orderId = $odoo->create('sale.order', [
    'partner_id' => 5,
    'order_line' => [[0, 0, ['product_id' => 12, 'product_uom_qty' => 2]]],
]);

$odoo->call('sale.order', 'action_confirm', [[$orderId]]);
```

</details>

<details>
<summary><strong>Handle errors</strong></summary>

The code is the HTTP status when you use an API key.

```php
use AdaptIT\LaravelOdoo\Exceptions\OdooException;

try {
    $ids = $odoo->createMany('res.partner', [['name' => 'Asha'], ['name' => 'Ravi']]);
} catch (OdooException $e) {
    report($e);   // for example: Invalid apikey (401)
}
```

</details>

<details>
<summary><strong>Sort, and read one record</strong></summary>

```php
$odoo->orderBy('name')->orderBy('id', 'desc')->limit(10)->get('res.partner');

$odoo->find('res.partner', 5);                       // one record or null
$odoo->where('email', 'a@example.com')->first('res.partner');
```

</details>

<details>
<summary><strong>Use several Odoo servers</strong></summary>

Values you leave out come from the main settings.

```php
// config/laravelodoo.php
'connections' => [
    'shop' => ['host' => env('SHOP_ODOO_HOST'), 'db' => env('SHOP_ODOO_DB')],
],

// In your code
$shop = app(\AdaptIT\LaravelOdoo\Odoo::class)->connection('shop');
$shop->count('sale.order');
```

</details>

<details>
<summary><strong>Read translated values</strong></summary>

The language must be installed in Odoo.

```php
$odoo->context(['lang' => 'fr_FR'])->fields('name')->get('product.template');
```

</details>

<details>
<summary><strong>Connect</strong></summary>

```php
$odoo = (new \AdaptIT\LaravelOdoo\Odoo())->connect();

$odoo->version();   // works without connecting
$odoo->getUid();
$odoo->can('read', 'res.partner');   // read, write, create, unlink
```

</details>

<details>
<summary><strong>Connect with other details</strong></summary>

```php
$odoo = (new \AdaptIT\LaravelOdoo\Odoo())
    ->host('https://my-host.com')
    ->db('my-db')
    ->username('my-user-name')
    ->password('my-password')
    ->connect();
```

</details>

<details>
<summary><strong>Find records</strong></summary>

```php
$ids = $odoo->where('is_company', '=', true)->limit(3)->search('res.partner');

$partners = $odoo->where('is_company', '=', true)
    ->limit(3)
    ->fields('name')
    ->get('res.partner');

$structure = $odoo->fieldsOf('res.partner');
```

</details>

<details>
<summary><strong>Create, update and delete</strong></summary>

Call `where` before `update` and `delete`. Both return `true` unless there is an error.

```php
$id = $odoo->create('res.partner', ['name' => 'John Odoo']);

$odoo->where('name', 'John Odoo')->update('res.partner', ['email' => 'john@example.com']);

$odoo->where('name', 'John Odoo')->delete('res.partner');
$odoo->deleteById('res.partner', $ids);
```

</details>

<details>
<summary><strong>Call any Odoo method</strong></summary>

With an API key, methods outside the common ones need names for their arguments. Pass them in the last array. Your Odoo lists every model and method at `/doc`.

```php
$odoo->call('res.partner', 'search', [
    [['is_company', '=', true]],
], [
    'offset' => 1,
    'limit'  => 5,
]);
```

</details>

## Good to know

- Odoo plans to remove XML-RPC in Odoo 22 (autumn 2028), and on Odoo Online in version 21.1 (winter 2027). Moving is a matter of setting `ODOO_API_KEY`: your code stays the same.
- With XML-RPC, `can()` uses a method that Odoo 20 no longer has. Use an API key there.

## Credits

Based on [Laradoo](https://github.com/Edujugon/laradoo) by Eduardo Marcos (MIT). Most of the code is theirs. It includes the [Ripcord](https://github.com/poef/ripcord) XML-RPC library by Auke van Slooten, Muze, whose files are marked GPL-3.0. Check that this licence suits your project before you ship it.

## About WebMonks Technologies

<a href="https://webmonks.in"><img src="docs/webmonks-technologies.png" alt="WebMonks Technologies" height="48"></a>

[WebMonks Technologies](https://webmonks.in) has built web apps, mobile apps and SaaS products since 2015, from Ahmedabad, India. Need help with a Laravel project? [Get in touch](https://webmonks.in) or email [info@webmonks.in](mailto:info@webmonks.in).

Our other Laravel packages: [Laravel Log Viewer](https://github.com/damku999/LaraLogViewer), [Exception Email](https://github.com/damku999/excptionemail), [Exception Notifier](https://github.com/damku999/exception-notifier), [Webmonks Support](https://github.com/damku999/support), [Laravel 2FA](https://github.com/webmonks-technologies/laravel-2fa), [Laravel API Modules](https://github.com/damku999/laravel-api-modules), [India Toolkit](https://github.com/webmonks-technologies/india-toolkit), [Laravel Document Numbers](https://github.com/webmonks-technologies/laravel-document-numbers), [Laravel Activity Log](https://github.com/webmonks-technologies/laravel-activitylog), [Laravel Encrypted API Logs](https://github.com/webmonks-technologies/laravel-encrypted-api-logs).

## License

MIT. See [LICENSE.txt](LICENSE.txt).

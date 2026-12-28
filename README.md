<img alt="PHPStan extension for Yii2" src="https://github.com/user-attachments/assets/efbfc659-10fe-4d00-9056-b38e170931e5" />

# PHPStan extension for Yii2

[![PHP](https://img.shields.io/badge/%3E%3D7.4-7A86B8.svg?style=for-the-badge&logo=php&logoColor=white&label=PHP)](https://www.php.net/releases/7_4_0.php)
[![Yii2](https://img.shields.io/badge/%3E%3D2.0.53-247BA0.svg?style=for-the-badge&logo=yii&logoColor=white&label=Yii)](https://github.com/yiisoft/yii2/releases/tag/2.0.53)
[![PHPStan](https://img.shields.io/badge/%3E%3D2.4.0-247BA0.svg?style=for-the-badge&label=PHPStan)](https://github.com/phpstan/phpstan/releases/tag/2.4.0)
[![Total Downloads](https://img.shields.io/packagist/dt/mspirkov/yii2-phpstan.svg?style=for-the-badge&logo=composer&logoColor=white&label=Downloads)](https://packagist.org/packages/mspirkov/yii2-phpstan)
[![Tests](https://img.shields.io/github/actions/workflow/status/mspirkov/yii2-phpstan/tests.yml?branch=main&style=for-the-badge&logo=github&label=Tests)](https://github.com/mspirkov/yii2-phpstan/actions/workflows/tests.yml)
[![Coverage](https://img.shields.io/codecov/c/github/mspirkov/yii2-phpstan.svg?branch=main&style=for-the-badge&logo=codecov&logoColor=white&label=Coverage)](https://codecov.io/github/mspirkov/yii2-phpstan)
[![PHPStan Level Max](https://img.shields.io/badge/Max-7A86B8.svg?style=for-the-badge&label=PHPStan%20Level)](https://github.com/mspirkov/yii2-phpstan/blob/main/phpstan.dist.neon)

[PHPStan](https://phpstan.org) extension for [Yii2](https://github.com/yiisoft/yii2) with type inference and framework-specific rules. It resolves the types of `Yii::$app` components, the DI container and behaviors from your application configs and code, and finds mistakes in model rules, widget options, ActiveRecord queries and views.

## Support

If you like this project, give it a ⭐ on [GitHub](https://github.com/mspirkov/yii2-phpstan) — it helps others
discover it.

## Installation

> [!IMPORTANT]
>
> The newer your [PHP](https://www.php.net), [Yii2](https://www.yiiframework.com) and [PHPStan](https://phpstan.org), the more accurate the analysis.

```bash
php composer.phar require --dev mspirkov/yii2-phpstan
```

With [`phpstan/extension-installer`](https://github.com/phpstan/extension-installer), the package is enabled automatically. Otherwise, include it in `phpstan.neon`:

```neon
includes:
    - vendor/mspirkov/yii2-phpstan/extension.neon
```

### Upgrading

See [UPGRADE.md](UPGRADE.md) to upgrade between versions or from `mspirkov/yii2-phpstan-rules`, the package's former name.

## Supported extensions

The classes of [yiisoft/yii2-mongodb](https://github.com/yiisoft/yii2-mongodb) and [yiisoft/yii2-redis](https://github.com/yiisoft/yii2-redis) are treated like those of `yii\db`, except by `activeQueryWithValidation` and the [`ActiveQuery` return types](#activequery-return-types), which skip them. `behaviorAttributesValidation` also checks `DateTimeBehavior` from [mspirkov/yii2-db](https://github.com/mspirkov/yii2-db).

## Configuration

All parameters go under `parameters.mspirkovYii2`. Relative paths are resolved from the directory PHPStan runs in.

### Enabling rules

All rules are on by default. `enableAllRules` switches all of them, `enableValidationRules` the [validation rules](#validation-rules) (it defaults to `enableAllRules`), and `enabled` a single rule:

```neon
parameters:
    mspirkovYii2:
        # Only the validation rules
        enableAllRules: false
        enableValidationRules: true

        # Except one
        modelScenariosValidation:
            enabled: false
```

### Application configs

The [type extensions](#type-extensions) read types from these configs. The `files` of an entry are merged with `ArrayHelper::merge()` in order and apply to the code in its `paths` (directories, files or `glob()` patterns like `modules/*/controllers`, the most specific one wins). The files are executed during analysis, so load what they rely on (`Yii.php`, aliases, `YII_ENV`, ...) through `bootstrapFiles`. For [yii2-app-advanced](https://github.com/yiisoft/yii2-app-advanced):

```neon
parameters:
    mspirkovYii2:
        applicationConfigs:
            -
                paths:
                    - backend
                files:
                    - common/config/main.php
                    - common/config/main-local.php
                    - backend/config/main.php
                    - backend/config/main-local.php
            -
                paths:
                    - common
                files:
                    - common/config/main.php
                    - common/config/main-local.php
            -
                paths:
                    - console
                files:
                    - common/config/main.php
                    - common/config/main-local.php
                    - console/config/main.php
                    - console/config/main-local.php
            -
                paths:
                    - frontend
                files:
                    - common/config/main.php
                    - common/config/main-local.php
                    - frontend/config/main.php
                    - frontend/config/main-local.php
```

### Application params

`dynamicApplicationParams` adds the `params` keys that the code sets at runtime to those of every config. `type` is a PHPDoc type, and `optional: true` marks a key that may be missing:

```neon
parameters:
    mspirkovYii2:
        dynamicApplicationParams:
            -
                key: tenantId
                type: int
            -
                key: featureFlags
                type: 'array<string, bool>'
                optional: true
```

### `Yii::$app` types

`yiiAppTypes` sets the type of `Yii::$app` for the code in the `paths` of an entry, matched as in `applicationConfigs`. `type` is a PHPDoc type, the one Yii declares when omitted, and `nullable: false` removes `null` from it. For [yii2-app-advanced](https://github.com/yiisoft/yii2-app-advanced):

```neon
parameters:
    mspirkovYii2:
        yiiAppTypes:
            -
                paths:
                    - backend
                    - frontend
                type: yii\web\Application<common\models\User>
                nullable: false
            -
                paths:
                    - common
                type: yii\console\Application|yii\web\Application<common\models\User>
                nullable: false
            -
                paths:
                    - console
                type: yii\console\Application
                nullable: false
```

### Aliases

Paths of `@alias/...` in view names and asset bundles, the longest matching alias wins as in `Yii::getAlias()`. An alias set as a list takes the `value` for the code in its `paths`, matched as in `applicationConfigs`. For [yii2-app-advanced](https://github.com/yiisoft/yii2-app-advanced):

```neon
parameters:
    mspirkovYii2:
        aliases:
            '@common': common
            '@backend': backend
            '@frontend': frontend
            '@console': console
            '@webroot':
                -
                    paths:
                        - backend
                    value: backend/web
                -
                    paths:
                        - frontend
                    value: frontend/web
```

### Views

How the view existence rules resolve view names along with [aliases](#aliases). `//...` names go through `@app/views`:

```neon
parameters:
    mspirkovYii2:
        # Tried in order for names without an extension, `php` by default
        viewExtensions:
            - php
            - twig

        # Views directory for the controllers in a namespace, the most specific one wins.
        # `SiteController` reads `resources/frontend/views/site/*`
        viewPaths:
            'App\Frontend\Controllers': resources/frontend/views
```

### Rule options

```neon
parameters:
    mspirkovYii2:
        # Classes skipped by the rules that check config arrays against a class, e.g. when its
        # constructor consumes some keys itself. Without `attributes`, the whole class is skipped
        skippedConfigClasses:
            -
                class: app\payment\PaymentGateway
                attributes:
                    - retryPolicy
            -
                class: app\sdk\ThirdPartySdkClient

        # Models whose attributeHints() keys aren't checked for existence, e.g. a base model with hints
        # for its subclasses' attributes. Without `attributes`, the whole class is skipped
        modelAttributeHintsValidation:
            skippedClasses:
                -
                    class: app\models\BaseRecord
                    attributes:
                        - created_at
                        - updated_at
                -
                    class: app\models\BaseForm

        # The same for attributeLabels()
        modelAttributeLabelsValidation:
            skippedClasses:
                -
                    class: app\models\BaseRecord

        # Project validator aliases for modelRulesValidation
        modelRulesValidation:
            customValidators:
                slug: app\validators\SlugValidator

        # Limits for the complexity rules (the defaults)
        actionComplexity:
            ifCount: 3
            foreachCount: 0
            forCount: 0
            whileCount: 0
            doWhileCount: 0
            switchCount: 0
            matchCount: 0
            ternaryCount: 1
            tryCatchCount: 1

        # Components treated as the database by the DB access rules (the default)
        yiiAppDbProperties:
            - db

        # Yii::$app properties allowed by noForbiddenYiiAppProperties (the defaults)
        noForbiddenYiiAppProperties:
            allowedProperties:
                - id
                - name
                - charset
                - language
                - timeZone
```

## Backward compatibility

The package follows [Semantic Versioning](https://semver.org). What its public API is, and what patch, minor and major releases may change, is described in [BC_PROMISE.md](BC_PROMISE.md). The errors PHPStan reports aren't part of that API: after an update, it may report errors it didn't report before, so review them as after a PHPStan update.

## Type extensions

The type extensions resolve types that Yii only knows at runtime. Those that read the application config are set up in [Application configs](#application-configs), [Application params](#application-params) and [`Yii::$app` types](#yiiapp-types), and apply to any `yii\base\Application` expression, not only `Yii::$app`.

### `Container::get()` return type

Resolves a string ID from `container.definitions` or `container.singletons` to the class its definition names. An ID that is a class or an interface keeps that type.

```php
'container' => [
    'definitions' => [
        MailerInterface::class => SmtpMailer::class,
        'mailer' => MailerInterface::class,
        'mailer.smtp' => ['class' => SmtpMailer::class],
        'clock' => static fn() => new SystemClock(),
    ],
],

Yii::$container->get(MailerInterface::class); // MailerInterface, as Yii declares it
Yii::$container->get('mailer');               // MailerInterface instead of object
Yii::$container->get('mailer.smtp');          // SmtpMailer instead of object
Yii::$container->get('clock');                // SystemClock, inferred from the closure
```

### `Yii::$app` type

Gives `Yii::$app` the type set in [`yiiAppTypes`](#yiiapp-types), e.g. a custom application class or the identity class of the `user` component. With the [yii2-app-advanced](https://github.com/yiisoft/yii2-app-advanced) example from there:

```php
// backend, frontend
Yii::$app;                 // yii\web\Application<common\models\User> instead of yii\console\Application|yii\web\Application|null
Yii::$app->user->identity; // common\models\User|null instead of yii\web\IdentityInterface|null
Yii::$app?->id;            // ✗ Using nullsafe property access on non-nullable type

// console
Yii::$app;                 // yii\console\Application

// outside yiiAppTypes
Yii::$app;                 // yii\console\Application|yii\web\Application|null, as Yii declares it
```

### `Yii::$app` components

Resolves `Yii::$app->payments`, `Yii::$app->get('payments')` and getters whose body is `return $this->get('payments');`, like `Yii::$app->getMailer()`, to the class set in `components`, and the identity of the `user` component to its `identityClass`.

```php
'components' => [
    'mailer' => ['class' => SymfonyMailer::class],
    'payments' => ['class' => StripeGateway::class],
    'user' => ['identityClass' => User::class],
],

Yii::$app->mailer;                 // SymfonyMailer instead of MailerInterface
Yii::$app->getMailer();            // SymfonyMailer instead of MailerInterface
Yii::$app->payments;               // StripeGateway instead of an undefined property
Yii::$app->get('payments');        // StripeGateway instead of object
Yii::$app->get('payments', false); // StripeGateway|null instead of object|null
Yii::$app->user->identity;         // User|null instead of IdentityInterface|null
Yii::$app->getUser()->identity;    // User|null instead of IdentityInterface|null
```

### `Yii::$app` modules

Resolves `Yii::$app->getModule()` to the class set in `modules`, and a nested module to the class set in the `modules` of its parent.

```php
'modules' => [
    'admin' => [
        'class' => AdminModule::class,
        'modules' => [
            'content' => ['class' => ContentModule::class],
        ],
    ],
],

Yii::$app->getModule('admin');         // AdminModule instead of Module|null
Yii::$app->getModule('admin', false);  // AdminModule|null instead of Module|null
Yii::$app->getModule('admin/content'); // ContentModule instead of Module|null
```

### `Yii::$app->params`

Resolves to an array shape of `params`, with the values generalized to types and the keys set at runtime added from [`dynamicApplicationParams`](#application-params).

```php
'params' => [
    'adminEmail' => 'admin@example.com',
    'pageSize' => 20,
],

Yii::$app->params;             // array{adminEmail: string, pageSize: int}
Yii::$app->params['pageSzie']; // ✗ Offset 'pageSzie' does not exist
```

### `ActiveQuery` return types

Integers resolve to the type in which the connection returns them, from the driver in `dsn`, `attributes` and `emulatePrepare` of its component and the PHP version. The connection is the one passed to the method or returned by `getDb()` of the model.

The result of `emulateExecution()` is left out for a chain of Yii's own methods on `find()` that doesn't call it.

The examples below use these connections and models:

```php
'components' => [
    'db' => [
        'class' => Connection::class,
        'dsn' => 'pgsql:host=localhost;dbname=app',
    ],
    'stats' => [
        'class' => Connection::class,
        'dsn' => 'mysql:host=localhost;dbname=stats',
        'attributes' => [PDO::ATTR_STRINGIFY_FETCHES => true],
    ],
],

/**
 * @property int $id
 * @property string $title
 * @property int $views
 * @property string $rating a decimal column
 * @property-read Author|null $author
 */
class Post extends ActiveRecord
{
    public function getAuthor(): ActiveQuery
    {
        return $this->hasOne(Author::class, ['id' => 'author_id']);
    }
}

/**
 * @property int $id
 * @property string $name
 */
class Author extends ActiveRecord { /* ... */ }
```

#### `asArray()`

`one()`, `all()`, `each()` and `batch()` resolve to the array shape of a row when `asArray()` is in the same chain of calls on `find()`. The keys come from `select()` or, without it, from the `@property` tags of the model's columns, and from the relations in `with()`, `joinWith()` and `innerJoinWith()`. The rows of a relation resolve when its getter only returns `hasOne()` or `hasMany()`.

```php
Post::find()->select(['id', 'name' => 'title'])->asArray()->one(); // array{id: int, name: string}|null instead of array<string, mixed>|null
Post::find()->select('id')->asArray()->all(Yii::$app->stats);      // array<array{id: numeric-string}>
Post::find()->select(['total' => 'COUNT(*)'])->asArray()->one();   // array{total: int<0, max>}|null, see SQL functions
Post::find()->asArray()->one();                                    // array{id: int, title: string, views: int, rating: string}|null
Post::find()->select('id')->with('author')->asArray()->one();      // array{id: int, author: array{id: int, name: string}|null}|null

// Sub-relations like 'author.city' resolve inside their relation, and one with a callback is mixed
Post::find()->select('id')->with(['author' => fn(ActiveQuery $query) => $query->select('id')])->asArray()->one(); // array{id: int, author: mixed}|null
```

#### `count()`

```php
Post::find()->count();                      // int<0, max> instead of int|string|null
Post::find()->count('*', Yii::$app->stats); // numeric-string
Post::find()->count('*', $db);              // int<0, max>|numeric-string for an unknown connection
$query->count('*', Yii::$app->stats);       // 0|numeric-string, where 0 comes from emulateExecution()
```

#### `min()` and `max()`

Resolve to the `@property` type of the attribute or the type of an [SQL function](#sql-functions), with `null` for no rows.

```php
Post::find()->max('id');                   // int|null instead of mixed
Post::find()->min('title');                // string|null
Post::find()->max('id', Yii::$app->stats); // numeric-string|null
Post::find()->max('LENGTH(title)');        // int<0, max>|null
Post::find()->max('views * 2');            // mixed, not an attribute or a function
```

#### `scalar()`

Resolves to the `@property` type of the attribute or the type of the [SQL function](#sql-functions) that `select()` in the same chain of calls names first.

```php
Post::find()->select('title')->scalar();              // string|false instead of int|string|false|null
Post::find()->select('id')->scalar();                 // int|false
Post::find()->select('id')->scalar(Yii::$app->stats); // numeric-string|false
$query->select('id')->scalar();                       // int|false|null, where null comes from emulateExecution()
Post::find()->select('MAX(id)')->scalar();            // int|false|null
Post::find()->select('views * 2')->scalar();          // int|string|false|null, not an attribute or a function
```

#### `sum()` and `average()`

Resolve by the `@property` type of the attribute or the type of an [SQL function](#sql-functions) to the types in which the drivers return the result, with `null` for no rows.

```php
Post::find()->sum('views');                   // int|numeric-string|null instead of mixed, numeric-string|null for MySQL
Post::find()->average('views');               // numeric-string|null
Post::find()->sum('views', Yii::$app->stats); // numeric-string|null
Post::find()->average('rating');              // float|string|null, also for a float attribute
Post::find()->sum('LENGTH(title)');           // int|numeric-string|null
Post::find()->sum('views * 2');               // mixed, not an attribute or a function
```

#### SQL functions

Common aggregate, string, date, rounding and `COALESCE()`-like functions resolve in `select()` for `asArray()` and `scalar()`, and in the argument of `min()`, `max()`, `sum()` and `average()`. Their arguments may be attributes, literals and other calls.

```php
Post::find()->select(['x' => 'MAX(id)'])->asArray()->one();                    // array{x: int|null}|null, where null comes from no rows
Post::find()->select(['x' => 'MAX(id)'])->groupBy('title')->asArray()->one();  // array{x: int}|null
Post::find()->select(['x' => 'COALESCE(SUM(views), 0)'])->asArray()->one();    // array{x: int|numeric-string}|null
Post::find()->select(['x' => 'UPPER(title)'])->asArray()->one();               // array{x: string}|null
Post::find()->select(['x' => 'ROUND(AVG(views), 2)'])->asArray()->one();       // array{x: numeric-string|null}|null
Post::find()->select(['x' => 'SUM(COALESCE(rating, 0))'])->asArray()->one();   // array{x: float|string|null}|null
Post::find()->select(['x' => 'SIGN(views)'])->asArray()->one();                // array{x: mixed}|null, not supported
```

### `ActiveRecord::attributes()` return type

Resolves the attribute names from the `@property` tags of the model's columns or, when the model overrides `attributes()`, e.g. for Redis or MongoDB, from the array it returns.

```php
/**
 * @property int $id
 * @property string|null $title
 * @property-read Author $author
 */
class Post extends ActiveRecord { /* ... */ }

$post->attributes(); // non-empty-list<'id'|'title'> instead of array

class Session extends \yii\redis\ActiveRecord
{
    public function attributes(): array
    {
        return ['id', 'token'];
    }
}

$session->attributes(); // non-empty-list<'id'|'token'> instead of array
```

### `ActiveRecord::getAttribute()` return type

Resolves the attribute to the type in its `@property` tag, for any `yii\db\BaseActiveRecord` model.

```php
/**
 * @property int $id
 * @property string|null $title
 * @property-read Author $author
 */
class Post extends ActiveRecord { /* ... */ }

$post->getAttribute('id');     // int instead of mixed
$post->getAttribute('title');  // string|null instead of mixed
$post->getAttribute('author'); // mixed, since a relation isn't an attribute
```

### `ArrayHelper::getColumn()` return type

Resolves the column the way [`ArrayHelper::getValue()`](#arrayhelpergetvalue-return-type) resolves a value, and keeps the keys of the array or makes a list when `$keepKeys` is `false`.

```php
/** @var array<string, array{id: int, email?: string}> $rows */
ArrayHelper::getColumn($rows, 'id');           // array<string, int> instead of array
ArrayHelper::getColumn($rows, 'id', false);    // list<int> instead of array
ArrayHelper::getColumn($rows, 'email');        // array<string, string|null> instead of array

/** @var list<Post> $posts */
ArrayHelper::getColumn($posts, 'author.name'); // list<string|null> for a nullable `author` relation
```

### `ArrayHelper::getValue()` return type

Resolves the value at a key, a dotted path or a key path in arrays and object properties, with the default value for a key that may be missing.

```php
/** @var array{mail: array{host: string, port: int}} $config */
ArrayHelper::getValue($config, 'mail.port');            // int instead of mixed
ArrayHelper::getValue($config, ['mail', 'host']);       // string instead of mixed
ArrayHelper::getValue($config, 'mail.user', 'guest');   // 'guest' instead of mixed
ArrayHelper::getValue(Yii::$app->params, 'adminEmail'); // string, from the params of the config
ArrayHelper::getValue($post, 'author.name');            // string|null for a nullable `author` relation

/** @var yii\web\Application $app */
ArrayHelper::getValue($app, 'db');                      // the class of the db component in the config
```

### `ArrayHelper::index()` return type

Resolves the keys, the elements and the nested groups of the indexed array.

```php
/** @var list<array{id: int, type: string}> $rows */
ArrayHelper::index($rows, 'id');           // array<int, array{id: int, type: string}> instead of array
ArrayHelper::index($rows, null, 'type');   // array<string, non-empty-list<array{id: int, type: string}>> instead of array
ArrayHelper::index($rows, 'id', ['type']); // array<string, non-empty-array<int, array{id: int, type: string}>> instead of array

/** @var list<Post> $posts */
ArrayHelper::index($posts, 'id');          // array<int, Post> instead of array
```

### `ArrayHelper::isAssociative()` and `ArrayHelper::isIndexed()` return types

Resolve to `true` or `false` when the array type tells what keys the array has.

```php
/** @var array{id: int, name: string} $row */
ArrayHelper::isAssociative($row);     // true instead of bool
ArrayHelper::isIndexed($row);         // false instead of bool

/** @var list<int> $ids */
ArrayHelper::isAssociative($ids);     // false instead of bool
ArrayHelper::isIndexed($ids, true);   // true instead of bool
```

### `ArrayHelper::keyExists()`

Resolves to `true` or `false` when the array type tells whether the key exists, and narrows the array after the check, like `array_key_exists()`. A case-insensitive check, with `$caseSensitive` set to `false`, stays `bool` and doesn't narrow the array, since the key it finds may differ in case from the one passed.

```php
/** @var array{id: int, email?: string} $row */
ArrayHelper::keyExists('id', $row);      // true instead of bool
ArrayHelper::keyExists('name', $row);    // false instead of bool

if (ArrayHelper::keyExists('email', $row)) {
    $row['email'];                       // string instead of an offset that might not exist
}
```

### `ArrayHelper::map()` return type

Resolves the keys, the values and the groups of the map.

```php
/** @var list<array{id: int, name: string, type: string}> $rows */
ArrayHelper::map($rows, 'id', 'name');         // array<int, string> instead of array
ArrayHelper::map($rows, 'id', 'name', 'type'); // array<string, non-empty-array<int, string>> instead of array

/** @var list<Post> $posts */
ArrayHelper::map($posts, 'id', 'author.name'); // array<int, string|null> for a nullable `author` relation
```

### Attached behaviors

Makes the behaviors attached by `attachBehavior()` / `attachBehaviors()` available on the component, through their methods and properties and through `getBehavior()`, until `detachBehavior()` / `detachBehaviors()`.

```php
$post->attachBehavior('timestamp', TimestampBehavior::class);
$post->touch('updated_at');      // TimestampBehavior::touch() instead of an undefined method
$post->createdAtAttribute;       // string instead of an undefined property
$post->getBehavior('timestamp'); // TimestampBehavior instead of Behavior|null

$post->detachBehavior('timestamp');
$post->touch('updated_at');      // ✗ Call to an undefined method
```

### `Component::getBehavior()` return type

Resolves a behavior name to the class that `behaviors()` declares for it, including the behaviors it takes from `parent::behaviors()`, or `null`, since the behavior can be detached. An array shape in the `@return` tag of `behaviors()` is used instead of its body.

```php
class Post extends ActiveRecord
{
    public function behaviors(): array
    {
        return ArrayHelper::merge(parent::behaviors(), [
            'timestamp' => TimestampBehavior::class,
            'sluggable' => [
                'class' => SluggableBehavior::class,
                'attribute' => 'title',
                'ensureUnique' => true,
            ],
        ]);
    }

    public function publish(): void
    {
        $this->getBehavior('timestamp'); // TimestampBehavior<static(Post)>|null instead of Behavior<static(Post)>|null
    }
}

$post->getBehavior('sluggable');  // SluggableBehavior<Post>|null instead of Behavior<Post>|null
$post->getBehavior('softDelete'); // Behavior<Post>|null, as Yii declares it, since behaviors() doesn't declare it
```

### Environment constants

Types `YII_DEBUG`, `YII_ENV_DEV`, `YII_ENV_PROD` and `YII_ENV_TEST` as `bool` and `YII_ENV` as `string` instead of the values defined in `bootstrapFiles`, so code for other environments isn't reported as always true or false.

```php
// bootstrapFiles: define('YII_ENV', 'prod');
YII_ENV;     // string instead of 'prod'
YII_ENV_DEV; // bool instead of false, so `if (YII_ENV_DEV)` isn't always false
```

## Rules at a glance

### Validation rules

Check the config arrays and names (attributes, relations, actions, views, asset files) that Yii2 only resolves at runtime, and the redirects of web controllers.

| Rule                                                                             | Catches                                                                                                                                |
| -------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| [`activeFormFieldValidation`](#active-form-field-validation)                     | Missing, read-only and write-only attributes in `ActiveForm::field()`                                                                  |
| [`activeQueryWithValidation`](#activequery-with-validation)                      | Unknown relations in `with()` / `joinWith()` / `innerJoinWith()`                                                                       |
| [`activeRecordConditionValidation`](#active-record-condition-validation)         | Unknown attributes and mistyped values in `findOne()` / `findAll()` / `deleteAll()` / `updateAll()` / `updateAllCounters()` conditions |
| [`activeRecordRelationValidation`](#active-record-relations-validation)          | Unknown attributes in `hasOne()` / `hasMany()` links                                                                                   |
| [`activeRecordUpdateValuesValidation`](#active-record-update-values-validation)  | Unknown attributes and mistyped values in `updateAll()` / `updateAllCounters()` values                                                 |
| [`assetFileExistenceValidation`](#asset-file-existence-validation)               | Missing local files in `css` / `js` of asset bundles                                                                                   |
| [`baseObjectInstantiationValidation`](#baseobject-instantiation-validation)      | Unknown and mistyped options in the `$config` of `new` on a `BaseObject`                                                               |
| [`behaviorAttributesValidation`](#behavior-attributes-validation)                | Unknown attributes in the options of `TimestampBehavior`, `SluggableBehavior` and other attribute behaviors                            |
| [`componentBehaviorsValidation`](#component-behaviors-validation)                | Non-behavior classes and unknown or mistyped options in `behaviors()`                                                                  |
| [`controllerActionsValidation`](#controller-actions-validation)                  | Non-action classes and unknown or mistyped options in `actions()`                                                                      |
| [`controllerBehaviorActionsValidation`](#controller-behavior-actions-validation) | Unknown actions in the filters of controller `behaviors()`                                                                             |
| [`controllerViewExistenceValidation`](#controller-view-existence-validation)     | Missing views in controller `render()` / `renderPartial()` / `renderAjax()`                                                            |
| [`htmlActiveAttributeValidation`](#html-active-attribute-validation)             | Unknown attributes in `Html::active*()`                                                                                                |
| [`modelAttributeHintsValidation`](#model-attribute-hints-validation)             | Unknown and empty attributes in `attributeHints()`                                                                                     |
| [`modelAttributeLabelsValidation`](#model-attribute-labels-validation)           | Unknown and empty attributes in `attributeLabels()`                                                                                    |
| [`modelRulesValidation`](#model-validation-rules-validation)                     | Unknown validators, options and attributes, missing required options and invalid regexes in `rules()`                                  |
| [`modelScenariosValidation`](#model-scenarios-validation)                        | Empty names, non-array attribute lists and unknown attributes in `scenarios()`                                                         |
| [`nestedViewExistenceValidation`](#nested-view-existence-validation)             | Missing views in `$this->render()` in views                                                                                            |
| [`queryConditionValidation`](#query-condition-validation)                        | Wrong operand counts in `where()` / `andWhere()` / `orWhere()` operator conditions                                                     |
| [`redirectUsageValidation`](#redirect-usage-validation)                          | Code that still runs after `redirect()` / `goHome()` / `goBack()` / `refresh()` in actions and `beforeAction()`                        |
| [`uploadedFileInstanceValidation`](#uploadedfile-instance-validation)            | Unknown attributes in `UploadedFile::getInstance()` / `getInstances()`                                                                 |
| [`viewRenderExistenceValidation`](#viewrender-existence-validation)              | Missing views in `View::render()` outside views                                                                                        |
| [`widgetPropertiesValidation`](#widget-properties-validation)                    | Unknown and mistyped options in `Widget::begin()` / `Widget::widget()`                                                                 |
| [`widgetViewExistenceValidation`](#widget-view-existence-validation)             | Missing views in widget `render()`                                                                                                     |
| [`yiiCreateObjectValidation`](#yiicreateobject-validation)                       | Missing `class` and unknown or mistyped options in `Yii::createObject()`                                                               |

### Code quality rules

Keep business logic and database access out of controllers and views, and catch superglobals, dynamic SQL, `Yii::$app` used as a service locator, and redundant calls. These rules come from my personal experience with Yii2 and aim at maintainability rather than a universal coding standard.

| Rule                                                                   | Catches                                                           |
| ---------------------------------------------------------------------- | ----------------------------------------------------------------- |
| [`noComplexActionClasses`](#complexity-limits)                         | `Action` classes with too much branching and looping              |
| [`noComplexControllerActions`](#complexity-limits)                     | Controller actions with too much branching and looping            |
| [`noControllerActionCallsViaThis`](#no-calling-actions-via-this)       | `$this->actionFoo()` in controllers                               |
| [`noDbQueriesInActions`](#no-database-access-outside-repositories)     | Database access in `Action` classes                               |
| [`noDbQueriesInControllers`](#no-database-access-outside-repositories) | Database access in controllers                                    |
| [`noDbQueriesInViews`](#no-database-access-outside-repositories)       | Database access in views                                          |
| [`noDirectSuperglobals`](#no-raw-superglobals)                         | `$_GET`, `$_POST`, `$_SESSION` and other superglobals             |
| [`noDynamicQueryWhere`](#no-dynamic-sql-strings)                       | String-built conditions in `where()` / `andWhere()` / `orWhere()` |
| [`noForbiddenYiiAppProperties`](#no-forbidden-yiiapp-properties)       | Reads of `Yii::$app` components                                   |
| [`noRedundantExistenceCheck`](#no-redundant-existence-check)           | `one()` and `count()` checks where `exists()` suffices            |
| [`noRedundantHtmlEncode`](#no-redundant-htmlencode)                    | `Html::encode()` of a `numeric-string`                            |
| [`noYiiAppPropertyMutation`](#no-yiiapp-property-mutation)             | Writes to `Yii::$app` properties, including `setComponents()`     |

## Rule reference

### Validation rules

The attribute checks recognize PHPDoc `@property` tags and skip `yii\base\DynamicModel`, whose attributes are only defined at runtime.

#### Active Form field validation

Checks that the attribute in `ActiveForm::field()` is readable and writable: a property, a `@property` tag, or a getter and setter.

```php
/**
 * @property string $email
 * @property-read string $fullName
 */
final class ContactModel extends Model
{
    public $name;

    public function getPhone(): string { /* ... */ }

    public function setPhone(string $phone): void { /* ... */ }
}
```

```php
/** @var ContactModel $model */

$form = ActiveForm::begin();

echo $form->field($model, 'name');     // ✓ declared property
echo $form->field($model, 'email');    // ✓ declared via @property
echo $form->field($model, 'phone');    // ✓ has both getPhone() and setPhone()
echo $form->field($model, 'fullName'); // ✗ read-only — declared via @property-read, nothing to write the submitted value back to
echo $form->field($model, 'nickname'); // ✗ typo — "nickname" is not a property on ContactModel

ActiveForm::end();
```

#### `ActiveQuery` `with()` validation

Checks the relations in `with()`, `joinWith()` and `innerJoinWith()`, including aliases (`'orders o'`) and sub-relations (`'orders.items'`). A sub-relation is checked when the model of its parent relation is known from `@return ActiveQuery<T>` or `@property-read T`.

```php
/**
 * @property-read Address $address
 */
class Customer extends ActiveRecord
{
    /** @return ActiveQuery<Order> */
    public function getOrders()
    {
        return $this->hasMany(Order::class, ['customer_id' => 'id']);
    }

    public function getAddress()
    {
        return $this->hasOne(Address::class, ['id' => 'address_id']);
    }
}

class Order extends ActiveRecord
{
    /** @return ActiveQuery<Item> */
    public function getItems()
    {
        return $this->hasMany(Item::class, ['order_id' => 'id']);
    }
}

class Address extends ActiveRecord
{
    /** @return ActiveQuery<Country> */
    public function getCountry()
    {
        return $this->hasOne(Country::class, ['id' => 'country_id']);
    }
}

class Item extends ActiveRecord { /* ... */ }
class Country extends ActiveRecord  { /* ... */ }
```

```php
Customer::find()->with('orders')->all();           // ✓
Customer::find()->with('orders.items')->all();     // ✓ Order declares its own "items" relation
Customer::find()->with('address.country')->all();  // ✓ related model resolved via @property-read
Customer::find()->joinWith('orders o')->all();     // ✓ alias is stripped before the relation is checked
Customer::find()->with('oders')->all();             // ✗ typo — no such relation on Customer
Customer::find()->with('orders.oops')->all();       // ✗ typo — no such relation on Order
```

#### Active Record condition validation

Checks the attributes and value types in the array conditions of `findOne()`, `findAll()`, `deleteAll()`, `updateAll()` and `updateAllCounters()`. An `ExpressionInterface` value fits any attribute.

```php
/**
 * @property int $id
 * @property int $status
 * @property string $updated_at
 */
final class Customer extends ActiveRecord { /* ... */ }

Customer::findOne(1);                                         // ✓ primary key lookup, not a condition hash
Customer::findOne(['status' => 1]);                           // ✓
Customer::findOne(['status' => [1, 2]]);                      // ✓ IN (1, 2)
Customer::findOne(['updated_at' => new Expression('NOW()')]); // ✓ raw SQL, not type-checked
Customer::findOne(['statuss' => 1]);                          // ✗ typo — unknown attribute
Customer::findOne(['status' => '1']);                         // ✗ wrong type — int expected
Customer::deleteAll(['statuss' => 1]);                        // ✗ typo — unknown attribute
Customer::updateAll(['status' => 1], ['idd' => 5]);           // ✗ typo — unknown attribute in the condition
```

#### Active Record relations validation

Checks that the attributes in `hasOne()` and `hasMany()` links exist: the keys on the related model, the values on the current one.

```php
/**
 * @property int $id
 * @property int $customer_id
 * @property int $shipping_address_id
 */
final class Order extends ActiveRecord
{
    public function getShippingAddress(): ActiveQuery
    {
        // ✗ missing property "uuid" on Address
        return $this->hasOne(Address::class, ['uuid' => 'shipping_address_id']);
    }

    public function getItems(): ActiveQuery
    {
        // ✗ missing property "order_uuid" on Order
        return $this->hasMany(OrderItem::class, ['order_id' => 'order_uuid']);
    }

    public function getCustomer(): ActiveQuery
    {
        // ✓
        return $this->hasOne(Customer::class, ['id' => 'customer_id']);
    }
}

/**
 * @property int $id
 */
final class Customer extends ActiveRecord { /* ... */ }

/**
 * @property int $id
 */
final class Address extends ActiveRecord { /* ... */ }

/**
 * @property int $id
 * @property int $order_id
 */
final class OrderItem extends ActiveRecord { /* ... */ }
```

#### Active Record update values validation

Checks the attributes and value types in the values of `updateAll()` and `updateAllCounters()`. Unlike in a condition, an array value is a type mismatch, and an `ExpressionInterface` value fits any attribute.

```php
/**
 * @property int $id
 * @property int $status
 * @property int $age
 * @property string $updated_at
 */
final class Customer extends ActiveRecord { /* ... */ }

Customer::updateAll(['status' => 1], ['id' => 5]);              // ✓
Customer::updateAll(['updated_at' => new Expression('NOW()')]); // ✓ raw SQL, not type-checked
Customer::updateAll(['statuss' => 1]);                          // ✗ typo — unknown attribute
Customer::updateAll(['status' => 'active']);                    // ✗ wrong type — int expected
Customer::updateAllCounters(['age' => 1]);                      // ✓
Customer::updateAllCounters(['agee' => 1]);                     // ✗ typo — unknown attribute
```

#### Asset file existence validation

Checks that the local files in `css` and `js` of an asset bundle exist in its `sourcePath`, or in `basePath` without one, resolving [aliases](#aliases). URLs and paths from the web root are skipped.

```php
final class AppAsset extends AssetBundle
{
    public $basePath = '@webroot';
    public $baseUrl = '@web';

    public $css = [
        'css/site.css',                              // ✓ web/css/site.css exists
        'https://cdn.example.com/bootstrap.css',     // skipped — not a local file
        'css/sit.css',                               // ✗ web/css/sit.css does not exist
    ];

    public $js = [
        ['js/app.js', 'position' => View::POS_HEAD], // ✓ web/js/app.js exists
    ];
}

final class ChartAsset extends AssetBundle
{
    public $sourcePath = __DIR__ . '/dist';          // ✓ resolved from the class directory
    public $js = ['chart.js'];
}

final class ThemeAsset extends AssetBundle
{
    public $sourcePath = '@theme/dist';              // ✗ the "@theme" alias is not in `aliases`
    public $css = ['theme.css'];
}
```

#### `BaseObject` instantiation validation

Checks the options passed to `new` on a `yii\base\BaseObject` subclass against its writable properties and their types, when its last constructor parameter is `$config`.

```php
$countQuery = Article::find()->where(['status' => 1]);

new Pagination(['totalCount' => $countQuery->count()]);  // ✓
new Pagination(['totalCoutn' => 100]);                   // ✗ typo — unknown option "totalCoutn"
new Pagination(['defaultPageSize' => '20']);             // ✗ wrong type — int expected
```

#### Behavior attributes validation

Checks that the attributes in the options of `TimestampBehavior`, `BlameableBehavior`, `SluggableBehavior`, `AttributeTypecastBehavior` and `DateTimeBehavior` exist on the model.

```php
/**
 * @property string $title
 * @property string $slug
 * @property string $created_at
 */
final class Post extends ActiveRecord
{
    public function behaviors(): array
    {
        return [
            [
                'class' => TimestampBehavior::class,
                'createdAtAttribute' => 'created_at',   // ✓
                'updatedAtAttribute' => 'udpated_at',   // ✗ typo — unknown attribute
            ],
            [
                'class' => SluggableBehavior::class,
                'attribute' => 'titel',                 // ✗ typo — unknown attribute
                'slugAttribute' => 'slug',              // ✓
            ],
            [
                'class' => AttributeTypecastBehavior::class,
                'attributeTypes' => [
                    'created_at' => AttributeTypecastBehavior::TYPE_STRING, // ✓
                ],
            ],
        ];
    }
}
```

The `attributes` event map of any `AttributeBehavior` subclass is checked the same way:

```php
/**
 * @property string $created_at
 * @property string|null $updated_at
 */
final class Article extends ActiveRecord
{
    public function behaviors(): array
    {
        return [
            [
                'class' => TimestampBehavior::class,
                'attributes' => [
                    self::EVENT_BEFORE_INSERT => ['created_at', 'updated_at'], // ✓
                ],
            ],
            [
                'class' => BlameableBehavior::class,
                'attributes' => [
                    self::EVENT_BEFORE_INSERT => ['created_by', 'updated_by'], // ✗ neither attribute exists
                ],
            ],
            [
                'class' => SluggableBehavior::class,
                'attributes' => [
                    self::EVENT_BEFORE_VALIDATE => 'slug',     // ✗ unknown attribute
                ],
            ],
            [
                'class' => DateTimeBehavior::class,
                'attributes' => [
                    self::EVENT_BEFORE_UPDATE => 'updated_at', // ✓
                ],
            ],
        ];
    }
}
```

#### Component behaviors validation

Checks `behaviors()` of `yii\base\Component` subclasses: classes that aren't behaviors, bad config keys, and unknown or mistyped options.

```php
public function behaviors(): array
{
    return [
        'timestamp' => [
            'class' => TimestampBehavior::class,
            'createdAtAtribute' => 'created_at',     // ✗ typo — unknown option
        ],
        'typecast' => [
            'class' => AttributeTypecastBehavior::class,
            'attributeTypes' => [
                'views_count' => AttributeTypecastBehavior::TYPE_INTEGER,
                'is_published' => AttributeTypecastBehavior::TYPE_BOOLEAN,
            ],
            'typecastAfterValidate' => 1,            // ✗ bool expected
        ],
        'invalid' => stdClass::class,                // ✗ not a yii\base\Behavior

        'slug' => [
            'class' => SluggableBehavior::class,
            'attribute' => 'title',                  // ✓
        ],
    ];
}
```

#### Controller actions validation

Checks `actions()` of `yii\base\Controller` subclasses: classes that aren't actions, empty action IDs, bad config keys, and unknown or mistyped options.

```php
public function actions(): array
{
    return [
        'error' => [
            'class' => ErrorAction::class,
            'vieww' => 'error',            // ✗ typo — unknown option
        ],
        'captcha' => [
            'class' => CaptchaAction::class,
            'fixedVerifyCode' => 1,        // ✗ string expected
        ],
        'invalid' => stdClass::class,      // ✗ not a yii\base\Action

        'download' => [
            'class' => DownloadAction::class,
            'path' => '@app/uploads',      // ✓
        ],
    ];
}
```

#### Controller behavior actions validation

Checks that the actions named in controller filters exist, as `actionXxx()` methods or in `actions()`: `only`, `except` and `optional` of `ActionFilter` subclasses, `actions` in `AccessControl` rules, and the keys of `VerbFilter::$actions`. Wildcards are skipped. An array shape in the `@return` tag of `actions()` is used instead of its body.

```php
public function behaviors(): array
{
    return [
        'verbs' => [
            'class' => VerbFilter::class,
            'actions' => [
                'delet' => ['POST'],                   // ✗ typo — no such action
                'view-post' => ['GET'],                // ✓ actionViewPost()
            ],
        ],
        'access' => [
            'class' => AccessControl::class,
            'only' => ['index', 'logout', 'signup'],   // ✗ "signup" does not exist
            'rules' => [
                ['allow' => true, 'actions' => ['index', 'logot'], 'roles' => ['@']],   // ✗ typo — no such action
                ['allow' => true, 'actions' => ['captcha']],                            // ✓ declared in actions()
            ],
        ],
        'negotiator' => [
            'class' => ContentNegotiator::class,
            'only' => ['not-found'],                   // ✗ no such action
        ],
    ];
}
```

#### Controller view existence validation

Checks that the view in controller `render()`, `renderPartial()` and `renderAjax()` exists, resolving the name the way Yii does with the [view settings](#views). The views directory comes from the location of the controller (`<module>/controllers/<Name>Controller.php`) or from `viewPaths`. Dynamic names, layouts and controllers that override `getViewPath()` are skipped.

```php
final class PostController extends Controller  // app/controllers/PostController.php
{
    public function actionCreate(): string
    {
        $post = new Post();
        if ($this->request->isAjax) {
            return $this->renderAjax('_from', ['post' => $post]); // ✗ typo — app/views/post/_from.php does not exist
        }

        return $this->render('create', ['post' => $post]); // ✓ app/views/post/create.php exists
    }

    public function actionRules(): string
    {
        return $this->render('//pages/rules'); // ✓ app/views/pages/rules.php exists
    }

    public function actionArchive(): string
    {
        return $this->render('@theme/archive'); // ✗ the "@theme" alias is not in `aliases`
    }
}
```

#### `Html` active attribute validation

Checks that the attribute in `Html::activeInput()`, `activeTextInput()` and the other `active*()` methods exists on the model.

```php
/**
 * @property string $email
 */
final class ContactModel extends Model
{
    public $name;
}

/** @var ContactModel $model */

echo Html::activeLabel($model, 'name');    // ✓ declared property
echo Html::activeInput('text', $model, 'email');  // ✓ declared via @property
echo Html::activeTextInput($model, 'nema');       // ✗ typo — "nema" is not a property on ContactModel
echo Html::activeHint($model, 'nickname');        // ✗ typo — "nickname" is not a property on ContactModel
```

#### Model attribute hints validation

Checks that the keys of `attributeHints()` are existing attributes and aren't empty. Skip models in [`skippedClasses`](#rule-options).

```php
/**
 * @property string $email
 */
final class ContactModel extends Model
{
    public $name;

    public function attributeHints(): array
    {
        return [
            'name' => 'Your full name',
            'emial' => 'We will reply here',   // ✗ typo — "emial" is not a property on ContactModel
            'email' => 'We will reply here',   // ✓ declared via @property
        ];
    }
}
```

#### Model attribute labels validation

Checks that the keys of `attributeLabels()` are existing attributes and aren't empty. Skip models in [`skippedClasses`](#rule-options).

```php
/**
 * @property string $email
 */
final class ContactModel extends Model
{
    public $name;

    public function attributeLabels(): array
    {
        return [
            'name' => 'Name',
            'emial' => 'E-mail',   // ✗ typo — "emial" is not a property on ContactModel
            'email' => 'E-mail',   // ✓ declared via @property
        ];
    }
}
```

#### Model validation rules validation

Checks each entry of `rules()` against its validator: unknown validators, missing inline validator methods, unknown or mistyped options, missing required options and invalid regexes. Add project validator aliases in [`customValidators`](#rule-options).

```php
public function rules(): array
{
    return [
        ['email', 'string', 'lenght' => 255],             // ✗ typo — unknown option "lenght" for StringValidator
        ['code', 'match', 'pattern' => '/[/'],            // ✗ invalid regular expression
        ['ip', 'ip', 'ipv4' => false, 'ipv6' => false],   // ✗ disables both protocols
        ['message', 'string', 'max' => 'invalid'],        // ✗ 'max' must be int|null
        ['status', 'someUnregisteredAlias'],              // ✗ unknown validator
        ['password', 'validatePasswrod'],                 // ✗ typo — no such validator or model method

        ['name', 'string', 'max' => 255],                 // ✓
    ];
}
```

It also checks that the attributes of each rule exist on the model:

```php
/**
 * @property string $email
 */
final class ContactModel extends Model
{
    public $name;

    public function rules(): array
    {
        return [
            ['name', 'required'],
            ['emial', 'required'],   // ✗ typo — "emial" is not a property on ContactModel
            ['email', 'string'],     // ✓ declared via @property
        ];
    }
}
```

#### Model scenarios validation

Checks `scenarios()` for empty names, attribute lists that aren't arrays, and unknown attributes. An unsafe `!attribute` is checked without the `!`.

```php
final class ContactModel extends Model
{
    public $name;
    public $email;

    public function scenarios(): array
    {
        return [
            'create' => ['name', 'email'],
            'update' => ['name', '!emial'],  // ✗ typo — "emial" is not a property on ContactModel
            '' => ['name'],                  // ✗ empty scenario name
            'delete' => 'name',              // ✗ must be an array of attribute names
        ];
    }
}
```

#### Nested view existence validation

Checks that the view in `$this->render()` in a view file (in a `views` or `viewPaths` directory) exists. A relative name is resolved against the directory of the file, other names as in [`controllerViewExistenceValidation`](#controller-view-existence-validation). `/...` names are only checked in module views (next to `controllers` or from `viewPaths`), so not in widget views.

```php
// app/views/site/index.php
/** @var yii\web\View $this */

echo $this->render('_form');              // ✓ app/views/site/_form.php exists
echo $this->render('/layouts/_footer');   // ✓ app/views/layouts/_footer.php exists
echo $this->render($partial);             // skipped — not a constant string

echo $this->render('_fromm');             // ✗ app/views/site/_fromm.php does not exist
echo $this->render('//layouts/missing');  // ✗ app/views/layouts/missing.php does not exist
```

#### Query condition validation

Checks the operand count of operator conditions in `where()`, `andWhere()` and `orWhere()` (`in`, `between`, `like`, comparisons, ...), including those nested in `and`, `or` and `not`. Custom operators are skipped.

```php
$query->where(['in', 'status']);                                    // ✗ missing the values operand — needs 2
$query->andWhere(['between', 'age', 18]);                           // ✗ missing the upper bound — needs 3
$query->orWhere(['not', ['in', 'status']]);                         // ✗ same as above, nested inside "not"
$query->where(['>=', 'age', 18, 30]);                               // ✗ arbitrary operator, extra operand — needs exactly 2
$query->where(['and']);                                             // ✗ empty "and" — needs at least 1 operand

$query->where(['in', 'status', [1, 2]]);                            // ✓
$query->andWhere(['between', 'age', 18, 65]);                       // ✓
$query->orWhere(['and', ['status' => 1], ['in', 'type', [1, 2]]]);  // ✓
```

#### Redirect usage validation

Checks actions (action methods of controllers and `run()` of action classes) and the methods that run before them (`beforeAction()` of controllers, modules and action filters, `beforeRun()` of action classes) for a `redirect()`, `goHome()`, `goBack()` or `refresh()` call of a web controller, or a `redirect()` or `refresh()` call of the response, whose result is dropped while the code goes on. These methods only set up the response, so the action keeps running after them, and it runs unless `beforeAction()` or `beforeRun()` returns `false`.

```php
final class PostController extends Controller
{
    public function actionView(int $id)
    {
        $post = $this->posts->get($id);
        if ($post->isArchived()) {
            $this->redirect(['archive', 'id' => $id]); // ✗ the action goes on to render the view
        }

        if (!$post->isPublished()) {
            return $this->redirect(['preview', 'id' => $id]); // ✓
        }

        return $this->render('view', ['post' => $post]);
    }
}
```

The call can go through any web controller, e.g. `$this->controller` with `@extends Action<Controller>` or `Yii::$app->controller`:

```php
/**
 * @extends Action<Controller>
 */
final class PublishAction extends Action
{
    public function beforeRun()
    {
        if (!$this->isAllowed()) {
            $this->controller->redirect(['site/login']); // ✓ followed by `return false;`

            return false;
        }

        return parent::beforeRun();
    }

    public function run(int $id)
    {
        $this->posts->publish($id);
        $this->controller->refresh(); // ✗ the action goes on to return "Published"

        return 'Published';
    }
}
```

#### `UploadedFile` instance validation

Checks that the attribute in `UploadedFile::getInstance()` and `getInstances()` exists on the model.

```php
final class UploadForm extends Model
{
    public $imageFile;
    public $imageFiles;

    public function rules(): array
    {
        return [[['imageFile', 'imageFiles'], 'file']];
    }
}

/** @var UploadForm $model */

$model->imageFile = UploadedFile::getInstance($model, 'imageFile');    // ✓
$model->imageFiles = UploadedFile::getInstances($model, 'imageFiles'); // ✓
$model->imageFile = UploadedFile::getInstance($model, 'imagefile');    // ✗ typo — "imagefile" is not a property on UploadForm
$files = UploadedFile::getInstances($model, 'imagefiles');             // ✗ typo — "imagefiles" is not a property on UploadForm
```

#### `View::render()` existence validation

Checks `View::render()` outside view files, for `@alias/...` and `//...` names only: there is no current view file to resolve the others against.

```php
final class Mailer extends Component
{
    public function render(View $view): string
    {
        $view->render('@app/mail/layouts/html');   // ✓ file exists
        $view->render('//mail/welcome');           // ✓ app/views/mail/welcome.php exists
        $view->render('_relative');                // skipped — no current view file to resolve against

        return $view->render('@app/mail/missing'); // ✗ file does not exist
    }
}
```

#### Widget properties validation

Checks the options of `Widget::begin()` and `Widget::widget()` against the writable properties of the widget and their types.

```php
ActiveForm::begin([
    'method' => 'get',             // ✓ declared property
    'metod' => 'get',              // ✗ typo — unknown option "metod"
    'encodeErrorSummary' => 'yes', // ✗ wrong type — bool expected, string given
]);

ActiveForm::end();
```

#### Widget view existence validation

Checks that the view in widget `render()` exists. A relative name is resolved against the `views` directory next to the widget class, `@alias/...` and `//...` names as in [`controllerViewExistenceValidation`](#controller-view-existence-validation). Dynamic and `/...` names, and relative names in widgets that override `getViewPath()`, are skipped.

```php
final class CartWidget extends Widget  // app/widgets/CartWidget.php
{
    public Cart $cart;

    public function run(): string
    {
        if ($this->cart->isEmpty()) {
            return $this->render('emtpy'); // ✗ typo — app/widgets/views/emtpy.php does not exist
        }

        return $this->render('cart', ['cart' => $this->cart]); // ✓ app/widgets/views/cart.php exists
    }
}
```

#### `Yii::createObject()` validation

Checks that a `Yii::createObject()` config array has `class` or `__class`, and checks its options against the writable properties of the class and their types.

```php
Yii::createObject([
    'traceLevel' => 3,        // ✗ missing "class" or "__class"
]);

Yii::createObject([
    'class' => Logger::class,
    'traceLevel' => '3',      // ✗ wrong type — int expected
    'flushInteval' => 1000,   // ✗ typo — unknown option (should be "flushInterval")
]);

Yii::createObject([
    'class' => Logger::class,
    'traceLevel' => 3,        // ✓
]);
```

### Code quality rules

#### Complexity limits

Counts `if`, loops, `switch`, `match`, ternaries and `try/catch` in controller actions and `Action::run()` against the [`actionComplexity`](#rule-options) limits.

```php
// ✗ flagged: 4 `if` statements against a default limit of 3
public function actionCheckout(): string
{
    if ($this->cart->isEmpty()) { /* ... */ }
    if (!$this->cart->hasPaymentMethod()) { /* ... */ }
    if ($this->cart->hasOutOfStockItems()) { /* ... */ }
    if ($this->cart->hasExpiredCoupon()) { /* ... */ }

    return $this->render('checkout', ['cart' => $this->cart]);
}

// ✓ the decision tree moves to a service, the action just orchestrates
public function actionCheckout(): string
{
    return $this->render('checkout', $this->checkoutService->process($this->cart));
}
```

#### No calling actions via `$this`

```php
// ✗ flagged: bypasses the action-resolution pipeline (filters, events, results)
public function actionEdit(int $id): Response
{
    return $this->actionView($id);
}

// ✓ redirect, or extract the shared part into a private method / service
public function actionEdit(int $id): Response
{
    return $this->redirect(['view', 'id' => $id]);
}
```

#### No database access outside repositories

Reports ActiveRecord queries and saves, `Yii::$app->db`, commands, transactions and `Query` building in controllers, actions and views.

```php
// ✗ flagged in a view: queries the database instead of just rendering data
<?php foreach (Post::find()->where(['status' => 1])->all() as $post): ?>

// ✓ the controller/action fetches the data, the view only renders it
<?php foreach ($posts as $post): ?>
```

#### No raw superglobals

```php
// ✗ flagged, with the fix suggested in the error message
$id = $_GET['id'];

// ✓ read through the injected yii\web\Request instead
$id = $this->request->get('id');
```

#### No dynamic SQL strings

```php
// ✗ flagged: string-built condition, one step from SQL injection
$query->where("status = $status");
$query->andWhere('status = ' . $status);
$query->orWhere("id IN ($ids)");

// ✓ array condition syntax — parameterized, and PHPStan can see the shape
$query->where(['status' => $status]);
$query->andWhere(['in', 'id', $ids]);
```

#### No forbidden `Yii::$app` properties

Applies to any `yii\base\Application` expression. The [`allowedProperties`](#rule-options) stay readable.

```php
// ✗ arbitrary component access
$cache = Yii::$app->cache;

// ✓ inject the component instead
public function __construct(private CacheInterface $cache) {}
```

#### No redundant existence check

Reports `one()` compared with `null` and `count()` compared with `0` or `1`, where `exists()` runs a lighter query.

```php
// ✗ flagged: fetches a full row just to test whether one is there
public function emailIsTaken(string $email): bool
{
    return User::find()->where(['email' => $email])->one() !== null;
}

// ✗ flagged: counts every matching row just to test whether one is there
public function emailIsAvailable(string $email): bool
{
    return User::find()->where(['email' => $email])->count() < 1;
}

// ✓ exists() only asks the database whether a row is there
public function emailIsTaken(string $email): bool
{
    return User::find()->where(['email' => $email])->exists();
}

// ✓ same, negated
public function emailIsAvailable(string $email): bool
{
    return !User::find()->where(['email' => $email])->exists();
}
```

#### No redundant `Html::encode()`

A `numeric-string` has nothing to escape:

```php
/**
 * @var numeric-string $id
 * @var string $name
 */

echo Html::encode($id);   // ✗ flagged — $id can only ever be a numeric-string
echo Html::encode($name); // ✓ a plain string may still contain special characters
```

#### No `Yii::$app` property mutation

Applies to any `yii\base\Application` expression, like `noForbiddenYiiAppProperties`.

```php
// ✗ mutation of properties
Yii::$app->params = [...];
Yii::$app->setComponents([...]);
```

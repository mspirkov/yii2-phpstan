# Type extensions

The type extensions resolve types that Yii only knows at runtime. Those that read the application config are set up in [Application configs](configuration.md#application-configs), [Application params](configuration.md#application-params) and [`Yii::$app` types](configuration.md#yiiapp-types), and apply to any `yii\base\Application` expression, not only `Yii::$app`.

- [`Container::get()` return type](#containerget-return-type)
- [`Yii::$app` type](#yiiapp-type)
- [`Yii::$app` components](#yiiapp-components)
- [`Yii::$app` modules](#yiiapp-modules)
- [`Yii::$app->params`](#yiiapp-params)
- [`ActiveQuery` return types](#activequery-return-types)
  - [`asArray()`](#asarray)
  - [`column()`](#column)
  - [`count()`](#count)
  - [`min()` and `max()`](#min-and-max)
  - [`scalar()`](#scalar)
  - [`sum()` and `average()`](#sum-and-average)
  - [SQL functions](#sql-functions)
- [`ActiveRecord::attributes()` return type](#activerecordattributes-return-type)
- [`ActiveRecord::getAttribute()` return type](#activerecordgetattribute-return-type)
- [`ArrayHelper::getColumn()` return type](#arrayhelpergetcolumn-return-type)
- [`ArrayHelper::getValue()` return type](#arrayhelpergetvalue-return-type)
- [`ArrayHelper::index()` return type](#arrayhelperindex-return-type)
- [`ArrayHelper::isAssociative()` and `ArrayHelper::isIndexed()` return types](#arrayhelperisassociative-and-arrayhelperisindexed-return-types)
- [`ArrayHelper::keyExists()`](#arrayhelperkeyexists)
- [`ArrayHelper::map()` return type](#arrayhelpermap-return-type)
- [Attached behaviors](#attached-behaviors)
- [`Component::getBehavior()` return type](#componentgetbehavior-return-type)
- [Environment constants](#environment-constants)

## `Container::get()` return type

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

## `Yii::$app` type

Gives `Yii::$app` the type set in [`yiiAppTypes`](configuration.md#yiiapp-types), e.g. a custom application class or the identity class of the `user` component. With the [yii2-app-advanced](https://github.com/yiisoft/yii2-app-advanced) example from there:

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

## `Yii::$app` components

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

## `Yii::$app` modules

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

## `Yii::$app->params`

Resolves to an array shape of `params`, with the values generalized to types and the keys set at runtime added from [`dynamicApplicationParams`](configuration.md#application-params).

```php
'params' => [
    'adminEmail' => 'admin@example.com',
    'pageSize' => 20,
],

Yii::$app->params;             // array{adminEmail: string, pageSize: int}
Yii::$app->params['pageSzie']; // ✗ Offset 'pageSzie' does not exist
```

## `ActiveQuery` return types

Integers resolve to the type in which the connection returns them, from the driver in `dsn`, `attributes` and `emulatePrepare` of its component and the PHP version. They may also come from the definition of its class in `container`: an array or a closure that only assigns variables and returns `new Connection($config)`, which is read, not called. The connection is the one passed to the method or returned by `getDb()` of the model.

The result of `emulateExecution()` is left out for a chain on `find()` that doesn't call it.

Besides Yii's own methods, the chain may call those of your query class, like `active()`, when their body returns `$this` or a chain of calls on it and only calls methods that keep the rows as they are: conditions, sorting, limits, `groupBy()` with known columns, `leftJoin()`, `innerJoin()`, `indexBy()` and other such methods of the class. A method that calls e.g. `select()`, `with()` or `asArray()`, or uses `$this` in any other way, isn't followed.

```php
/**
 * @template T of Post|array = Post
 * @extends ActiveQuery<T>
 */
class PostQuery extends ActiveQuery
{
    /** @return $this */
    public function popular()
    {
        return $this->andWhere(['>', 'views', 1000]);
    }
}

// where find() returns PostQuery<static>
Post::find()->popular()->select('id')->asArray()->one(); // array{id: int}|null
```

The chain may also start with a method of your own class, e.g. `$this->find()` of a repository or `$reader->buildBaseQuery()`, when its return type names the model, like `ActiveQuery<Post>`, and its body only creates the query and adds conditions, sorting or limits to it. A body that changes the rows, e.g. by `select()`, `with()` or `asArray()`, or passes the query elsewhere isn't followed. The query may be created with a config, e.g. `new PostQuery(static::class, ['isActive' => true])`, when it's a literal array that only sets public properties `ActiveQuery` doesn't have.

Subclasses that the types in the code don't name aren't taken into account, so the resolved type may be wrong when:

- a subclass of the repository or of the query class overrides the method, e.g. to call `select()` or `emulateExecution()`;
- `$this->modelClass::find()` runs for a subclass of the model with other columns or its own `find()`.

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

### `asArray()`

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

### `column()`

Resolves to a list of the column that `select()` in the same chain of calls names first, typed as in [`scalar()`](#scalar), or to an array with the keys from `indexBy()`.

```php
Post::find()->select('id')->column();                                                   // list<int> instead of array
Post::find()->select('id')->column(Yii::$app->stats);                                   // list<numeric-string>
Post::find()->select('title')->indexBy('id')->column();                                 // array<int, string>
Post::find()->select('COUNT(*)')->groupBy('title')->indexBy('title')->column();         // array<string, int<0, max>>
Post::find()->select('id')->indexBy(fn(array $row): string => $row['title'])->column(); // array<string, int>
$query->select('id')->column();                                                         // array<int|null>, where the keys may come from indexBy() and null from a join
```

### `count()`

```php
Post::find()->count();                      // int<0, max> instead of int|string|null
Post::find()->count('*', Yii::$app->stats); // numeric-string
Post::find()->count('*', $db);              // int<0, max>|numeric-string for an unknown connection
$query->count('*', Yii::$app->stats);       // 0|numeric-string, where 0 comes from emulateExecution()
```

### `min()` and `max()`

Resolve to the `@property` type of the attribute or the type of an [SQL function](#sql-functions), with `null` for no rows.

```php
Post::find()->max('id');                   // int|null instead of mixed
Post::find()->min('title');                // string|null
Post::find()->max('id', Yii::$app->stats); // numeric-string|null
Post::find()->max('LENGTH(title)');        // int<0, max>|null
Post::find()->max('views * 2');            // mixed, not an attribute or a function
```

### `scalar()`

Resolves to the `@property` type of the attribute or the type of the [SQL function](#sql-functions) that `select()` in the same chain of calls names first.

```php
Post::find()->select('title')->scalar();              // string|false instead of int|string|false|null
Post::find()->select('id')->scalar();                 // int|false
Post::find()->select('id')->scalar(Yii::$app->stats); // numeric-string|false
$query->select('id')->scalar();                       // int|false|null, where null comes from emulateExecution()
Post::find()->select('MAX(id)')->scalar();            // int|false|null
Post::find()->select('views * 2')->scalar();          // int|string|false|null, not an attribute or a function
```

### `sum()` and `average()`

Resolve by the `@property` type of the attribute or the type of an [SQL function](#sql-functions) to the types in which the drivers return the result, with `null` for no rows.

```php
Post::find()->sum('views');                   // int|numeric-string|null instead of mixed, numeric-string|null for MySQL
Post::find()->average('views');               // numeric-string|null
Post::find()->sum('views', Yii::$app->stats); // numeric-string|null
Post::find()->average('rating');              // float|string|null, also for a float attribute
Post::find()->sum('LENGTH(title)');           // int|numeric-string|null
Post::find()->sum('views * 2');               // mixed, not an attribute or a function
```

### SQL functions

Common aggregate, string, date, rounding and `COALESCE()`-like functions resolve in `select()` for `asArray()`, `column()` and `scalar()`, and in the argument of `min()`, `max()`, `sum()` and `average()`. Their arguments may be attributes, literals and other calls.

```php
Post::find()->select(['x' => 'MAX(id)'])->asArray()->one();                    // array{x: int|null}|null, where null comes from no rows
Post::find()->select(['x' => 'MAX(id)'])->groupBy('title')->asArray()->one();  // array{x: int}|null
Post::find()->select(['x' => 'COALESCE(SUM(views), 0)'])->asArray()->one();    // array{x: int|numeric-string}|null
Post::find()->select(['x' => 'UPPER(title)'])->asArray()->one();               // array{x: string}|null
Post::find()->select(['x' => 'ROUND(AVG(views), 2)'])->asArray()->one();       // array{x: numeric-string|null}|null
Post::find()->select(['x' => 'SUM(COALESCE(rating, 0))'])->asArray()->one();   // array{x: float|string|null}|null
Post::find()->select(['x' => 'SIGN(views)'])->asArray()->one();                // array{x: mixed}|null, not supported
```

## `ActiveRecord::attributes()` return type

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

## `ActiveRecord::getAttribute()` return type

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

## `ArrayHelper::getColumn()` return type

Resolves the column the way [`ArrayHelper::getValue()`](#arrayhelpergetvalue-return-type) resolves a value, and keeps the keys of the array or makes a list when `$keepKeys` is `false`.

```php
/** @var array<string, array{id: int, email?: string}> $rows */
ArrayHelper::getColumn($rows, 'id');           // array<string, int> instead of array
ArrayHelper::getColumn($rows, 'id', false);    // list<int> instead of array
ArrayHelper::getColumn($rows, 'email');        // array<string, string|null> instead of array

/** @var list<Post> $posts */
ArrayHelper::getColumn($posts, 'author.name'); // list<string|null> for a nullable `author` relation
```

## `ArrayHelper::getValue()` return type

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

## `ArrayHelper::index()` return type

Resolves the keys, the elements and the nested groups of the indexed array.

```php
/** @var list<array{id: int, type: string}> $rows */
ArrayHelper::index($rows, 'id');           // array<int, array{id: int, type: string}> instead of array
ArrayHelper::index($rows, null, 'type');   // array<string, non-empty-list<array{id: int, type: string}>> instead of array
ArrayHelper::index($rows, 'id', ['type']); // array<string, non-empty-array<int, array{id: int, type: string}>> instead of array

/** @var list<Post> $posts */
ArrayHelper::index($posts, 'id');          // array<int, Post> instead of array
```

## `ArrayHelper::isAssociative()` and `ArrayHelper::isIndexed()` return types

Resolve to `true` or `false` when the array type tells what keys the array has.

```php
/** @var array{id: int, name: string} $row */
ArrayHelper::isAssociative($row);     // true instead of bool
ArrayHelper::isIndexed($row);         // false instead of bool

/** @var list<int> $ids */
ArrayHelper::isAssociative($ids);     // false instead of bool
ArrayHelper::isIndexed($ids, true);   // true instead of bool
```

## `ArrayHelper::keyExists()`

Resolves to `true` or `false` when the array type tells whether the key exists, and narrows the array after the check, like `array_key_exists()`. A case-insensitive check, with `$caseSensitive` set to `false`, stays `bool` and doesn't narrow the array, since the key it finds may differ in case from the one passed.

```php
/** @var array{id: int, email?: string} $row */
ArrayHelper::keyExists('id', $row);      // true instead of bool
ArrayHelper::keyExists('name', $row);    // false instead of bool

if (ArrayHelper::keyExists('email', $row)) {
    $row['email'];                       // string instead of an offset that might not exist
}
```

## `ArrayHelper::map()` return type

Resolves the keys, the values and the groups of the map.

```php
/** @var list<array{id: int, name: string, type: string}> $rows */
ArrayHelper::map($rows, 'id', 'name');         // array<int, string> instead of array
ArrayHelper::map($rows, 'id', 'name', 'type'); // array<string, non-empty-array<int, string>> instead of array

/** @var list<Post> $posts */
ArrayHelper::map($posts, 'id', 'author.name'); // array<int, string|null> for a nullable `author` relation
```

## Attached behaviors

Makes the behaviors attached by `attachBehavior()` / `attachBehaviors()` available on the component, through their methods and properties and through `getBehavior()`, until `detachBehavior()` / `detachBehaviors()`.

```php
$post->attachBehavior('timestamp', TimestampBehavior::class);
$post->touch('updated_at');      // TimestampBehavior::touch() instead of an undefined method
$post->createdAtAttribute;       // string instead of an undefined property
$post->getBehavior('timestamp'); // TimestampBehavior instead of Behavior|null

$post->detachBehavior('timestamp');
$post->touch('updated_at');      // ✗ Call to an undefined method
```

## `Component::getBehavior()` return type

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

## Environment constants

Types `YII_DEBUG`, `YII_ENV_DEV`, `YII_ENV_PROD` and `YII_ENV_TEST` as `bool` and `YII_ENV` as `string` instead of the values defined in `bootstrapFiles`, so code for other environments isn't reported as always true or false.

```php
// bootstrapFiles: define('YII_ENV', 'prod');
YII_ENV;     // string instead of 'prod'
YII_ENV_DEV; // bool instead of false, so `if (YII_ENV_DEV)` isn't always false
```

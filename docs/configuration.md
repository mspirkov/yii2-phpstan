# Configuration

All parameters go under `parameters.mspirkovYii2`. Relative paths are resolved from the directory PHPStan runs in.

- [Enabling rules](#enabling-rules)
- [Application configs](#application-configs)
- [Application params](#application-params)
- [`Yii::$app` types](#yiiapp-types)
- [Trusted `ActiveQuery` methods](#trusted-activequery-methods)
- [Aliases](#aliases)
- [Views](#views)
- [Rule options](#rule-options)

## Enabling rules

All rules are on by default. `enableAllRules` switches all of them, `enableValidationRules` the [validation rules](../README.md#validation-rules) (it defaults to `enableAllRules`), and `enabled` a single rule:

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

## Application configs

The [type extensions](type-extensions.md) read types from these configs. The `files` of an entry are merged with `ArrayHelper::merge()` in order and apply to the code in its `paths` (directories, files or `glob()` patterns like `modules/*/controllers`, the most specific one wins). The files are executed during analysis, so load what they rely on (`Yii.php`, aliases, `YII_ENV`, ...) through `bootstrapFiles`. For [yii2-app-advanced](https://github.com/yiisoft/yii2-app-advanced):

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

## Application params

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

## `Yii::$app` types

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

## Trusted `ActiveQuery` methods

`trustedActiveQueryMethods` lists the methods of your own classes whose `ActiveQuery` is trusted to be like the one from `find()` of the model, so the [`ActiveQuery` return types](type-extensions.md#activequery-return-types) resolve on it too. Such a method may add conditions, but not change the columns, relations or format of the rows, e.g. by `select()`, `with()` or `asArray()`. Its return type names the model, like `ActiveQuery<Order>`, and an entry also applies to the subclasses and implementations of `class`:

```neon
parameters:
    mspirkovYii2:
        # Added to the default, find() of AbstractRepository from mspirkov/yii2-db
        trustedActiveQueryMethods:
            -
                class: app\readers\OrderReader
                methods:
                    - buildBaseQuery
```

## Aliases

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

## Views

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

## Rule options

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

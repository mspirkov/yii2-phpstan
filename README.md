<img alt="PHPStan extension for Yii2" src="https://github.com/user-attachments/assets/efbfc659-10fe-4d00-9056-b38e170931e5" />

# PHPStan extension for Yii2

[![PHP](https://img.shields.io/badge/%3E%3D7.4-7A86B8.svg?style=for-the-badge&logo=php&logoColor=white&label=PHP)](https://www.php.net/releases/7_4_0.php)
[![Yii2](https://img.shields.io/badge/%3E%3D2.0.53-247BA0.svg?style=for-the-badge&logo=yii&logoColor=white&label=Yii)](https://github.com/yiisoft/yii2/releases/tag/2.0.53)
[![PHPStan](https://img.shields.io/badge/%3E%3D2.4.0-247BA0.svg?style=for-the-badge&label=PHPStan)](https://github.com/phpstan/phpstan/releases/tag/2.4.0)
[![Total Downloads](https://img.shields.io/packagist/dt/mspirkov/yii2-phpstan.svg?style=for-the-badge&logo=composer&logoColor=white&label=Downloads)](https://packagist.org/packages/mspirkov/yii2-phpstan)
[![Tests](https://img.shields.io/github/actions/workflow/status/mspirkov/yii2-phpstan/tests.yml?branch=main&style=for-the-badge&logo=github&label=Tests)](https://github.com/mspirkov/yii2-phpstan/actions/workflows/tests.yml)
[![Coverage](https://img.shields.io/codecov/c/github/mspirkov/yii2-phpstan.svg?branch=main&style=for-the-badge&logo=codecov&logoColor=white&label=Coverage)](https://codecov.io/github/mspirkov/yii2-phpstan)
[![PHPStan Level Max](https://img.shields.io/badge/Max-7A86B8.svg?style=for-the-badge&label=PHPStan%20Level)](https://github.com/mspirkov/yii2-phpstan/blob/main/phpstan.dist.neon)

[PHPStan](https://phpstan.org) extension for [Yii2](https://github.com/yiisoft/yii2) with type inference and framework-specific rules. It resolves the types of `Yii::$app` components, the DI container, behaviors, `ActiveQuery` results and `ArrayHelper` calls from your application configs and code, and finds mistakes in model rules, widget options, ActiveRecord queries and views.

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

The classes of [yiisoft/yii2-mongodb](https://github.com/yiisoft/yii2-mongodb) and [yiisoft/yii2-redis](https://github.com/yiisoft/yii2-redis) are treated like those of `yii\db`, except by `activeQueryWithValidation` and the [`ActiveQuery` return types](docs/type-extensions.md#activequery-return-types), which skip them. `behaviorAttributesValidation` also checks `DateTimeBehavior` from [mspirkov/yii2-db](https://github.com/mspirkov/yii2-db), and the `ActiveQuery` return types resolve on `find()` of its `AbstractRepository`.

## Configuration

All rules are on by default. For example, to turn off the [code quality rules](#code-quality-rules) and keep the [validation rules](#validation-rules):

```neon
parameters:
    mspirkovYii2:
        enableAllRules: false
        enableValidationRules: true
```

What else can be configured:

- [Enabling rules](docs/configuration.md#enabling-rules): all rules, the validation rules or a single rule
- [Application configs](docs/configuration.md#application-configs): the configs from which the type extensions read the container, components, modules and `params`
- [Application params](docs/configuration.md#application-params): the `params` keys that the code sets at runtime
- [`Yii::$app` types](docs/configuration.md#yiiapp-types): the application class for each part of the project
- [Aliases](docs/configuration.md#aliases): the paths of `@alias/...` in views and asset bundles
- [Views](docs/configuration.md#views): how view names are resolved to files
- [Rule options](docs/configuration.md#rule-options): complexity limits, skipped classes and other options of single rules

## Type extensions

Resolve types that Yii only knows at runtime.

| Extension                                                                                                                                | Resolves                                                                                                        |
| ---------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| [`Container::get()`](docs/type-extensions.md#containerget-return-type)                                                                   | Classes of the container definitions                                                                            |
| [`Yii::$app`](docs/type-extensions.md#yiiapp-type)                                                                                       | The application class and identity class set for the path                                                       |
| [`Yii::$app` components](docs/type-extensions.md#yiiapp-components)                                                                      | Classes of `components`, in properties, `get()` and getters                                                     |
| [`Yii::$app` modules](docs/type-extensions.md#yiiapp-modules)                                                                            | Classes of `modules` in `getModule()`                                                                           |
| [`Yii::$app->params`](docs/type-extensions.md#yiiapp-params)                                                                             | The array shape of `params`                                                                                     |
| [`ActiveQuery`](docs/type-extensions.md#activequery-return-types)                                                                        | Rows of `asArray()` and results of `column()`, `count()`, `scalar()`, `min()`, `max()`, `sum()` and `average()` |
| [`ActiveRecord::attributes()`](docs/type-extensions.md#activerecordattributes-return-type)                                               | Attribute names of the model                                                                                    |
| [`ActiveRecord::getAttribute()`](docs/type-extensions.md#activerecordgetattribute-return-type)                                           | Types of the `@property` tags                                                                                   |
| [`ArrayHelper::getColumn()`](docs/type-extensions.md#arrayhelpergetcolumn-return-type)                                                   | Keys and values of the column                                                                                   |
| [`ArrayHelper::getValue()`](docs/type-extensions.md#arrayhelpergetvalue-return-type)                                                     | The value at a key or a path                                                                                    |
| [`ArrayHelper::index()`](docs/type-extensions.md#arrayhelperindex-return-type)                                                           | Keys, elements and groups of the indexed array                                                                  |
| [`ArrayHelper::isAssociative()` / `isIndexed()`](docs/type-extensions.md#arrayhelperisassociative-and-arrayhelperisindexed-return-types) | `true` or `false` by the keys of the array                                                                      |
| [`ArrayHelper::keyExists()`](docs/type-extensions.md#arrayhelperkeyexists)                                                               | `true` or `false` by the array type, which it also narrows                                                      |
| [`ArrayHelper::map()`](docs/type-extensions.md#arrayhelpermap-return-type)                                                               | Keys, values and groups of the map                                                                              |
| [Attached behaviors](docs/type-extensions.md#attached-behaviors)                                                                         | Methods and properties of behaviors after `attachBehavior()` / `attachBehaviors()`                              |
| [`Component::getBehavior()`](docs/type-extensions.md#componentgetbehavior-return-type)                                                   | Classes of the behaviors declared in `behaviors()`                                                              |
| [Environment constants](docs/type-extensions.md#environment-constants)                                                                   | `YII_DEBUG` and `YII_ENV*` as `bool` and `string` instead of the current values                                 |

## Rules at a glance

### Validation rules

Check the config arrays and names (attributes, relations, actions, views, asset files) that Yii2 only resolves at runtime, and the redirects of web controllers.

| Rule                                                                                                     | Catches                                                                                                                                |
| -------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| [`activeFormFieldValidation`](docs/validation-rules.md#active-form-field-validation)                     | Missing, read-only and write-only attributes in `ActiveForm::field()`                                                                  |
| [`activeQueryWithValidation`](docs/validation-rules.md#activequery-with-validation)                      | Unknown relations in `with()` / `joinWith()` / `innerJoinWith()`                                                                       |
| [`activeRecordConditionValidation`](docs/validation-rules.md#active-record-condition-validation)         | Unknown attributes and mistyped values in `findOne()` / `findAll()` / `deleteAll()` / `updateAll()` / `updateAllCounters()` conditions |
| [`activeRecordRelationValidation`](docs/validation-rules.md#active-record-relations-validation)          | Unknown attributes in `hasOne()` / `hasMany()` links                                                                                   |
| [`activeRecordUpdateValuesValidation`](docs/validation-rules.md#active-record-update-values-validation)  | Unknown attributes and mistyped values in `updateAll()` / `updateAllCounters()` values                                                 |
| [`assetFileExistenceValidation`](docs/validation-rules.md#asset-file-existence-validation)               | Missing local files in `css` / `js` of asset bundles                                                                                   |
| [`baseObjectInstantiationValidation`](docs/validation-rules.md#baseobject-instantiation-validation)      | Unknown and mistyped options in the `$config` of `new` on a `BaseObject`                                                               |
| [`behaviorAttributesValidation`](docs/validation-rules.md#behavior-attributes-validation)                | Unknown attributes in the options of `TimestampBehavior`, `SluggableBehavior` and other attribute behaviors                            |
| [`componentBehaviorsValidation`](docs/validation-rules.md#component-behaviors-validation)                | Non-behavior classes and unknown or mistyped options in `behaviors()`                                                                  |
| [`controllerActionsValidation`](docs/validation-rules.md#controller-actions-validation)                  | Non-action classes and unknown or mistyped options in `actions()`                                                                      |
| [`controllerBehaviorActionsValidation`](docs/validation-rules.md#controller-behavior-actions-validation) | Unknown actions in the filters of controller `behaviors()`                                                                             |
| [`controllerViewExistenceValidation`](docs/validation-rules.md#controller-view-existence-validation)     | Missing views in controller `render()` / `renderPartial()` / `renderAjax()`                                                            |
| [`htmlActiveAttributeValidation`](docs/validation-rules.md#html-active-attribute-validation)             | Unknown attributes in `Html::active*()`                                                                                                |
| [`modelAttributeHintsValidation`](docs/validation-rules.md#model-attribute-hints-validation)             | Unknown and empty attributes in `attributeHints()`                                                                                     |
| [`modelAttributeLabelsValidation`](docs/validation-rules.md#model-attribute-labels-validation)           | Unknown and empty attributes in `attributeLabels()`                                                                                    |
| [`modelRulesValidation`](docs/validation-rules.md#model-validation-rules-validation)                     | Unknown validators, options and attributes, missing required options and invalid regexes in `rules()`                                  |
| [`modelScenariosValidation`](docs/validation-rules.md#model-scenarios-validation)                        | Empty names, non-array attribute lists and unknown attributes in `scenarios()`                                                         |
| [`nestedViewExistenceValidation`](docs/validation-rules.md#nested-view-existence-validation)             | Missing views in `$this->render()` in views                                                                                            |
| [`queryConditionValidation`](docs/validation-rules.md#query-condition-validation)                        | Wrong operand counts in `where()` / `andWhere()` / `orWhere()` operator conditions                                                     |
| [`redirectUsageValidation`](docs/validation-rules.md#redirect-usage-validation)                          | Code that still runs after `redirect()` / `goHome()` / `goBack()` / `refresh()` in actions and `beforeAction()`                        |
| [`uploadedFileInstanceValidation`](docs/validation-rules.md#uploadedfile-instance-validation)            | Unknown attributes in `UploadedFile::getInstance()` / `getInstances()`                                                                 |
| [`viewRenderExistenceValidation`](docs/validation-rules.md#viewrender-existence-validation)              | Missing views in `View::render()` outside views                                                                                        |
| [`widgetPropertiesValidation`](docs/validation-rules.md#widget-properties-validation)                    | Unknown and mistyped options in `Widget::begin()` / `Widget::widget()`                                                                 |
| [`widgetViewExistenceValidation`](docs/validation-rules.md#widget-view-existence-validation)             | Missing views in widget `render()`                                                                                                     |
| [`yiiCreateObjectValidation`](docs/validation-rules.md#yiicreateobject-validation)                       | Missing `class` and unknown or mistyped options in `Yii::createObject()`                                                               |

### Code quality rules

Keep business logic and database access out of controllers and views, and catch superglobals, dynamic SQL, `Yii::$app` used as a service locator, and redundant calls. These rules come from my personal experience with Yii2 and aim at maintainability rather than a universal coding standard.

| Rule                                                                                             | Catches                                                           |
| ------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------- |
| [`noComplexActionClasses`](docs/code-quality-rules.md#complexity-limits)                         | `Action` classes with too much branching and looping              |
| [`noComplexControllerActions`](docs/code-quality-rules.md#complexity-limits)                     | Controller actions with too much branching and looping            |
| [`noControllerActionCallsViaThis`](docs/code-quality-rules.md#no-calling-actions-via-this)       | `$this->actionFoo()` in controllers                               |
| [`noDbQueriesInActions`](docs/code-quality-rules.md#no-database-access-outside-repositories)     | Database access in `Action` classes                               |
| [`noDbQueriesInControllers`](docs/code-quality-rules.md#no-database-access-outside-repositories) | Database access in controllers                                    |
| [`noDbQueriesInViews`](docs/code-quality-rules.md#no-database-access-outside-repositories)       | Database access in views                                          |
| [`noDirectSuperglobals`](docs/code-quality-rules.md#no-raw-superglobals)                         | `$_GET`, `$_POST`, `$_SESSION` and other superglobals             |
| [`noDynamicQueryWhere`](docs/code-quality-rules.md#no-dynamic-sql-strings)                       | String-built conditions in `where()` / `andWhere()` / `orWhere()` |
| [`noForbiddenYiiAppProperties`](docs/code-quality-rules.md#no-forbidden-yiiapp-properties)       | Reads of `Yii::$app` components                                   |
| [`noRedundantExistenceCheck`](docs/code-quality-rules.md#no-redundant-existence-check)           | `one()` and `count()` checks where `exists()` suffices            |
| [`noRedundantHtmlEncode`](docs/code-quality-rules.md#no-redundant-htmlencode)                    | `Html::encode()` of a `numeric-string`                            |
| [`noYiiAppPropertyMutation`](docs/code-quality-rules.md#no-yiiapp-property-mutation)             | Writes to `Yii::$app` properties, including `setComponents()`     |

## Backward compatibility

The package follows [Semantic Versioning](https://semver.org). What its public API is, and what patch, minor and major releases may change, is described in [BC_PROMISE.md](BC_PROMISE.md). The errors PHPStan reports aren't part of that API: after an update, it may report errors it didn't report before, so review them as after a PHPStan update.

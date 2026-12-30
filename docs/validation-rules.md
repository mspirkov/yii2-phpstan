# Validation rules

All rules of this group are listed in the [README](../README.md#validation-rules).

The attribute checks recognize PHPDoc `@property` tags and skip `yii\base\DynamicModel`, whose attributes are only defined at runtime.

## Active Form field validation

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

## `ActiveQuery` `with()` validation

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

## Active Record condition validation

Checks the attributes and value types in the array conditions of `findOne()`, `findAll()`, `deleteAll()`, `updateAll()` and `updateAllCounters()`. An `ExpressionInterface` value fits any attribute, and a numeric string fits a number attribute of a `yii\db\ActiveRecord` model.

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
Customer::findOne(['status' => '1']);                         // ✓ numeric string
Customer::findOne(['status' => 'active']);                    // ✗ wrong type — int expected
Customer::deleteAll(['statuss' => 1]);                        // ✗ typo — unknown attribute
Customer::updateAll(['status' => 1], ['idd' => 5]);           // ✗ typo — unknown attribute in the condition
```

## Active Record relations validation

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

## Active Record update values validation

Checks the attributes and value types in the values of `updateAll()` and `updateAllCounters()`. Unlike in a condition, an array value is a type mismatch. An `ExpressionInterface` value fits any attribute, and a numeric string fits a number attribute of a `yii\db\ActiveRecord` model.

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
Customer::updateAll(['status' => '1']);                         // ✓ numeric string
Customer::updateAll(['status' => 'active']);                    // ✗ wrong type — int expected
Customer::updateAllCounters(['age' => 1]);                      // ✓
Customer::updateAllCounters(['agee' => 1]);                     // ✗ typo — unknown attribute
```

## Asset file existence validation

Checks that the local files in `css` and `js` of an asset bundle exist in its `sourcePath`, or in `basePath` without one, resolving [aliases](configuration.md#aliases). URLs and paths from the web root are skipped.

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

## `BaseObject` instantiation validation

Checks the options passed to `new` on a `yii\base\BaseObject` subclass against its writable properties and their types, when its last constructor parameter is `$config`.

```php
$countQuery = Article::find()->where(['status' => 1]);

new Pagination(['totalCount' => $countQuery->count()]);  // ✓
new Pagination(['totalCoutn' => 100]);                   // ✗ typo — unknown option "totalCoutn"
new Pagination(['defaultPageSize' => '20']);             // ✗ wrong type — int expected
```

## Behavior attributes validation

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

## Component behaviors validation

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

## Controller actions validation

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

## Controller behavior actions validation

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

## Controller view existence validation

Checks that the view in controller `render()`, `renderPartial()` and `renderAjax()` exists, resolving the name the way Yii does with the [view settings](configuration.md#views). The views directory comes from the location of the controller (`<module>/controllers/<Name>Controller.php`) or from `viewPaths`. Dynamic names, layouts and controllers that override `getViewPath()` are skipped.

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

## `Html` active attribute validation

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

## Model attribute hints validation

Checks that the keys of `attributeHints()` are existing attributes and aren't empty. Skip models in [`skippedClasses`](configuration.md#rule-options).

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

## Model attribute labels validation

Checks that the keys of `attributeLabels()` are existing attributes and aren't empty. Skip models in [`skippedClasses`](configuration.md#rule-options).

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

## Model validation rules validation

Checks each entry of `rules()` against its validator: unknown validators, missing inline validator methods, unknown or mistyped options, missing required options and invalid regexes. Add project validator aliases in [`customValidators`](configuration.md#rule-options).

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

## Model scenarios validation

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

## Nested view existence validation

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

## Query condition validation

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

## Redirect usage validation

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

## `UploadedFile` instance validation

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

## `View::render()` existence validation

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

## Widget properties validation

Checks the options of `Widget::begin()` and `Widget::widget()` against the writable properties of the widget and their types.

```php
ActiveForm::begin([
    'method' => 'get',             // ✓ declared property
    'metod' => 'get',              // ✗ typo — unknown option "metod"
    'encodeErrorSummary' => 'yes', // ✗ wrong type — bool expected, string given
]);

ActiveForm::end();
```

## Widget view existence validation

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

## `Yii::createObject()` validation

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

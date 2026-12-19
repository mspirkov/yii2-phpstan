<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\RedirectUsageValidation;

use Exception;
use Yii;
use yii\console\Controller as ConsoleController;
use yii\db\ActiveRecord;
use yii\helpers\Url;
use yii\web\Application;
use yii\web\Controller;

final class InvalidController extends Controller
{
    public bool $isGuest = false;

    public function beforeAction($action)
    {
        if ($this->isGuest) {
            $this->redirect(['site/login']);
        }

        if ($action->id === 'admin') {
            $this->goHome();

            return true;
        }

        return parent::beforeAction($action);
    }

    public function actionCodeAfter()
    {
        $this->redirect(['index']);
        $this->view->registerMetaTag(['name' => 'robots', 'content' => 'noindex']);

        return $this->render('view');
    }

    public function actionAfterIf(bool $missing)
    {
        if ($missing) {
            $this->redirect(['index']);
        }

        return $this->render('view');
    }

    public function actionReturnValue()
    {
        $this->goBack();

        return 'done';
    }

    public function actionInLoop(array $items)
    {
        foreach ($items as $item) {
            if ($item === null) {
                $this->refresh();
            }
        }
    }

    public function actionContinue(array $ids)
    {
        foreach ($ids as $id) {
            $this->redirect(['view', 'id' => $id]);
            continue;
        }
    }

    public function actionFinally()
    {
        try {
            $this->redirect(['index']);
        } finally {
            Yii::info('Redirected');
        }
    }

    public function actionFallThrough(string $type)
    {
        switch ($type) {
            case 'old':
                $this->redirect(['new']);
            case 'new':
                return $this->render('new');
        }
    }

    public function actionBreakToCode(string $type)
    {
        switch ($type) {
            case 'old':
                $this->redirect(['new']);
                break;
        }

        return $this->render('view');
    }

    public function actionOtherEnd(object $timer)
    {
        $this->Redirect(['index']);
        $timer->end();
    }

    public function actionOtherController(Controller $controller)
    {
        $controller->redirect(['index']);

        return $this->render('view');
    }

    public function actionLocalVariable()
    {
        $controller = $this;
        $controller->redirect(['index']);

        return $this->render('view');
    }

    public function actionApplicationController()
    {
        Yii::$app->controller->redirect(['index']);

        return $this->render('view');
    }

    public function actionResponse()
    {
        $this->response->refresh();

        return $this->render('view');
    }
}

/**
 * @extends Controller<Application>
 */
final class ValidController extends Controller
{
    public bool $isGuest = false;

    public function beforeAction($action)
    {
        if ($this->isGuest) {
            $this->redirect(['site/login']);

            return false;
        }

        if ($action->id === 'shutdown') {
            $this->goHome();
            Yii::$app->end();
        }

        return parent::beforeAction($action);
    }

    public function actionReturned()
    {
        return $this->redirect(['index']);
    }

    public function actionLast()
    {
        Yii::info('Redirecting');
        $this->redirect(['index']);
    }

    public function actionEmptyReturn(bool $missing)
    {
        if ($missing) {
            $this->redirect(['index']);

            return;
        }

        return $this->render('view');
    }

    public function actionNullReturn()
    {
        $this->goBack();

        return null;
    }

    public function actionLastInBranches(bool $home, bool $guest)
    {
        if ($home) {
            $this->goHome();
        } elseif ($guest) {
            $this->redirect(['site/login']);
        } else {
            $this->goBack();
        }
    }

    public function actionTrailingComment()
    {
        $this->refresh();
        // The page reloads
    }

    public function actionBreak(string $type, array $groups)
    {
        switch ($type) {
            case 'old':
                $this->redirect(['new']);
                break;
            default:
                foreach ($groups as $ids) {
                    foreach ($ids as $id) {
                        $this->redirect(['view', 'id' => $id]);
                        break 2;
                    }
                }
        }
    }

    public function actionReturnedResponse(int $id)
    {
        $editUrl = Url::to(['edit', 'id' => $id]);
        $response = $this->asJson(['editUrl' => $editUrl]);
        if (!$this->request->getIsAjax()) {
            $response->redirect($editUrl);
        }

        return $response;
    }

    public function actionApplicationEnd()
    {
        $this->redirect(['index']);
        Yii::$app->end();
    }

    public function actionModuleEnd()
    {
        $this->redirect(['index']);
        $this->module->end();
    }

    public function actionTry()
    {
        try {
            $this->redirect(['index']);
        } catch (Exception $e) {
            Yii::error($e->getMessage());
        }
    }

    public function actionBlock()
    {
        {
            $this->redirect(['index']);
        }
    }
}

abstract class SkippedController extends Controller
{
    abstract public function actionAbstract();

    public function beforeAction($action)
    {
        // PHPStan reports that these don't return a bool
        if ($action->id === 'login') {
            return $this->redirect(['site/login']);
        }

        if ($action->id === 'logout') {
            $this->goHome();

            return;
        }

        if ($action->id === 'index') {
            return parent::beforeAction($action);
        }

        $this->refresh();
    }

    public function actionResponse()
    {
        $response = $this->redirect(['index']);
        $response->headers->set('X-Redirect', 'yes');

        return $response;
    }

    public function actionDynamicMethod(string $method)
    {
        $this->{$method}(['index']);

        return $this->render('view');
    }

    public function actionRecord(ActiveRecord $record)
    {
        $record->refresh();

        return $this->render('view');
    }

    public function actionClosure()
    {
        $redirect = function () {
            $this->redirect(['index']);

            return 'done';
        };

        return $redirect();
    }

    private function redirectToLogin()
    {
        $this->redirect(['site/login']);
        Yii::info('Redirected to login');
    }
}

final class SkippedConsoleController extends ConsoleController
{
    public function actionIndex()
    {
        $this->redirect(['index']);
        echo 'done';
    }
}

final class SkippedService
{
    public function redirectHome(Controller $controller)
    {
        $controller->goHome();
        Yii::info('Redirected home');
    }
}

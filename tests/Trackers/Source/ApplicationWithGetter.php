<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Trackers\Source;

use yii\web\Application;

final class ApplicationWithGetter extends Application
{
    public function getPayments(): object
    {
        return $this->get('payments');
    }
}

<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

final class TaskReader
{
    /**
     * @return TaskQuery<Task>
     */
    public function active(): TaskQuery
    {
        return Task::find()->active();
    }

    /**
     * @return TaskQuery<Task>
     */
    public function activeVariable(): TaskQuery
    {
        $query = Task::find();
        $query->active();

        return $query->latest();
    }

    /**
     * @return TaskQuery<Task>
     */
    public function indexed(): TaskQuery
    {
        return Task::find()->indexed();
    }

    /**
     * @return UnclearTaskQuery<UnclearTask>
     */
    public function selecting(): UnclearTaskQuery
    {
        return UnclearTask::find()->selecting();
    }
}

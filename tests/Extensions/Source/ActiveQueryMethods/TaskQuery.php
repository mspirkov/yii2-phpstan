<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * @template T of ActiveRecord|array = ActiveRecord|array<string, mixed>
 *
 * @extends BaseTaskQuery<T>
 */
class TaskQuery extends BaseTaskQuery
{
    private const GROUP_COLUMN = 'rank';

    /**
     * @return $this
     */
    public function active(): self
    {
        return $this->andWhere(['status' => Task::STATUS_ACTIVE]);
    }

    /**
     * @return $this
     */
    public function latest(int $limit = 10): self
    {
        return $this->active()->orderBy(['id' => SORT_DESC])->limit($limit);
    }

    /**
     * @return $this
     */
    public function filtered(?string $title, bool $isStrict = false): self
    {
        $title = self::normalize($title);
        if ($title === null) {
            return $this;
        }

        if ($isStrict) {
            $this->active()->andWhere(['title' => $title]);
        } else {
            $this->andFilterWhere(['like', 'title', $title]);
        }

        $names = array_map(static fn(string $name): string => trim($name), [$title]);
        $this->andWhere(['title' => $names]);

        return $this;
    }

    /**
     * @return $this
     */
    public function qualified(): self
    {
        [, $alias] = $this->getTableNameAndAlias();

        return $this->andWhere([$alias . '.status' => 1, $this->getPrimaryTableName() . '.rank' => 1, Task::tableName() . '.is_new' => 1]);
    }

    /**
     * @return $this
     */
    public function extended(): self
    {
        parent::extended();

        return parent::extended()->limit(10);
    }

    /**
     * @return $this
     */
    public function orWhere($condition, $params = []): self
    {
        return parent::orWhere($condition, $params);
    }

    /**
     * @return $this
     */
    public function abstractScope(): self
    {
        return $this;
    }

    /**
     * @return $this
     */
    public function withAuthorTable(): self
    {
        return $this->leftJoin('author', 'author.id = task.author_id');
    }

    /**
     * @return $this
     */
    public function grouped(): self
    {
        return $this->groupBy(['title', self::GROUP_COLUMN])->addGroupBy('id');
    }

    /**
     * @return $this
     */
    public function indexed(): self
    {
        return $this->indexBy('title');
    }

    /**
     * @return $this
     */
    public function indexedInside(): self
    {
        return $this->indexed()->active();
    }

    /**
     * Hides the class of the query from the calls that follow.
     *
     * @return ActiveQuery<Task>
     */
    public function untypedScope(): ActiveQuery
    {
        return $this->andWhere(['>', 'id', 0]);
    }

    private static function normalize(?string $title): ?string
    {
        return $title === null ? null : trim($title);
    }

    /**
     * @return $this
     */
    public function callingMissingClass(): self
    {
        MissingLogger::log('id');

        return $this->andWhere(['>', 'id', 0]);
    }
}

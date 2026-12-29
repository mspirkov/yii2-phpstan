<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tests\Extensions\Source\ActiveQueryMethods;

use LogicException;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * @template T of ActiveRecord|array = ActiveRecord|array<string, mixed>
 *
 * @extends BaseTaskQuery<T>
 *
 * @method $this documented()
 */
final class UnclearTaskQuery extends BaseTaskQuery
{
    use TaskQueryTrait;

    /**
     * @return $this
     */
    public function active(): self
    {
        return $this->andWhere(['>', 'rank', 0]);
    }

    /**
     * @return $this
     */
    public function selecting(): self
    {
        return $this->select('id');
    }

    /**
     * @return $this
     */
    public function addSelecting(): self
    {
        return $this->addSelect('id');
    }

    /**
     * @return $this
     */
    public function loading(): self
    {
        return $this->with('author');
    }

    /**
     * @return $this
     */
    public function joining(): self
    {
        return $this->joinWith('author');
    }

    /**
     * @return $this
     */
    public function withoutArrays(): self
    {
        return $this->asArray(false);
    }

    /**
     * @return $this
     */
    public function emulating(): self
    {
        return $this->emulateExecution();
    }

    /**
     * @return $this
     */
    public function running(): self
    {
        $this->count();

        return $this->andWhere(['>', 'id', 0]);
    }

    /**
     * @return $this
     */
    public function selectingStatement(): self
    {
        $this->select('id');

        return $this->andWhere(['>', 'id', 0]);
    }

    /**
     * @return $this
     */
    public function writingProperty(): self
    {
        $this->asArray = false;

        return $this->andWhere(['>', 'id', 0]);
    }

    /**
     * @return $this
     */
    public function readingProperty(): self
    {
        if ($this->where !== null) {
            return $this;
        }

        return $this->andWhere(['>', 'id', 0]);
    }

    /**
     * @return $this
     */
    public function passing(): self
    {
        array_map('strval', [$this]);

        return $this->andWhere(['>', 'id', 0]);
    }

    /**
     * @return $this
     */
    public function aliasing(): self
    {
        $query = $this;
        $query->select('id');

        return $this->andWhere(['>', 'id', 0]);
    }

    /**
     * @return $this
     */
    public function aliasingResult(): self
    {
        $query = $this->andWhere(['>', 'rank', 0]);
        $query->select('id');

        return $this->andWhere(['>', 'id', 0]);
    }

    /**
     * @return $this
     */
    public function capturing(): self
    {
        $customize = function (): void {
            $this->select('id');
        };

        $customize();

        return $this->andWhere(['>', 'id', 0]);
    }

    /**
     * @return $this
     */
    public function capturingByArrowFunction(): self
    {
        $customize = fn(): self => $this->select('id');
        $customize();

        return $this->andWhere(['>', 'id', 0]);
    }

    /**
     * @return $this
     */
    public function capturingParent(): self
    {
        $customize = function (): void {
            parent::select('id');
        };

        $customize();

        return $this->andWhere(['>', 'id', 0]);
    }

    /**
     * @return $this
     */
    public function dynamicCall(string $name): self
    {
        $this->$name('id');

        return $this->andWhere(['>', 'id', 0]);
    }

    /**
     * @return $this
     */
    public function dynamicReturn(string $name): self
    {
        return $this->$name('id');
    }

    /**
     * @return $this
     */
    public function dynamicVariable(string $name): self
    {
        $$name->select('id');

        return $this->andWhere(['>', 'id', 0]);
    }

    /**
     * @return $this
     */
    public function dynamicStaticCall(string $class): self
    {
        $class::select('id');

        return $this->andWhere(['>', 'id', 0]);
    }

    /**
     * @return $this
     */
    public function dynamicParentCall(string $name): self
    {
        parent::$name('id');

        return $this->andWhere(['>', 'id', 0]);
    }

    /**
     * @return $this
     */
    public function callingYiiClass(): self
    {
        ActiveQuery::select('id');

        return $this->andWhere(['>', 'id', 0]);
    }

    /**
     * @return $this
     */
    public function callingMissing(): self
    {
        self::missing();

        return $this->andWhere(['>', 'id', 0]);
    }

    /**
     * @return $this
     */
    public function including(string $file): self
    {
        require $file;

        return $this->andWhere(['>', 'id', 0]);
    }

    /**
     * @return $this
     */
    public function cloning(): self
    {
        return clone $this;
    }

    /**
     * @return $this
     */
    public function creating(): self
    {
        return new static(UnclearTask::class);
    }

    /**
     * @return $this
     */
    public function finding(): self
    {
        return UnclearTask::find();
    }

    /**
     * @return $this
     */
    public function ternary(bool $isNew): self
    {
        return $isNew ? $this->andWhere(['>', 'id', 0]) : $this;
    }

    /**
     * @return $this
     */
    public function partly(bool $isNew): self
    {
        if ($isNew) {
            return $this->select('id');
        }

        return $this;
    }

    /**
     * @return $this
     */
    public function callingUnclear(): self
    {
        return $this->active()->selecting();
    }

    /**
     * @return $this
     */
    public function callingUnclearParent(): self
    {
        return parent::selectingInParent();
    }

    /**
     * @return $this
     */
    public function abstractScope(): self
    {
        throw new LogicException();
    }

    /**
     * @return $this
     */
    public function mutual(): self
    {
        return $this->mutualBack();
    }

    /**
     * @return $this
     */
    public function mutualBack(): self
    {
        return $this->mutual();
    }

    /**
     * @return $this
     */
    public function groupedWithTotals(): self
    {
        return $this->groupBy('id WITH ROLLUP');
    }

    /**
     * @return $this
     */
    public function groupedByUnknown(string $column): self
    {
        return $this->groupBy($column);
    }

    /**
     * @return $this
     */
    public function groupedByUnpacked(array $columns): self
    {
        return $this->groupBy([...$columns]);
    }

    /**
     * @return $this
     */
    public function groupedByNothing(): self
    {
        return $this->groupBy([]);
    }

    /**
     * @return $this
     */
    public function groupedByArguments(array $args): self
    {
        return $this->groupBy(...$args);
    }

    /**
     * @return $this
     */
    public function withoutReturn(): self
    {
        $this->andWhere(['>', 'id', 0]);
    }

    /**
     * @return $this
     */
    public function having($condition, $params = []): self
    {
        return parent::having($condition, $params)->select('id');
    }

    /**
     * @return $this
     */
    public function filteredHaving(): self
    {
        return $this->filterHaving(['>', 'rank', 0]);
    }
}

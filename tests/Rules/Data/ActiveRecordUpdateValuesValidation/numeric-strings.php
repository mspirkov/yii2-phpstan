<?php

namespace MSpirkov\Yii2\PHPStan\Tests\Rules\Data\ActiveRecordUpdateValuesValidation;

use MSpirkov\Yii2\PHPStan\Tests\Rules\Source\ActiveRecordUpdateValuesValidation\Customer;
use MSpirkov\Yii2\PHPStan\Tests\Rules\Source\ActiveRecordUpdateValuesValidation\MongoCustomer;

final class ValidCustomerStatusUpdate
{
    /**
     * @param numeric-string $status
     * @param numeric-string $years
     */
    public function run(string $status, string $years): void
    {
        Customer::updateAll(['status' => $status], ['id' => 5]);
        Customer::updateAll(['status' => '1'], ['id' => 5]);
        Customer::updateAllCounters(['age' => $years], ['id' => 5]);
    }
}

final class InvalidCustomerStatusUpdate
{
    /**
     * @param numeric-string $status
     * @param numeric-string[] $statuses
     */
    public function run(string $status, string $statusName, array $statuses): void
    {
        Customer::updateAll(['status' => $statusName], ['id' => 5]);
        Customer::updateAll(['status' => $statuses], ['id' => 5]);
        Customer::updateAllCounters(['age' => $statusName], ['id' => 5]);

        // MongoDB stores the value as it is, so the integer would become a string
        MongoCustomer::updateAll(['status' => $status], ['_id' => 5]);
    }
}

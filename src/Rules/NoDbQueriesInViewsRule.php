<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Rules;

use MSpirkov\Yii2\PHPStan\Analyzers\DbQueriesUsageAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ViewFileAnalyzer;
use MSpirkov\Yii2\PHPStan\Factories\ErrorFactory;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;

/**
 * Reports database access, like ActiveRecord queries and saves, `Yii::$app->db` or building a `Query`, in view files.
 *
 * @implements Rule<Node>
 *
 * @internal
 */
final class NoDbQueriesInViewsRule implements Rule
{
    private DbQueriesUsageAnalyzer $dbQueriesUsageAnalyzer;

    private ViewFileAnalyzer $viewFileAnalyzer;

    public function __construct(
        DbQueriesUsageAnalyzer $dbQueriesUsageAnalyzer,
        ViewFileAnalyzer $viewFileAnalyzer
    ) {
        $this->dbQueriesUsageAnalyzer = $dbQueriesUsageAnalyzer;
        $this->viewFileAnalyzer = $viewFileAnalyzer;
    }

    public function getNodeType(): string
    {
        return Node::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (!$this->viewFileAnalyzer->isViewFile($scope->getFile())) {
            return [];
        }

        if (!$this->dbQueriesUsageAnalyzer->isDbQueriesUsage($node, $scope)) {
            return [];
        }

        return [
            ErrorFactory::create(
                'Database queries in views are forbidden. Move queries to repositories.',
                Identifiers::NO_DB_QUERIES_IN_VIEWS
            ),
        ];
    }
}

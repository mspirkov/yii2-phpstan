<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Tools\Rector;

use InvalidArgumentException;
use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PHPStan\PhpDocParser\Ast\PhpDoc\GenericTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocTagNode;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfoFactory;
use Rector\Comments\NodeDocBlock\DocBlockUpdater;
use Rector\Contract\Rector\ConfigurableRectorInterface;
use Rector\Rector\AbstractRector;

/**
 * Marks every class `@internal`, except the classes of the public API, which it unmarks instead. The public API is
 * configured with the `publicNamespaces` option, a list of namespaces whose classes are public, and the
 * `publicClasses` option, a list of class names. Both are empty by default.
 */
final class MarkInternalClassesRector extends AbstractRector implements ConfigurableRectorInterface
{
    public const PUBLIC_NAMESPACES = 'publicNamespaces';

    public const PUBLIC_CLASSES = 'publicClasses';

    private const INTERNAL_TAG = '@internal';

    private PhpDocInfoFactory $phpDocInfoFactory;

    private DocBlockUpdater $docBlockUpdater;

    /**
     * The public namespaces, each with a trailing backslash, so that a namespace doesn't match another one it is the
     * beginning of.
     *
     * @var list<string>
     */
    private array $publicNamespacePrefixes = [];

    /** @var list<string> */
    private array $publicClasses = [];

    public function __construct(
        PhpDocInfoFactory $phpDocInfoFactory,
        DocBlockUpdater $docBlockUpdater
    ) {
        $this->phpDocInfoFactory = $phpDocInfoFactory;
        $this->docBlockUpdater = $docBlockUpdater;
    }

    /**
     * @param mixed[] $configuration
     */
    public function configure(array $configuration): void
    {
        $this->publicNamespacePrefixes = array_map(
            static fn(string $namespace): string => rtrim($namespace, '\\') . '\\',
            self::resolveStringList($configuration, self::PUBLIC_NAMESPACES)
        );

        $this->publicClasses = self::resolveStringList($configuration, self::PUBLIC_CLASSES);
    }

    public function getNodeTypes(): array
    {
        return [ClassLike::class];
    }

    /**
     * @param ClassLike $node
     */
    public function refactor(Node $node): ?Node
    {
        // An anonymous class has no name that code outside its file could use. PHPStan gives it a generated one, so
        // `getName()` doesn't return `null` for it.
        if ($node instanceof Class_ && $node->isAnonymous()) {
            return null;
        }

        $isPublic = $this->isPublic((string) $this->getName($node));
        $phpDocInfo = $this->phpDocInfoFactory->createFromNodeOrEmpty($node);

        // A class outside the public API that has the tag, or a public one that doesn't, is already right
        if ($phpDocInfo->hasByName(self::INTERNAL_TAG) !== $isPublic) {
            return null;
        }

        if ($isPublic) {
            $phpDocInfo->removeByName(self::INTERNAL_TAG);
        } else {
            $phpDocInfo->addPhpDocTagNode(new PhpDocTagNode(self::INTERNAL_TAG, new GenericTagValueNode('')));
        }

        $this->docBlockUpdater->updateRefactoredNodeWithPhpDocInfo($node);

        return $node;
    }

    /**
     * @param mixed[] $configuration
     *
     * @return list<string>
     */
    private static function resolveStringList(array $configuration, string $option): array
    {
        $values = $configuration[$option] ?? [];
        if (!is_array($values)) {
            throw new InvalidArgumentException(sprintf(
                'The "%s" configuration must be an array, got "%s".',
                $option,
                gettype($values)
            ));
        }

        $strings = [];
        foreach ($values as $value) {
            if (!is_string($value)) {
                throw new InvalidArgumentException(sprintf(
                    'The "%s" configuration must contain only strings, got "%s".',
                    $option,
                    gettype($value)
                ));
            }

            $strings[] = $value;
        }

        return $strings;
    }

    private function isPublic(string $className): bool
    {
        foreach ($this->publicNamespacePrefixes as $namespacePrefix) {
            if (strncmp($className, $namespacePrefix, strlen($namespacePrefix)) === 0) {
                return true;
            }
        }

        return in_array($className, $this->publicClasses, true);
    }
}

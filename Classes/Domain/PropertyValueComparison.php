<?php

declare(strict_types=1);

namespace Shel\Neos\Mcp\Domain;

use Neos\ContentRepository\Domain\Model\Node;
use Neos\Flow\Annotations as Flow;

/**
 * Whether a write would change anything at all.
 *
 * The content repository materializes a node into the workspace before it compares the value that
 * is written with the value that is there - the early return of Node::setProperty() comes after
 * the materialization. A write of a value the node already has therefore leaves a row behind that
 * carries no difference to the version it is based on: the same content, a new modification time.
 *
 * A reviewer sees that as a change they cannot read, and a publish carries the noise into the
 * workspace they work in. The comparison is therefore made before the write: a value that is
 * already there is not written at all, and the node stays what it was.
 *
 * The values are compared by what they mean and not by their identity: a date is the moment it
 * stands for, an asset is the asset it names, a reference is the node it points to. A value that
 * cannot be compared with certainty counts as a difference - a write that is skipped although it
 * would have changed something is lost work.
 */
#[Flow\Proxy(false)]
class PropertyValueComparison
{
    /**
     * Whether writing the given value to the node would leave the node as it is.
     *
     * @param mixed $value The value in the shape it is written in: the converted value of a
     *                     property, the identifier of a reference.
     */
    public function carriesNoDifference(Node $node, string $propertyName, mixed $value): bool
    {
        if (!$node->hasProperty($propertyName)) {
            // A property that is not there holds nothing: writing null would only add an
            // empty property to the node.
            return $value === null;
        }

        // The identifiers of the references, so that a reference is compared with the node it
        // points to and not with the object that resolves it.
        return $this->areEqual($node->getProperty($propertyName, true), $value);
    }

    /**
     * Whether two values are the same.
     */
    public function areEqual(mixed $currentValue, mixed $value): bool
    {
        if ($currentValue === null || $value === null) {
            return $currentValue === $value;
        }
        if ($currentValue instanceof \DateTimeInterface || $value instanceof \DateTimeInterface) {
            return $currentValue instanceof \DateTimeInterface
                && $value instanceof \DateTimeInterface
                && $currentValue->format('U.u') === $value->format('U.u');
        }
        if (\is_array($currentValue) && \is_array($value)) {
            if (\count($currentValue) !== \count($value)) {
                return false;
            }
            foreach ($currentValue as $key => $entry) {
                if (!\array_key_exists($key, $value) || !$this->areEqual($entry, $value[$key])) {
                    return false;
                }
            }

            return true;
        }
        if (\is_object($currentValue) && \is_object($value)) {
            if ($currentValue === $value) {
                return true;
            }
            if ($currentValue::class !== $value::class) {
                return false;
            }
            if (\method_exists($currentValue, 'getIdentifier') && \method_exists($value, 'getIdentifier')) {
                return $currentValue->getIdentifier() === $value->getIdentifier();
            }

            return false;
        }
        if (\is_object($currentValue) || \is_object($value)) {
            return false;
        }

        return $currentValue === $value;
    }
}

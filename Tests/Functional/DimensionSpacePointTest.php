<?php

declare(strict_types=1);

namespace Shel\Neos\Mcp\Tests\Functional;

use Shel\Neos\Mcp\Domain\AgentWorkspaceCapabilities;
use Shel\Neos\Mcp\Domain\ContentRepositoryStructureCapabilities;
use Shel\Neos\Mcp\Domain\ContentRepositoryWritingCapabilities;
use Shel\Neos\Mcp\Domain\SharedWorkspaceRemovalCapabilities;

/**
 * A dimension space point this installation does not allow has to be answered, not thrown.
 *
 * The write tools resolve the point before they do anything, so a point that is missing or
 * names a value the installation does not have is a mistake of the caller - and the tool has
 * to say so, with the points that would work. While the point was resolved outside the guard
 * of the tool, the exception ended the call instead: the agent received a generic error, and
 * the log of the server showed nothing but "Unhandled error during tool execution".
 */
class DimensionSpacePointTest extends AgentTestCase
{
    public function testAWriteWithAPointThatIsNotAllowedIsAnswered(): void
    {
        $point = $this->pointThatIsNotAllowed();

        $capabilities = $this->capability(ContentRepositoryWritingCapabilities::class);
        $result = $capabilities->setNodeProperties([
            'nodeAggregateId' => 'a-node-that-does-not-exist',
            'originDimensionSpacePoint' => $point,
            'propertyValues' => ['title' => 'A title'],
        ]);

        $message = (string)($result['structuredContent']['message'] ?? '');
        self::assertFalse($result['structuredContent']['success'] ?? true, 'A write with a point that is not allowed does not succeed.');
        self::assertStringContainsString('The dimension space points this installation allows are:', $message, 'The message names the points that would work.');
        self::assertStringContainsString('Call the dimensionspace tool', $message);
    }

    public function testAWriteWithoutAPointIsAnswered(): void
    {
        $this->skipWithoutContentDimensions();

        $capabilities = $this->capability(ContentRepositoryWritingCapabilities::class);
        $result = $capabilities->setNodeProperties([
            'nodeAggregateId' => 'a-node-that-does-not-exist',
            'originDimensionSpacePoint' => [],
            'propertyValues' => ['title' => 'A title'],
        ]);

        $message = (string)($result['structuredContent']['message'] ?? '');
        self::assertFalse($result['structuredContent']['success'] ?? true, 'A write without a point does not succeed.');
        self::assertStringContainsString('incomplete', $message, 'The message says that the point does not cover every dimension.');
        self::assertStringContainsString('The dimension space points this installation allows are:', $message);
    }

    public function testABulkWriteReportsACommandWithAPointThatIsNotAllowed(): void
    {
        $point = $this->pointThatIsNotAllowed();

        $capabilities = $this->capability(ContentRepositoryWritingCapabilities::class);
        $result = $capabilities->bulkWriting([
            [
                'type' => 'SetNodeProperties',
                'nodeAggregateId' => 'a-node-that-does-not-exist',
                'originDimensionSpacePoint' => $point,
                'propertyValues' => ['title' => 'A title'],
            ],
        ]);

        self::assertSame(1, $result['failureCount'] ?? 0, 'The command with the point that is not allowed fails.');
        self::assertSame(0, $result['successCount'] ?? -1, 'No command succeeded.');
        $message = (string)($result['results'][0]['message'] ?? '');
        self::assertStringContainsString('The dimension space points this installation allows are:', $message);
    }

    public function testTheMoveIsAnsweredAPointThatIsNotAllowed(): void
    {
        $point = $this->pointThatIsNotAllowed();

        $capabilities = $this->capability(ContentRepositoryStructureCapabilities::class);
        $result = $capabilities->moveNode([
            'nodeAggregateId' => 'a-node-that-does-not-exist',
            'newParentNodeAggregateId' => 'another-node-that-does-not-exist',
            'originDimensionSpacePoint' => $point,
        ]);

        $message = (string)($result['structuredContent']['message'] ?? '');
        self::assertFalse($result['structuredContent']['success'] ?? true, 'The move with a point that is not allowed does not succeed.');
        self::assertStringContainsString('The dimension space points this installation allows are:', $message);
    }

    public function testTheRemovalOfANodeIsAnsweredAPointThatIsMissing(): void
    {
        $this->skipWithoutContentDimensions();

        $capabilities = $this->capability(AgentWorkspaceCapabilities::class);
        $result = $capabilities->removeNode(['a-node-that-does-not-exist']);

        self::assertSame(0, $result['removedCount'] ?? -1, 'Nothing was removed.');
        self::assertFalse($result['results'][0]['success'] ?? true, 'The removal is reported as failed.');
        $message = (string)($result['results'][0]['message'] ?? '');
        self::assertStringContainsString('incomplete', $message);
        self::assertStringContainsString('The dimension space points this installation allows are:', $message);
    }

    public function testTheRevertOfAChangeIsAnsweredAPointThatIsMissing(): void
    {
        $this->skipWithoutContentDimensions();

        $capabilities = $this->capability(AgentWorkspaceCapabilities::class);
        $result = $capabilities->discardChanges(['a-node-that-does-not-exist']);

        self::assertFalse($result['results'][0]['success'] ?? true, 'The revert is reported as failed.');
        $message = (string)($result['results'][0]['message'] ?? '');
        self::assertStringContainsString('incomplete', $message);
        self::assertStringContainsString('The dimension space points this installation allows are:', $message);
    }

    public function testTheRemovalFromTheSharedWorkspaceIsAnsweredAPointThatIsMissing(): void
    {
        $this->skipWithoutContentDimensions();

        $capabilities = $this->capability(SharedWorkspaceRemovalCapabilities::class);
        $result = $capabilities->removeFromSharedWorkspace(['a-node-that-does-not-exist']);

        self::assertSame(0, $result['removedCount'] ?? -1, 'Nothing was removed.');
        self::assertFalse($result['results'][0]['success'] ?? true, 'The removal is reported as failed.');
        $message = (string)($result['results'][0]['message'] ?? '');
        self::assertStringContainsString('incomplete', $message);
        self::assertStringContainsString('The dimension space points this installation allows are:', $message);
    }

    /**
     * A point that this installation does not allow.
     *
     * The dimension is the one of the installation the tests run in - a dimension that does not
     * exist there would be reported as an unknown dimension instead, which is a different
     * mistake. An installation without content dimensions has none, and a point that names a
     * dimension of its own is refused there as well: the answer the tool gives is the same
     * either way, and it names the points that would work.
     *
     * @return array<string,string>
     */
    protected function pointThatIsNotAllowed(): array
    {
        $point = $this->dimensionSpacePoint();
        $dimensionName = $point === [] ? 'language' : (string)\array_key_first($point);

        return [$dimensionName => 'not-a-value-this-installation-has'];
    }

    /**
     * The tests of a missing point need an installation with content dimensions: without them
     * the empty point is the only point there is, and it is a valid one.
     */
    protected function skipWithoutContentDimensions(): void
    {
        if ($this->dimensionSpacePoint() === []) {
            self::markTestSkipped('The installation of the tests has no content dimensions, so the empty point is a valid one.');
        }
    }
}

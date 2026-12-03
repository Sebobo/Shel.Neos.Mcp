<?php

declare(strict_types=1);

namespace Shel\Neos\Mcp\Tests\Functional;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Shel\Neos\Mcp\Domain\ContentRepositoryReadingCapabilities;
use Shel\Neos\Mcp\Domain\SharedWorkspaceReadingCapabilities;

/**
 * The two workspaces report the same shape.
 *
 * The agent works in its own workspace and hands its work over to the shared review workspace,
 * and it asks both of them the same questions: which content collection of a document holds
 * which content. The two read tools that answer that - the subtree and the path of a node -
 * have to behave the same in both workspaces, otherwise an agent has to learn two shapes.
 */
class ReadingCapabilitiesTest extends AgentTestCase
{
    public function testTheOwnWorkspaceReportsThePathOfANode(): void
    {
        $capabilities = $this->capability(ContentRepositoryReadingCapabilities::class);
        $result = $capabilities->findChildren(
            $this->siteRootAggregateId(),
            'Neos.Neos:Document',
            '*',
            10,
            [],
            $this->dimensionSpacePoint(),
        );

        self::assertGreaterThan(0, $result['returnedCount'] ?? 0, 'The agent reads its own workspace.');

        $nodes = \json_decode((string)$result['text'], true);
        self::assertIsArray($nodes);
        self::assertArrayHasKey('path', $nodes[0], 'A node carries its path: it is what tells which collection it belongs to.');
        self::assertSame('/sites/' . $this->siteNodeName . '/home', $nodes[0]['path']);
    }

    public function testTheSharedWorkspaceReportsThePathOfANode(): void
    {
        $capabilities = $this->capability(SharedWorkspaceReadingCapabilities::class);
        $result = $capabilities->findChildrenInSharedWorkspace(
            $this->siteRootAggregateId(),
            $this->dimensionSpacePoint(),
            'Neos.Neos:Document',
            '*',
            10,
            [],
        );

        self::assertGreaterThan(0, $result['returnedCount'] ?? 0, 'The agent reads the shared review workspace.');
        self::assertArrayHasKey('path', $result['nodes'][0], 'A node carries its path: it is what tells which collection it belongs to.');
        self::assertSame('/sites/' . $this->siteNodeName . '/home', $result['nodes'][0]['path']);
    }

    public function testTheSharedWorkspaceReturnsTheHierarchyOfANode(): void
    {
        $document = $this->documentIn($this->reviewWorkspace);
        self::assertInstanceOf(NodeInterface::class, $document);

        $capabilities = $this->capability(SharedWorkspaceReadingCapabilities::class);
        $result = $capabilities->findSubtreeInSharedWorkspace(
            $document->getIdentifier(),
            '*',
            2,
            '*',
            200,
            [],
            $this->dimensionSpacePoint(),
        );

        self::assertArrayNotHasKey('success', $result, 'The read succeeds: ' . (string)($result['message'] ?? ''));

        $subtree = $result['subtree'];
        self::assertIsArray($subtree);
        self::assertSame(0, $subtree['level'], 'The tree starts at the node the read was asked for.');
        self::assertSame($document->getIdentifier(), $subtree['node']['aggregateId']);

        // The content collection of the document is a child of the document - that is the
        // relation the agent needs to tell which collection holds which content.
        self::assertCount(1, $subtree['children']);
        self::assertSame('Neos.Neos:ContentCollection', (string)$subtree['children'][0]['node']['nodeTypeName']);
    }

    public function testTheOwnWorkspaceReturnsTheHierarchyOfANode(): void
    {
        $document = $this->documentIn($this->agentWorkspace);
        self::assertInstanceOf(NodeInterface::class, $document);

        $capabilities = $this->capability(ContentRepositoryReadingCapabilities::class);
        $result = $capabilities->findSubtree(
            $document->getIdentifier(),
            '*',
            2,
            '*',
            200,
            [],
            $this->dimensionSpacePoint(),
        );

        self::assertArrayNotHasKey('success', $result, 'The read succeeds: ' . (string)($result['message'] ?? ''));

        $subtree = \json_decode((string)$result['text'], true);
        self::assertIsArray($subtree);
        self::assertSame(0, $subtree['level'], 'The tree starts at the node the read was asked for.');
        self::assertCount(1, $subtree['children']);
        self::assertSame('Neos.Neos:ContentCollection', $subtree['children'][0]['node']['nodeTypeName']);
    }

    /**
     * The aggregate id of the root node of the site of the tests.
     */
    protected function siteRootAggregateId(): string
    {
        $context = $this->contextFactory->create([
            'workspaceName' => $this->agentWorkspace->getName(),
            'dimensions' => $this->dimensions(),
        ]);
        $siteNode = $context->getNode('/sites/' . $this->siteNodeName);
        self::assertInstanceOf(NodeInterface::class, $siteNode);

        return $siteNode->getIdentifier();
    }
}

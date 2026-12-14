<?php

declare(strict_types=1);

namespace Shel\Neos\Mcp\Tests\Functional;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\ContentRepository\Domain\Service\PublishingServiceInterface;
use Shel\Neos\Mcp\Domain\ContentRepositoryWritingCapabilities;

/**
 * A write of a value the node already has.
 *
 * The content repository materializes a node into the workspace before it compares the value that
 * is written with the value that is there, so the write used to leave a row behind that carried no
 * difference to the version the node was based on. A reviewer sees such a change as a change they
 * cannot read, and a publish carries the noise into the workspace they work in.
 */
class UnchangedWriteTest extends AgentTestCase
{
    /**
     * The document type with a date and a reference.
     */
    protected const DATED_DOCUMENT_NODE_TYPE = 'Shel.Neos.Mcp:Testing:Document.Dated';

    /**
     * The date the dated document of the tests carries.
     */
    protected const PUBLISHED_ON = '2024-01-15T10:00:00+00:00';

    public function testWritingTheSameValueChangesNothing(): void
    {
        $document = $this->documentIn($this->agentWorkspace);
        self::assertInstanceOf(NodeInterface::class, $document);

        $this->writeProperties($document->getIdentifier(), ['title' => 'Home']);

        self::assertSame(
            0,
            $this->unpublishedCount(),
            'A write of the value the node already has changes nothing.'
        );
    }

    public function testWritingADifferentValueChangesTheNode(): void
    {
        $document = $this->documentIn($this->agentWorkspace);
        self::assertInstanceOf(NodeInterface::class, $document);

        $this->writeProperties($document->getIdentifier(), ['title' => 'Startseite']);

        self::assertSame(
            1,
            $this->unpublishedCount(),
            'A write of a different value changes the node.'
        );
    }

    public function testWritingTheSameDateChangesNothing(): void
    {
        $document = $this->createDatedDocumentInLiveWorkspace();

        $this->writeProperties($document->getIdentifier(), ['publishedOn' => self::PUBLISHED_ON]);

        self::assertSame(
            0,
            $this->unpublishedCount(),
            'A write of the date the node already has changes nothing.'
        );
    }

    public function testWritingADifferentDateChangesTheNode(): void
    {
        $document = $this->createDatedDocumentInLiveWorkspace();

        $this->writeProperties($document->getIdentifier(), ['publishedOn' => '2025-02-20T08:30:00+00:00']);

        self::assertSame(
            1,
            $this->unpublishedCount(),
            'A write of a different date changes the node.'
        );
    }

    public function testWritingTheSameReferenceChangesNothing(): void
    {
        $document = $this->createDatedDocumentInLiveWorkspace();

        $this->writeReferences($document->getIdentifier(), [
            'relatedDocument' => $this->relatedDocumentId(),
        ]);

        self::assertSame(
            0,
            $this->unpublishedCount(),
            'A write of the reference the node already has changes nothing.'
        );
    }

    public function testWritingADifferentReferenceChangesTheNode(): void
    {
        $document = $this->createDatedDocumentInLiveWorkspace();

        $this->writeReferences($document->getIdentifier(), [
            'relatedDocument' => $document->getIdentifier(),
        ]);

        self::assertSame(
            1,
            $this->unpublishedCount(),
            'A write of a different reference changes the node.'
        );
    }

    public function testWritingTheSameVisibilityChangesNothing(): void
    {
        $document = $this->documentIn($this->agentWorkspace);
        self::assertInstanceOf(NodeInterface::class, $document);

        $this->writeProperties($document->getIdentifier(), ['hidden' => false]);

        self::assertSame(
            0,
            $this->unpublishedCount(),
            'A write of the visibility the node already has changes nothing.'
        );
    }

    public function testWritingTheSameVisibilityDateChangesNothing(): void
    {
        $document = $this->createDatedDocumentInLiveWorkspace();

        $this->writeProperties($document->getIdentifier(), [
            'hiddenBeforeDateTime' => self::PUBLISHED_ON,
        ]);

        self::assertSame(
            0,
            $this->unpublishedCount(),
            'A write of the visibility date the node already has changes nothing.'
        );
    }

    /**
     * The number of unpublished changes in the workspace of the agent.
     */
    protected function unpublishedCount(): int
    {
        return $this->getObject(PublishingServiceInterface::class)->getUnpublishedNodesCount($this->agentWorkspace);
    }

    /**
     * Writes the given property values with the write capability of the agent.
     *
     * @param array<string,mixed> $propertyValues
     */
    protected function writeProperties(string $nodeAggregateId, array $propertyValues): void
    {
        $capabilities = $this->capability(ContentRepositoryWritingCapabilities::class);
        $result = $capabilities->setNodeProperties([
            'nodeAggregateId' => $nodeAggregateId,
            'originDimensionSpacePoint' => $this->dimensionSpacePoint(),
            'propertyValues' => $propertyValues,
        ]);

        self::assertTrue(
            $result['structuredContent']['success'] ?? false,
            'The agent writes: ' . (string)($result['structuredContent']['message'] ?? '')
        );
        $this->persistenceManager->persistAll();
    }

    /**
     * Writes the given references with the write capability of the agent.
     *
     * @param array<string,mixed> $references
     */
    protected function writeReferences(string $nodeAggregateId, array $references): void
    {
        $capabilities = $this->capability(ContentRepositoryWritingCapabilities::class);
        $result = $capabilities->setNodeReferences([
            'nodeAggregateId' => $nodeAggregateId,
            'originDimensionSpacePoint' => $this->dimensionSpacePoint(),
            'references' => $references,
        ]);

        self::assertTrue(
            $result['structuredContent']['success'] ?? false,
            'The agent writes: ' . (string)($result['structuredContent']['message'] ?? '')
        );
        $this->persistenceManager->persistAll();
    }

    /**
     * A document with a date and a reference, in the live workspace.
     *
     * The document is created in the published version, because that is the version the agent
     * workspace inherits and writes against.
     */
    protected function createDatedDocumentInLiveWorkspace(): NodeInterface
    {
        $document = null;
        $this->securityContext->withoutAuthorizationChecks(function () use (&$document): void {
            $context = $this->contextFactory->create([
                'workspaceName' => 'live',
                'dimensions' => $this->dimensions(),
                'currentSite' => $this->site,
            ]);
            $siteNode = $context->getNode('/sites/' . $this->siteNodeName);
            self::assertInstanceOf(NodeInterface::class, $siteNode);

            $document = $siteNode->createNode(
                'dated',
                $this->nodeTypeManager->getNodeType(self::DATED_DOCUMENT_NODE_TYPE)
            );
            $document->setProperty('title', 'Dated');
            $document->setProperty('publishedOn', new \DateTime(self::PUBLISHED_ON));
            $document->setProperty('relatedDocument', $this->relatedDocumentId());
            $document->setHiddenBeforeDateTime(new \DateTime(self::PUBLISHED_ON));
        });
        $this->persistenceManager->persistAll();
        self::assertInstanceOf(NodeInterface::class, $document);

        return $document;
    }

    /**
     * The identifier of the document the dated document of the tests points to.
     */
    protected function relatedDocumentId(): string
    {
        $document = $this->documentIn($this->agentWorkspace);
        self::assertInstanceOf(NodeInterface::class, $document);

        return $document->getIdentifier();
    }
}

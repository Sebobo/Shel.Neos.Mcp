<?php

declare(strict_types=1);

namespace Shel\Neos\Mcp\Tests\Functional;

use Neos\ContentRepository\Domain\Model\Workspace;
use Neos\ContentRepository\Domain\Service\PublishingServiceInterface;
use Neos\Flow\ObjectManagement\ObjectManagerInterface;
use Shel\Neos\Mcp\Domain\AgentWorkspaceAccessService;
use Shel\Neos\Mcp\Domain\AgentWorkspaceResolver;
use Shel\Neos\Mcp\Domain\SharedWorkspaceContextFactory;
use Shel\Neos\Mcp\Domain\WorkspaceListingCapabilities;
use Shel\Neos\Mcp\Tests\Functional\Double\WorkspaceSharingLookupWithoutModule;

/**
 * The workspaces the agent may see, and the ones it may work in.
 *
 * The listing is what the agent knows about the workspaces of an installation: it has to name
 * the workspaces it may base its own workspace on, and it has to keep the personal workspaces of
 * the other users apart - not because they are secret, but because their content is closed.
 */
class AgentWorkspaceListingTest extends AgentTestCase
{
    public function testTheListingNamesTheWorkspacesOfTheAgent(): void
    {
        $result = $this->listWorkspaces();

        self::assertSame(
            $this->agentWorkspace->getName(),
            $result['workspace'],
            'The own workspace of the agent.'
        );
        self::assertSame('shared-review', $result['baseWorkspace'], 'The own workspace is based on the review workspace.');
        self::assertSame('shared-review', $result['publishTarget'], 'A publish lands in the workspace it is based on.');
        self::assertSame('shared-review', $result['sharedReviewWorkspace']);
        self::assertNull($result['currentTopicWorkspace'], 'The agent does not work on a topic.');
    }

    public function testTheListingHoldsTheSharedReviewWorkspace(): void
    {
        $entry = $this->entry('shared-review');

        self::assertSame('shared-review', $entry['type']);
        self::assertTrue($entry['mayWorkIn'], 'The agent may base its own workspace on the review workspace.');
        self::assertTrue($entry['readable']);
    }

    public function testTheListingHoldsATopicWorkspaceOfTheSharedReviewWorkspace(): void
    {
        $topicWorkspace = new Workspace('shared-review-topic', $this->reviewWorkspace);
        $topicWorkspace->setTitle('A topic');
        $this->workspaceRepository->add($topicWorkspace);
        $this->persistenceManager->persistAll();

        $entry = $this->entry('shared-review-topic');

        self::assertSame('topic', $entry['type']);
        self::assertSame('A topic', $entry['title']);
        self::assertTrue($entry['mayWorkIn'], 'A topic workspace is a branch of the review workspace.');
    }

    public function testTheListingHoldsTheOwnWorkspaceAsAPersonalOne(): void
    {
        $entry = $this->entry($this->agentWorkspace->getName());

        self::assertNotNull($entry, 'The own workspace of the agent is in the list.');
        self::assertSame('personal', $entry['type']);
        self::assertTrue($entry['readable'], 'The agent reads its own workspace.');
        self::assertFalse($entry['mayWorkIn'], 'The agent already works in it.');
    }

    public function testTheListingDoesNotHoldTheLiveWorkspace(): void
    {
        self::assertNull(
            $this->entry('live'),
            'A human publishes the live workspace, so the agent does not see it.'
        );
    }

    public function testTheListingDoesNotHoldThePersonalWorkspaceOfAnotherUser(): void
    {
        self::assertNull(
            $this->entry($this->otherUserWorkspace->getName()),
            'The personal workspace of another user has an owner and is not shared with the agent.'
        );
    }

    public function testTheListingHoldsAPersonalWorkspaceWithoutAnOwnerAsUnreadable(): void
    {
        // A personal workspace whose owner was lost: it is shared with every editor, so it is
        // in the list - but its content stays closed.
        $legacyWorkspace = new Workspace('user-legacy', $this->liveWorkspace);
        $this->workspaceRepository->add($legacyWorkspace);
        $this->persistenceManager->persistAll();

        $entry = $this->entry('user-legacy');

        self::assertNotNull($entry, 'A workspace without an owner is shared with every editor.');
        self::assertSame('personal', $entry['type']);
        self::assertFalse($entry['readable'], 'Its content is closed: the privilege is granted to nobody.');
        self::assertFalse($entry['mayWorkIn']);
    }

    public function testTheListingCarriesTheTitleAndTheDescription(): void
    {
        $this->reviewWorkspace->setDescription('The workspace the humans review.');
        $this->workspaceRepository->update($this->reviewWorkspace);
        $this->persistenceManager->persistAll();

        $entry = $this->entry('shared-review');

        self::assertSame('The workspace the humans review.', $entry['description']);
        self::assertIsString($entry['title']);
    }

    public function testWithoutTheWorkspaceModuleTheSharingIsUnknown(): void
    {
        $accessService = $this->accessServiceWithoutTheWorkspaceModule();

        self::assertFalse(
            $accessService->isSharingKnown(),
            'Without the workspace module the sharing of a private workspace cannot be found out.'
        );

        $described = [];
        foreach ($accessService->getVisibleWorkspaces() as $workspace) {
            $described[$workspace->getName()] = $accessService->describe($workspace);
        }

        self::assertArrayHasKey('shared-review', $described, 'The listing itself still works without the module.');
        self::assertNull(
            $described['shared-review']['sharedWithUser'],
            'The check is switched off instead of answered wrongly.'
        );
    }

    /**
     * The listing of the workspaces.
     *
     * @return array<string,mixed>
     */
    private function listWorkspaces(): array
    {
        $capability = $this->capability(WorkspaceListingCapabilities::class);

        return $capability->listWorkspaces();
    }

    /**
     * The access service of an installation without the workspace module.
     */
    private function accessServiceWithoutTheWorkspaceModule(): AgentWorkspaceAccessService
    {
        return new AgentWorkspaceAccessService(
            $this->workspaceRepository,
            $this->getObject(AgentWorkspaceResolver::class),
            $this->getObject(SharedWorkspaceContextFactory::class),
            $this->persistenceManager,
            $this->neosUserService,
            $this->getObject(PublishingServiceInterface::class),
            new WorkspaceSharingLookupWithoutModule($this->getObject(ObjectManagerInterface::class)),
        );
    }

    /**
     * The entry of a workspace in the listing, or NULL when it is not in it.
     *
     * @return array<string,mixed>|null
     */
    private function entry(string $workspaceName): ?array
    {
        $result = $this->listWorkspaces();

        foreach ($result['workspaces'] as $entry) {
            if ($entry['name'] === $workspaceName) {
                return $entry;
            }
        }

        return null;
    }
}

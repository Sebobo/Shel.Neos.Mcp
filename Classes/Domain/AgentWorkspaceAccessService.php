<?php

declare(strict_types=1);

namespace Shel\Neos\Mcp\Domain;

use Neos\ContentRepository\Domain\Model\Workspace;
use Neos\ContentRepository\Domain\Repository\WorkspaceRepository;
use Neos\ContentRepository\Domain\Service\PublishingServiceInterface;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\Flow\Security\Account;
use Neos\Neos\Domain\Model\User;
use Neos\Neos\Domain\Service\UserService;

/**
 * What the agent may see of the workspaces of an installation, and which of them it may work in.
 *
 * Visibility follows the rule of the workspace module, so that the agent sees what the human
 * who reviews its work sees: the internal workspaces - the shared review workspace and the topic
 * workspaces are internal workspaces - and the workspaces of the Neos user the agent works as.
 * The private workspaces that the user has been given access to are visible as well, but only
 * when the workspace module is installed: without it the sharing cannot be found out, and the
 * check is switched off instead of being answered wrongly. The live workspace is never part of
 * the list: a human publishes it.
 *
 * The identity the rule is checked against is the assigned Neos user, not the current account.
 * The agent authenticates with a token, so the current account has no Neos user of its own, and
 * a check against it would come out wrong in every case: the agent would not even see its own
 * personal workspace.
 *
 * Working in a workspace means basing the agent's own workspace on it, which is what the rebase
 * does. That rule lives here as well, so that the listing and the rebase cannot drift apart.
 */
#[Flow\Scope('singleton')]
class AgentWorkspaceAccessService
{
    public function __construct(
        protected WorkspaceRepository $workspaceRepository,
        protected AgentWorkspaceResolver $agentWorkspaceResolver,
        protected SharedWorkspaceContextFactory $sharedWorkspaceContextFactory,
        protected PersistenceManagerInterface $persistenceManager,
        protected UserService $userService,
        protected PublishingServiceInterface $publishingService,
        protected WorkspaceSharingLookup $workspaceSharingLookup,
    ) {
    }

    /**
     * The names of the workspaces shared with the agent's user, or NULL when they are not known.
     *
     * @var list<string>|null
     */
    private ?array $sharedWorkspaceNames = null;

    /**
     * Whether the shared workspaces have been looked up already.
     */
    private bool $sharedWorkspaceNamesResolved = false;

    /**
     * Every workspace the agent may see, sorted by name.
     *
     * @return Workspace[]
     */
    public function getVisibleWorkspaces(): array
    {
        $visibleWorkspaces = [];
        foreach ($this->workspaceRepository->findAll() as $workspace) {
            if ($this->isVisible($workspace)) {
                $visibleWorkspaces[] = $workspace;
            }
        }

        \usort(
            $visibleWorkspaces,
            static fn (Workspace $left, Workspace $right): int => \strcmp($left->getName(), $right->getName())
        );

        return $visibleWorkspaces;
    }

    /**
     * Whether the agent may see the given workspace at all.
     */
    public function isVisible(Workspace $workspace): bool
    {
        if ($workspace->getName() === SharedWorkspaceContextFactory::LIVE_WORKSPACE) {
            return false;
        }

        // A workspace without an owner is shared with every editor: the shared review workspace
        // and the topic workspaces are internal workspaces, and a workspace without a base
        // workspace is public.
        if ($workspace->getOwner() === null) {
            return true;
        }

        if ($this->isOwnedByTheAssignedUser($workspace)) {
            return true;
        }

        return $this->isSharedWithTheAssignedUser($workspace) === true;
    }

    /**
     * Whether the workspaces shared with the agent's user are known in this installation.
     *
     * They are only known when the workspace module is installed. Without it the private
     * workspaces that the user has been given access to stay out of the list, and the agent is
     * told that the list may be incomplete.
     */
    public function isSharingKnown(): bool
    {
        return $this->workspaceSharingLookup->isAvailable();
    }

    /**
     * Whether the agent may base its own workspace on the given workspace.
     */
    public function mayWorkIn(Workspace $workspace): bool
    {
        if ($workspace->getName() === SharedWorkspaceContextFactory::LIVE_WORKSPACE) {
            return false;
        }

        if ($workspace->getName() === $this->agentWorkspaceResolver->getWorkspaceName()) {
            return false;
        }

        $sharedWorkspaceName = $this->sharedWorkspaceName();
        if ($sharedWorkspaceName === null) {
            return false;
        }

        if ($workspace->getName() === $sharedWorkspaceName) {
            return true;
        }

        return $this->isTopicWorkspaceOf($sharedWorkspaceName, $workspace);
    }

    /**
     * Why the agent may or may not work in the given workspace.
     */
    public function workInReason(Workspace $workspace): string
    {
        if ($workspace->getName() === SharedWorkspaceContextFactory::LIVE_WORKSPACE) {
            return 'The live workspace: a human publishes it, the agent never works in it.';
        }

        if ($workspace->getName() === $this->agentWorkspaceResolver->getWorkspaceName()) {
            return 'Your own personal workspace: you already work in it.';
        }

        $sharedWorkspaceName = $this->sharedWorkspaceName();
        if ($sharedWorkspaceName !== null) {
            if ($workspace->getName() === $sharedWorkspaceName) {
                return 'The shared review workspace: you may base your own workspace on it, and your work is handed'
                    . ' over there.';
            }

            if ($this->isTopicWorkspaceOf($sharedWorkspaceName, $workspace)) {
                return 'A topic workspace of the shared review workspace: you may base your own workspace on it.';
            }
        }

        return \sprintf(
            'Not part of the review chain: you may only base your own workspace on the shared review workspace "%s"'
            . ' or on one of its topic workspaces.',
            $sharedWorkspaceName ?? '(not configured)'
        );
    }

    /**
     * Throws when the agent may not base its own workspace on the given workspace.
     */
    public function assertMayBaseOn(Workspace $targetWorkspace, Workspace $ownWorkspace): void
    {
        if ($targetWorkspace->getName() === $ownWorkspace->getName()) {
            throw new \RuntimeException('Your own workspace cannot be based on itself.');
        }

        if ($targetWorkspace->getName() === SharedWorkspaceContextFactory::LIVE_WORKSPACE) {
            throw new \RuntimeException(
                'Your own workspace cannot be based on "live": the agent never works on the live workspace, a human'
                . ' publishes it.'
            );
        }

        $sharedWorkspaceName = $this->sharedWorkspaceContextFactory->getSharedWorkspaceName();
        if ($targetWorkspace->getName() !== $sharedWorkspaceName
            && !$this->isTopicWorkspaceOf($sharedWorkspaceName, $targetWorkspace)) {
            throw new \RuntimeException(\sprintf(
                'Your own workspace can only be based on the shared review workspace "%s" or on one of its topic'
                . ' workspaces - "%s" is neither.',
                $sharedWorkspaceName,
                $targetWorkspace->getName()
            ));
        }
    }

    /**
     * Describes a workspace for the listing.
     *
     * @return array<string,mixed>
     */
    public function describe(Workspace $workspace, bool $includeChangeCounts = false): array
    {
        $described = [
            'name' => $workspace->getName(),
            'title' => $workspace->getTitle(),
            'description' => $workspace->getDescription(),
            'type' => $this->typeOf($workspace),
            'baseWorkspace' => $workspace->getBaseWorkspace()?->getName(),
            'owner' => $this->ownerName($workspace),
            'readable' => $this->isReadable($workspace),
            'sharedWithUser' => $this->isSharedWithTheAssignedUser($workspace),
            'mayWorkIn' => $this->mayWorkIn($workspace),
            'reason' => $this->workInReason($workspace),
        ];

        if ($includeChangeCounts) {
            $described['unpublishedChanges'] = $this->publishingService->getUnpublishedNodesCount($workspace);
        }

        return $described;
    }

    /**
     * The kind of the workspace: what it is for the agent.
     */
    private function typeOf(Workspace $workspace): string
    {
        $sharedWorkspaceName = $this->sharedWorkspaceName();
        if ($sharedWorkspaceName !== null && $workspace->getName() === $sharedWorkspaceName) {
            return 'shared-review';
        }

        // The personal workspace of the agent is based on the shared review workspace, so the
        // personal check has to come before the topic check.
        if ($workspace->isPersonalWorkspace()) {
            return 'personal';
        }

        if ($sharedWorkspaceName !== null && $this->isTopicWorkspaceOf($sharedWorkspaceName, $workspace)) {
            return 'topic';
        }

        if ($workspace->getOwner() !== null) {
            return 'private';
        }

        return 'internal';
    }

    /**
     * Whether the agent may read the content of the workspace.
     *
     * The content of the personal workspace of another user is closed: the privilege that would
     * allow it is granted to nobody - not to an administrator, not to an editor. Such a
     * workspace is only in the list when it has no owner, because a workspace without an owner
     * is shared with every editor; the agent sees that it exists, and nothing more.
     */
    private function isReadable(Workspace $workspace): bool
    {
        if (!$workspace->isPersonalWorkspace()) {
            return true;
        }

        return $workspace->getName() === $this->agentWorkspaceResolver->getWorkspaceName();
    }

    /**
     * The name of the owner of the workspace, or NULL for a workspace without one.
     */
    private function ownerName(Workspace $workspace): ?string
    {
        $owner = $workspace->getOwner();
        if (!$owner instanceof User) {
            return null;
        }

        $username = $this->userService->getUsername($owner);
        if ($username !== null) {
            return $username;
        }

        $accounts = $owner->getAccounts();
        $firstAccount = \is_array($accounts) ? \reset($accounts) : $accounts->first();

        return $firstAccount instanceof Account ? $firstAccount->getAccountIdentifier() : null;
    }

    /**
     * Whether the workspace is owned by the Neos user the agent works as.
     */
    private function isOwnedByTheAssignedUser(Workspace $workspace): bool
    {
        $owner = $workspace->getOwner();
        $assignedUser = $this->agentWorkspaceResolver->getAssignedUser();
        if (!$owner instanceof User || !$assignedUser instanceof User) {
            return false;
        }

        return $this->persistenceManager->getIdentifierByObject($owner)
            === $this->persistenceManager->getIdentifierByObject($assignedUser);
    }

    /**
     * Whether the workspace has been shared with the Neos user the agent works as.
     *
     * NULL means that this cannot be found out - the workspace module is not installed, and it is
     * the module that keeps the access control lists. The check is switched off in that case
     * rather than answered with a wrong "no".
     */
    private function isSharedWithTheAssignedUser(Workspace $workspace): ?bool
    {
        $sharedWorkspaceNames = $this->sharedWorkspaceNames();
        if ($sharedWorkspaceNames === null) {
            return null;
        }

        return \in_array($workspace->getName(), $sharedWorkspaceNames, true);
    }

    /**
     * The names of the workspaces shared with the agent's user, looked up once per request.
     *
     * @return list<string>|null NULL when the sharing is not known in this installation
     */
    private function sharedWorkspaceNames(): ?array
    {
        if ($this->sharedWorkspaceNamesResolved) {
            return $this->sharedWorkspaceNames;
        }
        $this->sharedWorkspaceNamesResolved = true;

        $assignedUser = $this->agentWorkspaceResolver->getAssignedUser();
        if (!$assignedUser instanceof User) {
            return $this->sharedWorkspaceNames = null;
        }

        return $this->sharedWorkspaceNames = $this->workspaceSharingLookup->getWorkspaceNamesSharedWith($assignedUser);
    }

    /**
     * Whether the workspace is a topic workspace of the shared review workspace.
     */
    private function isTopicWorkspaceOf(string $sharedWorkspaceName, Workspace $workspace): bool
    {
        return $workspace->getBaseWorkspace()?->getName() === $sharedWorkspaceName;
    }

    /**
     * The name of the shared review workspace, or NULL when none is configured.
     */
    private function sharedWorkspaceName(): ?string
    {
        try {
            return $this->sharedWorkspaceContextFactory->getSharedWorkspaceName();
        } catch (\Throwable) {
            return null;
        }
    }
}

<?php

declare(strict_types=1);

namespace Shel\Neos\Mcp\Domain;

use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\ToolAnnotations;
use Neos\Flow\Annotations as Flow;

/**
 * The workspaces of the installation, as the agent sees them.
 *
 * The agent works in one workspace and hands its work over to another one, and the names of
 * those are spread over several tools: ListUnpublishedChanges reports the base of the own
 * workspace, PublishOwnWorkspace reports where a publish lands, and the shared read tools report
 * the workspace they address. None of them says which workspaces exist at all - the agent could
 * not even ask for the topic workspaces of the shared review workspace, so it had to guess their
 * names from the topic it was told about.
 *
 * This tool answers that: it lists the workspaces the agent may see and marks the ones it may
 * work in, with the reason for every entry.
 */
#[Flow\Proxy(false)]
class WorkspaceListingCapabilities
{
    public function __construct(
        protected AgentWorkspaceAccessService $agentWorkspaceAccessService,
        protected AgentWorkspaceResolver $agentWorkspaceResolver,
        protected SharedWorkspaceContextFactory $sharedWorkspaceContextFactory,
    ) {
    }

    /**
     * Lists the workspaces you may see, and the ones you may work in.
     *
     * Every workspace your user role may see is listed: the internal workspaces - the shared
     * review workspace and the topic workspaces are internal workspaces - and the workspaces of
     * the user you work as. The private workspaces that user has been given access to are listed
     * as well, but only when the workspace module is installed: without it the sharing cannot be
     * found out, the check is switched off, and "workspaceSharingKnown" tells you that the list
     * may be incomplete. The live workspace is never listed, because a human publishes it and the
     * agent never works in it.
     *
     * Each entry carries the title and the description of the workspace, whether you may read
     * its content, and whether you may work in it - that is, whether you may base your own
     * workspace on it - with the reason for that. You may only base your own workspace on the
     * shared review workspace or on one of its topic workspaces; RebaseOwnWorkspace refuses
     * every other workspace. Call RebaseOwnWorkspace with the name of a topic workspace to work
     * on that topic, or with the name of the shared review workspace to go back to it.
     *
     * The personal workspace of another user is closed - the privilege that would allow reading
     * it is granted to nobody. It is in the list only when it has no owner, because a workspace
     * without an owner is shared with every editor.
     *
     * The result also names your own workspace, the workspace it is based on, and the workspace
     * your publish lands in.
     *
     * @param bool $includeChangeCounts Also report how many unpublished changes every workspace holds
     * @return array<string,mixed>
     */
    #[McpTool(
        name: 'list-workspaces',
        description: 'Lists the workspaces you may see, and the ones you may work in.
            Every workspace your user role may see is listed: the internal workspaces - the shared review workspace and
            the topic workspaces are internal workspaces - and the workspaces of the user you work as. The private
            workspaces that user has been given access to are listed as well, but only when the workspace module is
            installed: without it the sharing cannot be found out, the check is switched off, and "workspaceSharingKnown"
            tells you that the list may be incomplete. The live workspace is never listed, because a human publishes it
            and the agent never works in it.
            Each entry carries the title and the description of the workspace, whether you may read its content, and
            whether you may work in it, that is whether you may base your own workspace on it, and why. You may only
            base your own workspace on the shared review workspace or on one of its topic workspaces; RebaseOwnWorkspace
            refuses every other workspace. Call RebaseOwnWorkspace with the name of a topic workspace to work on that
            topic, or with the name of the shared review workspace to go back to it.
            The personal workspace of another user is closed - the privilege that would allow reading it is
            granted to nobody. It is in the list only when it has no owner, because a workspace without an owner
            is shared with every editor.
            The result also names your own workspace, the workspace it is based on, and the workspace your publish lands
            in. This tool is read-only and does not modify anything.',
        annotations: new ToolAnnotations(
            readOnlyHint: true,
            destructiveHint: false,
            idempotentHint: true,
            openWorldHint: false,
        )
    )]
    public function listWorkspaces(
        #[Schema(
            type: 'boolean',
            description: 'Also report how many unpublished changes every workspace holds. It costs one count query per workspace, so it is off by default.',
        )]
        bool $includeChangeCounts = false,
    ): array {
        $workspaces = [];
        foreach ($this->agentWorkspaceAccessService->getVisibleWorkspaces() as $workspace) {
            $workspaces[] = $this->agentWorkspaceAccessService->describe($workspace, $includeChangeCounts);
        }

        return [
            'workspace' => $this->ownWorkspaceName(),
            'baseWorkspace' => $this->ownBaseWorkspaceName(),
            'publishTarget' => $this->publishTarget(),
            'sharedReviewWorkspace' => $this->sharedReviewWorkspace(),
            'currentTopicWorkspace' => $this->currentTopicWorkspace(),
            'workspaceSharingKnown' => $this->agentWorkspaceAccessService->isSharingKnown(),
            'workspaces' => $workspaces,
            'returnedCount' => \count($workspaces),
        ];
    }

    /**
     * The name of the personal workspace of the agent.
     */
    private function ownWorkspaceName(): ?string
    {
        try {
            return $this->agentWorkspaceResolver->getWorkspaceName();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The workspace the own workspace of the agent is based on.
     */
    private function ownBaseWorkspaceName(): ?string
    {
        try {
            return $this->agentWorkspaceResolver->getWorkspace()->getBaseWorkspace()?->getName();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The workspace a publish of the agent lands in.
     */
    private function publishTarget(): ?string
    {
        try {
            return $this->sharedWorkspaceContextFactory->getWorkspaceName();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The name of the shared review workspace.
     */
    private function sharedReviewWorkspace(): ?string
    {
        try {
            return $this->sharedWorkspaceContextFactory->getSharedWorkspaceName();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The topic workspace the agent works on, if it works on one.
     */
    private function currentTopicWorkspace(): ?string
    {
        try {
            return $this->sharedWorkspaceContextFactory->getTopicWorkspace()?->getName();
        } catch (\Throwable) {
            return null;
        }
    }
}

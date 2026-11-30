<?php

declare(strict_types=1);

namespace Shel\Neos\Mcp\Domain;

use Neos\Flow\Annotations as Flow;
use Neos\Flow\ObjectManagement\ObjectManagerInterface;
use Neos\Neos\Domain\Model\User;

/**
 * The workspaces a user has been given access to.
 *
 * The workspace module knows them: it keeps an access control list per workspace, and a private
 * workspace that a user has been given access to is visible to that user. The module is a plugin
 * and not a dependency of this package - it is only suggested in the composer.json - so an
 * installation without it simply has no shared private workspaces, and this lookup answers
 * "not known" instead of pretending that its list is complete.
 *
 * The optional integration lives in this class alone: the rest of the package does not know the
 * workspace module at all, and everything that depends on it is switched off when it is missing.
 */
#[Flow\Scope('singleton')]
class WorkspaceSharingLookup
{
    /**
     * The repository of the workspace module that keeps the access control lists.
     */
    private const WORKSPACE_DETAILS_REPOSITORY = 'Shel\\Neos\\WorkspaceModule\\Domain\\Repository\\WorkspaceDetailsRepository';

    public function __construct(
        protected ObjectManagerInterface $objectManager,
    ) {
    }

    /**
     * Whether the workspaces shared with a user are known in this installation.
     */
    public function isAvailable(): bool
    {
        return \class_exists(self::WORKSPACE_DETAILS_REPOSITORY);
    }

    /**
     * The names of the workspaces shared with the given user, or NULL when they are not known.
     *
     * NULL means "not known", not "none": without the workspace module the sharing of a private
     * workspace cannot be found out, and the caller has to switch the check off rather than
     * conclude that no workspace is shared.
     *
     * @return list<string>|null
     */
    public function getWorkspaceNamesSharedWith(User $user): ?array
    {
        if (!$this->isAvailable()) {
            return null;
        }

        try {
            $repository = $this->objectManager->get(self::WORKSPACE_DETAILS_REPOSITORY);
            $method = 'findAllowedWorkspaceNamesForUser';
            if (!\is_object($repository) || !\is_callable([$repository, $method])) {
                return null;
            }
            $workspaceNames = \call_user_func([$repository, $method], $user);
        } catch (\Throwable) {
            return null;
        }

        if (!\is_array($workspaceNames)) {
            return null;
        }

        $names = [];
        foreach ($workspaceNames as $workspaceName) {
            if (\is_string($workspaceName)) {
                $names[] = $workspaceName;
            }
        }

        return $names;
    }
}

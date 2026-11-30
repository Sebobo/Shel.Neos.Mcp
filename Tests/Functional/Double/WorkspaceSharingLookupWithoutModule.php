<?php

declare(strict_types=1);

namespace Shel\Neos\Mcp\Tests\Functional\Double;

use Neos\Flow\ObjectManagement\ObjectManagerInterface;
use Shel\Neos\Mcp\Domain\WorkspaceSharingLookup;

/**
 * The workspace sharing lookup of an installation without the workspace module.
 *
 * The module is a plugin and not a dependency of this package, so an installation without it
 * cannot know which private workspaces a user has been given access to. The lookup answers
 * "not known" there, and everything that depends on it is switched off.
 */
class WorkspaceSharingLookupWithoutModule extends WorkspaceSharingLookup
{
    public function __construct(ObjectManagerInterface $objectManager)
    {
        parent::__construct($objectManager);
    }

    public function isAvailable(): bool
    {
        return false;
    }
}

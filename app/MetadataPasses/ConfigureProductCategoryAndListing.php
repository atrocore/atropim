<?php
/**
 * AtroCore Software
 *
 * This source file is available under GNU General Public License version 3 (GPLv3).
 * Full copyright and license information is available in LICENSE.txt, located in the root directory.
 *
 * @copyright  Copyright (c) AtroCore GmbH (https://www.atrocore.com)
 * @license    GPLv3 (https://www.gnu.org/licenses/)
 */

declare(strict_types=1);

namespace Pim\MetadataPasses;

use Atro\Core\Metadata\CompilationContext;
use Atro\Core\Metadata\Interfaces\MetadataPassInterface;

final class ConfigureProductCategoryAndListing implements MetadataPassInterface
{
    public static function getLoadOrder(): int
    {
        return 5120;
    }

    public function process(array &$metadata, CompilationContext $context): void
    {
        $metadata['scopes']['Product']['type'] = 'Hierarchy';

        if ($context->getConfig('behaviorOnCategoryDelete', 'cascade') == 'cascade') {
            $metadata['clientDefs']['Category']['deleteConfirmation'] = 'Category.messages.categoryRemoveConfirm';
        }

        $metadata['entityDefs']['Listing']['fields']['classifications']['layoutListDisabled'] = true;
        $metadata['entityDefs']['Listing']['fields']['classifications']['layoutDetailDisabled'] = true;
        $metadata['entityDefs']['Listing']['links']['classifications']['layoutRelationshipsDisabled'] = true;
    }
}

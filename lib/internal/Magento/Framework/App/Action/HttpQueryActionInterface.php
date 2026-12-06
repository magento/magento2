<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\Framework\App\Action;

use Magento\Framework\App\ActionInterface;

/**
 * Marker for actions processing QUERY requests (RFC 10008).
 *
 * @api
 */
interface HttpQueryActionInterface extends ActionInterface
{

}

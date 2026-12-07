<?php

declare(strict_types=1);

namespace Zenith\Extension\Marketplace;

use RuntimeException;

/** Something went wrong with the marketplace. The message is safe to show to an administrator. */
final class MarketplaceException extends RuntimeException
{
}

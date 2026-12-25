<?php

/**
 * Apple gave no answer the plugin can read.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Apple;

use RuntimeException;

/**
 * No answer, a server error, or an answer that can't be read. Whether Apple
 * did what was asked isn't known.
 *
 * @since next
 */
final class AppleAway extends RuntimeException {}

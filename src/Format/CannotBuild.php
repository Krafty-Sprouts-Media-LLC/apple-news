<?php

/**
 * An article that has nothing Apple News could show.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Format;

use RuntimeException;

/**
 * An article that can't become one on Apple News. The message is a sentence
 * for the person who reads it.
 *
 * @since next
 */
final class CannotBuild extends RuntimeException {}

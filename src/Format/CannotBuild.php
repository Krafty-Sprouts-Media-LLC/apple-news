<?php

/**
 * An article that has nothing Apple News could show.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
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
 * @since 0.1.0
 */
final class CannotBuild extends RuntimeException {}

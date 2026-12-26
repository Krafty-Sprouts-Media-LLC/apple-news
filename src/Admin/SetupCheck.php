<?php

/**
 * The banner while the plugin can't work: not set up, or its key refused.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Admin;

use KraftySprouts\AppleNews\Options;
use KraftySprouts\AppleNews\Store\Connection;
use Teme\Contracts\Status\StatusCheck;
use Teme\Contracts\Status\StatusNotice;

/**
 * The banner while the plugin can't work. It answers from what is kept,
 * because Teme asks on every admin page.
 *
 * @since 0.1.0
 */
final readonly class SetupCheck implements StatusCheck
{
    /**
     * Takes the settings.
     *
     * @since 0.1.0
     */
    public function __construct(private Options $options) {}

    /**
     * What is still to do, or null when all is well.
     *
     * @since 0.1.0
     */
    public function notice(): ?StatusNotice
    {
        if (! $this->options->ready()) {
            return new StatusNotice('warning', __('Connect your Apple News channel: add its channel ID, key ID and secret.'), opensSettings: true);
        }

        $refused = Connection::refused();

        return $refused === null ? null : new StatusNotice('error', __('Nothing is being sent to Apple News. :why', ['why' => $refused]), opensSettings: true);
    }
}

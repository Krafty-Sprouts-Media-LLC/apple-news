<?php

/**
 * Counts the notices of one kind that reached people, by their subject.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Tests\Support;

use Illuminate\Support\Facades\Notification;

/** What people were told, through Laravel's fake. */
final class Told
{
    /** Watches what is sent from here on. */
    public static function watch(): void
    {
        // Teme gap: temecms/teme#1772
        // The kit enables the plugin after Teme has listed the notice kinds. Forget the list, as the
        // next request on a real site does; take this out when enable() does it.
        app()->forgetScopedInstances();
        Notification::fake();
    }

    /** How many different notices with this subject were sent, however many people got each. */
    public static function times(string $subject): int
    {
        $most = 0;

        foreach (Notification::sentNotifications() as $people) {
            foreach ($people as $kinds) {
                $count = 0;

                foreach ($kinds as $sent) {
                    foreach ($sent as $one) {
                        $count += str_contains(serialize($one['notification']), $subject) ? 1 : 0;
                    }
                }

                $most = max($most, $count);
            }
        }

        return $most;
    }
}

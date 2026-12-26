<?php

/**
 * Asks Apple where one article stands now.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Sending;

use KraftySprouts\AppleNews\Apple\AppleAway;
use KraftySprouts\AppleNews\Apple\AppleBusy;
use KraftySprouts\AppleNews\Apple\AppleRefused;
use KraftySprouts\AppleNews\Apple\Client;
use KraftySprouts\AppleNews\Store\Articles;
use KraftySprouts\AppleNews\Store\State;

/**
 * Asks Apple where one article stands now, and keeps the answer.
 *
 * @since 0.1.0
 */
final readonly class Checker
{
    /** States that say something Apple's word on its own copy must not undo. */
    private const array OURS = [State::StillThere, State::NotUpdated, State::Refused];

    /**
     * Takes the way to Apple.
     *
     * @since 0.1.0
     */
    public function __construct(private Client $apple) {}

    /**
     * Asks about one article. One another job has is left for the next time.
     *
     * @throws AppleRefused|AppleAway|AppleBusy
     *
     * @since 0.1.0
     */
    public function check(string $itemId): Outcome
    {
        $lock = Articles::lock($itemId);
        $kept = Articles::get($itemId);

        if ($lock === null || $kept?->appleId === null) {
            if ($lock !== null) {
                Articles::unlock($itemId, $lock);
            }

            return new Outcome(false, $lock === null ? __('Another job is working on this article.') : __('It isn’t on Apple News.'));
        }

        try {
            $standing = Sender::standing($this->apple->read($kept->appleId));

            if (in_array($kept->state, self::OURS, true)) {
                unset($standing['state'], $standing['reason']);
            }

            Articles::change($itemId, $standing);
        } catch (AppleRefused $refused) {
            if ($refused->reason !== 'NOT_FOUND') {
                throw $refused;
            }

            // What a person deleted at Apple stays deleted, unless it was coming down anyway.
            Articles::change($itemId, Articles::GONE + [
                'state' => State::Removed,
                'reason' => null,
                'removed_by_hand' => $kept->removedByHand || $kept->state !== State::StillThere,
            ]);
        } finally {
            Articles::unlock($itemId, $lock);
        }

        return new Outcome(true, __('Asked Apple News.'));
    }
}

<?php

/**
 * Takes one article down from Apple News.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Sending;

use KraftySprouts\AppleNews\Apple\AppleAway;
use KraftySprouts\AppleNews\Apple\AppleBusy;
use KraftySprouts\AppleNews\Apple\AppleRefused;
use KraftySprouts\AppleNews\Apple\RemovesArticles;
use KraftySprouts\AppleNews\Options;
use KraftySprouts\AppleNews\Store\Articles;
use KraftySprouts\AppleNews\Store\State;
use Teme\Contracts\Content\ItemBodyReader;
use Teme\Contracts\Content\ReadRefused;

/**
 * Takes one article down from Apple News. Apple's ID is kept until Apple
 * says the copy is gone, so nothing is forgotten while readers still see it.
 *
 * @since next
 */
final readonly class Remover
{
    /**
     * Takes the way to Apple, what tells whether the article is public, and what tells people.
     *
     * @since next
     */
    public function __construct(
        private Options $options,
        private RemovesArticles $apple,
        private ItemBodyReader $bodies,
        private Trouble $trouble,
    ) {}

    /**
     * Removes the article, or keeps why it is still there.
     *
     * @param  bool  $byHand  whether a person asked, though the article may be public here
     * @param  bool  $last  whether this is the last try, so people are told when it fails
     *
     * @throws Held while another job has the article
     * @throws AppleBusy|AppleAway when trying again later may work
     *
     * @since next
     */
    public function remove(string $itemId, bool $byHand = false, bool $last = false): Outcome
    {
        if (! $this->options->ready()) {
            return new Outcome(false, __('Fill in the channel and its API key in the plugin’s settings first.'));
        }

        $lock = Articles::lock($itemId) ?? throw new Held;

        try {
            return $this->whileLocked($itemId, $byHand, $last);
        } finally {
            Articles::unlock($itemId, $lock);
        }
    }

    private function whileLocked(string $itemId, bool $byHand, bool $last): Outcome
    {
        $kept = Articles::get($itemId);

        if ($kept?->appleId === null) {
            return new Outcome(! $byHand, __('It isn’t on Apple News.'));
        }

        // Published again since this was asked for: the send that follows brings the copy up to date.
        if (! $byHand && $this->isPublic($itemId)) {
            return new Outcome(true, __('The article is public again, so it stays.'));
        }

        $known = $kept->state === State::StillThere;

        try {
            $this->apple->delete($kept->appleId);
        } catch (AppleRefused $refused) {
            if ($refused->reason !== 'NOT_FOUND') {
                Articles::change($itemId, ['state' => State::StillThere, 'reason' => $refused->getMessage()]);

                if (! $known) {
                    $this->trouble->stillThere($kept->title, $refused->getMessage());
                }

                return new Outcome(false, $refused->getMessage());
            }
        } catch (AppleBusy|AppleAway $later) {
            Articles::change($itemId, ['state' => State::StillThere, 'reason' => $later->getMessage()]);

            if ($last) {
                $this->trouble->stillThere($kept->title, $later->getMessage());
            }

            throw $later;
        }

        Articles::change($itemId, Articles::GONE + ['state' => State::Removed, 'reason' => null, 'removed_by_hand' => $byHand]);

        return new Outcome(true, __('Removed from Apple News.'));
    }

    private function isPublic(string $itemId): bool
    {
        try {
            $this->bodies->body($itemId);

            return true;
        } catch (ReadRefused) {
            return false;
        }
    }
}

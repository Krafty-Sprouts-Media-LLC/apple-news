<?php

/**
 * Takes one article down from Apple News.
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
use KraftySprouts\AppleNews\Apple\RemovesArticles;
use KraftySprouts\AppleNews\Options;
use KraftySprouts\AppleNews\Store\Article;
use KraftySprouts\AppleNews\Store\Articles;
use KraftySprouts\AppleNews\Store\State;
use Teme\Contracts\Content\ItemBodyReader;
use Teme\Contracts\Content\ReadRefused;

/**
 * Takes one article down from Apple News. Apple's ID is kept until Apple
 * says the copy is gone, so nothing is forgotten while readers still see it.
 *
 * @since 0.1.0
 */
final readonly class Remover
{
    /**
     * Takes the way to Apple, what tells whether the article is public, and what tells people.
     *
     * @since 0.1.0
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
     * @since 0.1.0
     */
    public function remove(string $itemId, bool $byHand = false, bool $last = false): Outcome
    {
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

        if ($kept === null || ($kept->appleId === null && ! $kept->creating && $kept->state !== State::NotSure)) {
            return new Outcome(! $byHand, __('It isn’t on Apple News.'));
        }

        // Published again since this was asked for: the send that follows brings the copy up to date.
        if (! $byHand && $this->isPublic($itemId)) {
            return new Outcome(true, __('The article is public again, so it stays.'));
        }

        // Kept before anything can fail: what a person took off never goes back by itself.
        if ($byHand) {
            Articles::change($itemId, ['removed_by_hand' => true]);
        }

        if ($kept->appleId === null) {
            return $this->maybeThere($kept, $byHand);
        }

        if (! $this->options->ready()) {
            return $this->stillThere($kept, $byHand, __('Your channel isn’t connected, so it couldn’t be removed. Delete it in News Publisher.'));
        }

        try {
            $this->apple->delete($kept->appleId);
        } catch (AppleRefused $refused) {
            if ($refused->reason !== 'NOT_FOUND') {
                return $this->stillThere($kept, $byHand, $refused->getMessage());
            }
        } catch (AppleBusy|AppleAway $later) {
            Articles::change($itemId, ['state' => State::StillThere, 'reason' => $later->getMessage()]);

            // A person who asked hears from the job itself.
            if ($last && ! $byHand) {
                $this->trouble->stillThere($kept->title, $later->getMessage());
            }

            throw $later;
        }

        Articles::change($itemId, Articles::GONE + ['state' => State::Removed, 'reason' => null, 'removed_by_hand' => $byHand || $kept->removedByHand]);

        return new Outcome(true, __('Removed from Apple News.'));
    }

    /** It couldn't be removed. People are told once for each reason. */
    private function stillThere(Article $kept, bool $byHand, string $why): Outcome
    {
        $told = $kept->state === State::StillThere && $kept->reason === $why;
        Articles::change($kept->itemId, ['state' => State::StillThere, 'reason' => $why]);

        if (! $told && ! $byHand) {
            $this->trouble->stillThere($kept->title, $why);
        }

        return new Outcome(false, $why);
    }

    /** A create that got no answer: there is no ID to remove it by, so a person has to look. */
    private function maybeThere(Article $kept, bool $byHand): Outcome
    {
        $why = __('Apple News never said whether it has this article. Look in News Publisher, and delete it there if it does.');
        $told = $kept->reason === $why;
        // This job holds the lock, so a create still noted as leaving was cut off: Apple may have it.
        Articles::change($kept->itemId, ['state' => State::NotSure, 'creating_at' => null, 'reason' => $why]);

        if (! $told && ! $byHand) {
            $this->trouble->mayBeThere($kept->title, $why);
        }

        return new Outcome(false, $why);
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

<?php

/**
 * Sends one article to Apple News, or updates the copy there.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews\Sending;

use KraftySprouts\AppleNews\Apple\Answer;
use KraftySprouts\AppleNews\Apple\AppleAway;
use KraftySprouts\AppleNews\Apple\AppleBusy;
use KraftySprouts\AppleNews\Apple\AppleRefused;
use KraftySprouts\AppleNews\Apple\Client;
use KraftySprouts\AppleNews\Format\ArticleBuilder;
use KraftySprouts\AppleNews\Format\Built;
use KraftySprouts\AppleNews\Format\CannotBuild;
use KraftySprouts\AppleNews\Format\Look;
use KraftySprouts\AppleNews\Format\Place;
use KraftySprouts\AppleNews\Options;
use KraftySprouts\AppleNews\Store\Article;
use KraftySprouts\AppleNews\Store\Articles;
use KraftySprouts\AppleNews\Store\Connection;
use KraftySprouts\AppleNews\Store\Rules;
use KraftySprouts\AppleNews\Store\Sections;
use KraftySprouts\AppleNews\Store\State;
use Teme\Contracts\Content\ItemBody;
use Teme\Contracts\Content\ItemBodyReader;
use Teme\Contracts\Content\ItemCardReader;
use Teme\Contracts\Content\ReadRefused;

/**
 * Sends one article to Apple News, or updates the copy there. It holds the
 * article's lock throughout, so no article is ever sent twice at once.
 *
 * @since 0.1.0
 */
final readonly class Sender
{
    /**
     * Takes what reads the article, what builds it and what sends it.
     *
     * @since 0.1.0
     */
    public function __construct(
        private Options $options,
        private Client $apple,
        private ArticleBuilder $builder,
        private Facts $facts,
        private Trouble $trouble,
        private ItemBodyReader $bodies,
        private ItemCardReader $cards,
    ) {}

    /**
     * Sends the article, or says why not. What couldn't be sent is kept with
     * its reason.
     *
     * @param  string  $personId  whose rights the article's categories are read with
     *
     * @throws Held while another job has the article
     * @throws AppleBusy when Apple asks to wait
     * @throws AppleAway when an update got no answer, which is safe to try again
     *
     * @since 0.1.0
     */
    public function send(string $itemId, string $personId, Why $why = Why::Changed): Outcome
    {
        if (! $this->options->ready()) {
            return new Outcome(false, __('Fill in the channel and its API key in the plugin’s settings first.'));
        }

        $lock = Articles::lock($itemId) ?? throw new Held;

        try {
            $before = Articles::get($itemId);
            $outcome = $this->whileLocked($itemId, $personId, $why);
            $this->tellWhoPublished($itemId, $before, $why);

            return $outcome;
        } finally {
            Articles::unlock($itemId, $lock);
        }
    }

    private function whileLocked(string $itemId, string $personId, Why $why): Outcome
    {
        $kept = Articles::get($itemId);

        if ($kept?->creating === true) {
            return $this->notSure($itemId);
        }

        // Only a person who knows that may risk a second copy: a click made before it was known, or a
        // tick in a list, isn't that.
        if ($kept?->state === State::NotSure && $why !== Why::Again) {
            return new Outcome(! $why->byHand(), self::unsure());
        }

        try {
            $body = $this->bodies->body($itemId);
            $card = $this->cards->card($itemId);
        } catch (ReadRefused) {
            return $this->unreadable($itemId, $why);
        }

        $live = $kept?->appleId !== null;
        $choices = Choices::from($body->own);

        if (! $this->options->covers($body->item->type)) {
            return $this->never($itemId, $live, __('This content type isn’t sent to Apple News.'));
        }

        if (! $why->byHand() && ! $this->goesByItself($kept, $choices, $why)) {
            return new Outcome(true, __('Nothing to send.'));
        }

        Articles::change($itemId, ['title' => $body->item->title]);
        $rules = Rules::all();
        // With no rule and no excluded category, what it is filed under changes nothing.
        $terms = $rules === [] && $this->options->excluded() === [] ? [] : $this->facts->terms($itemId, $body->revisionId, $personId);

        if ($terms === null) {
            // A draft's tags changed, and the published article is as it was. Publishing the draft sends it.
            if ($live && $why === Why::Filed) {
                return new Outcome(true, __('Nothing to send until its changes are published.'));
            }

            return $this->refused($itemId, __('It has changes that aren’t published, so its published categories can’t be checked. Publish them, or discard them.'));
        }

        $decision = Decision::of($choices, $terms, $rules, $this->options, Sections::default());

        if (! $decision->send) {
            return $this->never($itemId, $live, $decision->why);
        }

        try {
            $built = $this->builder->build($body, $card, Look::from($this->options->all()), $decision->ai);
        } catch (CannotBuild $reason) {
            return $this->refused($itemId, $reason->getMessage());
        }

        if ($built->leftOut !== [] && $this->options->holdsIncomplete()) {
            return $this->refused($itemId, __('Part of it can’t be sent: :parts.', ['parts' => implode(', ', $built->leftOut)]));
        }

        return $this->hand($itemId, $kept, $body, $built, $decision);
    }

    /** Gives the finished article to Apple and keeps what it says. */
    private function hand(string $itemId, ?Article $kept, ItemBody $body, Built $built, Decision $decision): Outcome
    {
        $checksum = hash('sha256', json_encode([$built->document, $decision->metadata], JSON_THROW_ON_ERROR));
        $appleId = $kept?->appleId;

        if ($appleId !== null && $kept->checksum === $checksum && in_array($kept->state, [State::Live, State::Processing], true)) {
            return new Outcome(true, __('Apple News already has this version.'));
        }

        try {
            $answer = $appleId === null
                ? $this->create($itemId, $built->document, $decision->metadata)
                : $this->update($appleId, $built->document, $decision->metadata);
        } catch (ReadRefused) {
            Articles::change($itemId, ['meant' => true]);

            return new Outcome(false, __('The article was taken down before it was sent.'));
        } catch (AppleRefused $refused) {
            if ($appleId !== null && $refused->reason === 'NOT_FOUND') {
                return $this->goneAtApple($itemId);
            }

            // Kept before anyone is told, so a notice that fails can't lose it.
            $outcome = $this->refused($itemId, self::explain($refused, $built->document));

            if ($refused->aboutTheKey()) {
                $this->trouble->key($refused);
            }

            return $outcome;
        } catch (AppleAway $away) {
            if ($appleId === null) {
                return $this->notSure($itemId);
            }

            Articles::change($itemId, ['reason' => $away->getMessage()]);

            throw $away;
        }

        Connection::works();
        Articles::change($itemId, self::standing($answer) + [
            'title' => $body->item->title,
            'left_out' => $built->leftOut,
            // An update Apple left out must not count as the version it has.
            'checksum' => $answer->applied ? $checksum : null,
            'was_sent' => true,
            'removed_by_hand' => false,
            'sent_at' => now(),
        ]);

        return new Outcome($answer->applied, $answer->applied ? __('Sent to Apple News.') : self::ownVersion());
    }

    /**
     * What to keep of Apple's answer.
     *
     * @return array<string, mixed> by column
     *
     * @since 0.1.0
     */
    public static function standing(Answer $answer): array
    {
        [$state, $reason] = match ($answer->state) {
            'LIVE' => [State::Live, null],
            'TAKEN_DOWN' => [State::TakenDown, __('Apple took it down. News Publisher may say why.')],
            'FAILED_PROCESSING', 'FAILED_PROCESSING_UPDATE' => [State::Refused, __('Apple News couldn’t process it. News Publisher says why.')],
            'DUPLICATE' => [State::Refused, __('Apple News says it is a copy of another article.')],
            default => [State::Processing, null],
        };

        return [
            'apple_id' => $answer->id,
            'revision' => $answer->revision,
            'address' => $answer->address,
            'state' => $state,
            'reason' => $answer->applied ? $reason : self::ownVersion(),
        ];
    }

    /** Whether something that happened by itself may send this article. */
    private function goesByItself(?Article $kept, Choices $choices, Why $why): bool
    {
        if ($kept?->removedByHand === true) {
            return false;
        }

        if ($kept?->appleId !== null) {
            return match ($kept->state) {
                State::TakenDown => false,
                // It was meant to come down, and its article is public again.
                State::StillThere => $this->options->sendsNew() || $this->options->sendsUpdates(),
                default => $this->options->sendsUpdates(),
            };
        }

        // Someone asked for all of them, whatever the switch for new ones says.
        if ($why === Why::Everything) {
            return true;
        }

        // An old article someone fixed was never meant to go; one that was refused, or was on
        // Apple News before, was.
        $meant = $why === Why::First || $kept?->meant === true || $kept?->wasSent === true || $kept?->state === State::Refused;

        return $choices->always || ($meant && $this->options->sendsNew());
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>  $metadata
     *
     * @throws ReadRefused when the article was taken down meanwhile, and nothing was sent
     * @throws AppleRefused|AppleAway|AppleBusy
     */
    private function create(string $itemId, array $document, array $metadata): Answer
    {
        // Noted before it leaves: if this run is cut off here, the next one knows not to create again,
        // and an article taken down from now on has its removal queued.
        Articles::change($itemId, ['creating_at' => now()]);

        try {
            // Taken down since it was read, before the note above, nothing would remove it. So ask again.
            $this->bodies->body($itemId);
            $answer = $this->apple->create($document, $metadata);
        } catch (AppleRefused|AppleBusy|ReadRefused $no) {
            Articles::change($itemId, ['creating_at' => null]);

            throw $no;
        }

        // With its ID in the same write, so there is never a moment with neither.
        Articles::change($itemId, ['creating_at' => null, 'apple_id' => $answer->id]);

        return $answer;
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>  $metadata
     *
     * @throws AppleRefused|AppleAway|AppleBusy
     */
    private function update(string $appleId, array $document, array $metadata): Answer
    {
        $revision = $this->apple->read($appleId)->revision;

        try {
            return $this->apple->update($appleId, $revision, $document, $metadata);
        } catch (AppleRefused $refused) {
            if ($refused->reason !== 'WRONG_REVISION') {
                throw $refused;
            }
        }

        // Someone changed it at Apple in between. Once more with the newest, and then it is refused.
        return $this->apple->update($appleId, $this->apple->read($appleId)->revision, $document, $metadata);
    }

    /**
     * Apple's words, with the article's own at the place it means.
     *
     * @param  array<string, mixed>  $document
     */
    private static function explain(AppleRefused $refused, array $document): string
    {
        $near = Place::words($document, $refused->path);

        return $near === null ? $refused->getMessage() : $refused->getMessage().' '.__('Look near “:words”.', ['words' => $near]);
    }

    /**
     * Tells whoever published the article when it didn't go, once for each
     * reason. A person who pressed a button hears from their own job, a wrong
     * key is told to those who can change it, and sending every article at
     * once would mean a notice for each: those are on the Articles page.
     */
    private function tellWhoPublished(string $itemId, ?Article $before, Why $why): void
    {
        $now = Articles::get($itemId);

        if ($now === null || $why->byHand() || $why === Why::Everything || ! in_array($now->state, [State::Refused, State::NotSure], true)) {
            return;
        }

        if (($before?->state === $now->state && $before->reason === $now->reason) || Connection::refused() !== null) {
            return;
        }

        $this->trouble->notSent($itemId, $now->title, (string) $now->reason);
    }

    private function notSure(string $itemId): Outcome
    {
        Articles::change($itemId, ['creating_at' => null, 'state' => State::NotSure, 'reason' => self::unsure()]);

        return new Outcome(false, self::unsure());
    }

    private static function unsure(): string
    {
        return __('Apple News didn’t answer, so it may have the article already. Look in News Publisher. If it isn’t there, open the article, tick “Send even if Apple may have it” in its Apple News panel, and press Send now.');
    }

    /** It can't be read as published: it isn't public, or it is too large. */
    private function unreadable(string $itemId, Why $why): Outcome
    {
        try {
            $this->cards->card($itemId);
        } catch (ReadRefused) {
            // It was to go and isn't public yet, so it goes when it is.
            if ($why === Why::First || $why === Why::Everything) {
                Articles::change($itemId, ['meant' => true]);
            }

            return new Outcome(false, __('Publish the article first, so that anyone can read it.'));
        }

        return $this->refused($itemId, __('The article is too large to send.'));
    }

    private function refused(string $itemId, string $why): Outcome
    {
        Articles::change($itemId, ['state' => State::Refused, 'reason' => $why]);

        return new Outcome(false, $why);
    }

    /** It says never. A copy already there is left for a person to remove. */
    private function never(string $itemId, bool $live, string $why): Outcome
    {
        if ($live) {
            Articles::change($itemId, ['state' => State::NotUpdated, 'reason' => $why]);
        }

        return new Outcome(false, $why);
    }

    private function goneAtApple(string $itemId): Outcome
    {
        $words = __('It was deleted in News Publisher. Send it again to put it back.');
        Articles::change($itemId, Articles::GONE + ['state' => State::Removed, 'reason' => $words, 'removed_by_hand' => true]);

        return new Outcome(false, $words);
    }

    private static function ownVersion(): string
    {
        return __('Apple News keeps its own version of this article and left the update out.');
    }
}

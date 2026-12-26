<?php

/**
 * Publishes a site's articles to its Apple News channel, keeps them up to
 * date, and takes them down.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\AppleNews;

use KraftySprouts\AppleNews\Admin\Area;
use KraftySprouts\AppleNews\Admin\Panel;
use KraftySprouts\AppleNews\Admin\SetupCheck;
use KraftySprouts\AppleNews\Admin\StateColumn;
use KraftySprouts\AppleNews\Apple\Client;
use KraftySprouts\AppleNews\Format\ArticleBuilder;
use KraftySprouts\AppleNews\Format\MediaNotYet;
use KraftySprouts\AppleNews\Jobs\CheckConnection;
use KraftySprouts\AppleNews\Jobs\CheckNow;
use KraftySprouts\AppleNews\Jobs\CheckStates;
use KraftySprouts\AppleNews\Jobs\RemoveArticle;
use KraftySprouts\AppleNews\Jobs\SendArticle;
use KraftySprouts\AppleNews\Jobs\SendChosen;
use KraftySprouts\AppleNews\Jobs\SendExisting;
use KraftySprouts\AppleNews\Sending\Checker;
use KraftySprouts\AppleNews\Sending\Facts;
use KraftySprouts\AppleNews\Sending\Remover;
use KraftySprouts\AppleNews\Sending\Sender;
use KraftySprouts\AppleNews\Sending\Trouble;
use KraftySprouts\AppleNews\Sending\Why;
use KraftySprouts\AppleNews\Store\Articles;
use KraftySprouts\AppleNews\Store\State;
use Teme\Contracts\Admin\HasPluginArea;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Content\ContentDeleted;
use Teme\Contracts\Content\ContentPublished;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentRestored;
use Teme\Contracts\Content\ContentTrashed;
use Teme\Contracts\Content\ContentUnpublished;
use Teme\Contracts\Content\ContentVisibilityChanged;
use Teme\Contracts\Content\ItemBodyReader;
use Teme\Contracts\Content\ItemCardReader;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Editor\HasEditorPanels;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Http\OutboundHttp;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Jobs\PluginHasJobs;
use Teme\Contracts\Jobs\QueueOptions;
use Teme\Contracts\Lists\HasListColumns;
use Teme\Contracts\Notices\Notices;
use Teme\Contracts\Plugins\Plugin;
use Teme\Contracts\Settings\SecretReader;
use Teme\Contracts\Settings\SettingsChanged;
use Teme\Contracts\Settings\SettingsReader;
use Teme\Contracts\Site\SiteInfo;
use Teme\Contracts\Status\ChecksStatus;
use Teme\Contracts\Taxonomy\TermAssigned;

/**
 * The plugin itself: what it hears, the work it queues and the screens it
 * adds. A hook only decides whether there is work, and queues it; the jobs
 * look at the article again, so the order they run in doesn't matter.
 *
 * @since 0.1.0
 */
final readonly class AppleNews implements ChecksStatus, HasEditorPanels, HasListColumns, HasPluginArea, Plugin, PluginHasJobs
{
    private Options $options;

    private Client $apple;

    private Trouble $trouble;

    /**
     * Takes the doors Teme opens for what the manifest asks.
     *
     * @since 0.1.0
     */
    public function __construct(
        private ContentReader $content,
        private ItemBodyReader $bodies,
        private ItemCardReader $cards,
        private Jobs $jobs,
        private SiteInfo $site,
        OutboundHttp $http,
        Notices $notices,
        SettingsReader $settings,
        SecretReader $secrets,
    ) {
        $this->options = new Options($settings, $secrets);
        $this->apple = new Client($http, $this->options);
        $this->trouble = new Trouble($notices);
    }

    /**
     * Subscribes to what happens to the site's articles.
     *
     * @since 0.1.0
     */
    public function register(Hooks $hooks): void
    {
        $hooks->on(ContentPublished::class, fn (ContentPublished $event) => $this->send($event->item, $event->first ? Why::First : Why::Changed));
        $hooks->on(ContentRestored::class, fn (ContentRestored $event) => $this->send($event->item));
        $hooks->on(ContentVisibilityChanged::class, function (ContentVisibilityChanged $event): void {
            if ($event->to === 'public') {
                $this->send($event->item);
            } else {
                $this->remove($event->item->id);
            }
        });
        $hooks->on(ContentUnpublished::class, fn (ContentUnpublished $event) => $this->remove($event->item->id));
        $hooks->on(ContentTrashed::class, fn (ContentTrashed $event) => $this->remove($event->item->id));
        $hooks->on(ContentDeleted::class, fn (ContentDeleted $event) => $this->remove($event->id));
        $hooks->on(SettingsChanged::class, function (SettingsChanged $event): void {
            // A new key is checked at once, so whoever pasted it hears straight away, and the rules
            // have the channel's sections without another click.
            if ($event->group === Options::GROUP && array_intersect($event->keys, ['channel_id', 'key_id', 'key_secret']) !== [] && $this->options->ready()) {
                $this->jobs->queue('check-connection', options: new QueueOptions(uniqueKey: 'connection'));
            }
        });

        // Teme gap: temecms/teme#1776
        // Rules and the excluded categories are kept by slug, and TermUpdated doesn't say what the slug
        // was. When it does, subscribe to it here and change the slug in Rules.

        // Teme gap: temecms/teme#1765
        // Quick edit can change a live title, address, author or date, and only changed terms are
        // announced. When Teme announces the rest, subscribe to it here and call send().
        $hooks->on(TermAssigned::class, function (TermAssigned $event): void {
            // Terms are set while an article is written too; only a copy already there needs telling.
            if (Articles::get($event->item->id)?->appleId !== null) {
                $this->send($event->item, Why::Filed);
            }
        });
    }

    /**
     * What runs in the background, by job key.
     *
     * @since 0.1.0
     */
    public function jobs(): array
    {
        $sender = new Sender(
            $this->options,
            $this->apple,
            new ArticleBuilder($this->cards, new MediaNotYet, $this->site),
            new Facts($this->content),
            $this->trouble,
            $this->bodies,
            $this->cards,
        );

        $checker = new Checker($this->apple);
        $remover = new Remover($this->options, $this->apple, $this->bodies, $this->trouble);

        return [
            'send-article' => new SendArticle($sender, $this->jobs),
            'send-now' => new SendArticle($sender, $this->jobs, now: true),
            'send-existing' => new SendExisting($this->options, $this->content, $this->jobs),
            'check-states' => new CheckStates($this->options, $checker),
            'check-now' => new CheckNow($checker),
            'send-chosen' => new SendChosen($this->jobs),
            'remove-article' => new RemoveArticle($remover),
            'remove-now' => new RemoveArticle($remover, now: true),
            'check-connection' => new CheckConnection($this->options, $this->apple),
        ];
    }

    /**
     * The panel in the editor.
     *
     * @since 0.1.0
     */
    public function editorPanels(): array
    {
        return ['status' => new Panel($this->options)];
    }

    /**
     * The column in the content lists.
     *
     * @since 0.1.0
     */
    public function listColumns(): array
    {
        return ['standing' => new StateColumn];
    }

    /**
     * The plugin's own area.
     *
     * @since 0.1.0
     */
    public function pluginArea(): PluginArea
    {
        return new Area;
    }

    /**
     * What an administrator must know until it is put right.
     *
     * @since 0.1.0
     */
    public function statusChecks(): array
    {
        return [new SetupCheck($this->options)];
    }

    /** Queues a removal when Apple has a copy, may have one, or is being sent one now. */
    private function remove(string $itemId): void
    {
        $kept = Articles::get($itemId);

        // Without a key it can't be removed, and the job is what tells people so.
        if ($kept === null || ($kept->appleId === null && ! $kept->creating && $kept->state !== State::NotSure) || ! $this->options->removes()) {
            return;
        }

        $this->jobs->queue('remove-article', ['itemId' => $itemId], options: new QueueOptions(uniqueKey: 'item:'.$itemId));
    }

    /** Queues a send when the article may be read by anyone and might go. */
    private function send(ItemRef $item, Why $why = Why::Changed): void
    {
        if ($item->status !== 'published' || ! $this->options->ready()) {
            return;
        }

        // Published as private: it goes if it is made public later.
        if ($item->url === null) {
            if ($why === Why::First && $this->options->covers($item->type)) {
                Articles::change($item->id, ['title' => $item->title, 'meant' => true]);
            }

            return;
        }

        // A type taken off the list still matters while a copy of its article is there.
        if (! $this->options->covers($item->type) && Articles::get($item->id)?->appleId === null) {
            return;
        }

        $this->jobs->queue('send-article', ['itemId' => $item->id, 'why' => $why->value], options: new QueueOptions(uniqueKey: 'item:'.$item->id));
    }
}

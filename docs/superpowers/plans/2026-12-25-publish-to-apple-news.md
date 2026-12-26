# Publish to Apple News Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A Teme plugin that creates, updates and removes a site's articles on its Apple News channel, and shows where each one stands.

**Architecture:** Hooks only decide and queue. One `Sender` and one `Remover`, each under a per-article lock kept in the plugin's table, do the work in jobs. `Format/` turns a Teme document into Apple News Format with no knowledge of HTTP; `Apple/` signs and sends with no knowledge of Teme's content.

**Tech Stack:** PHP 8.4, `teme/contracts`, Laravel's query builder on the plugin's own tables, Pest through `teme/testing`.

**Spec:** `docs/superpowers/specs/2026-12-25-publish-to-apple-news-design.md`

## Global Constraints

- Package `krafty-sprouts/apple-news`, code `apple-news`, namespace `KraftySprouts\AppleNews`, licence `GPL-2.0-or-later`, label "Publish to Apple News".
- Only `Teme\Contracts\…`; no `App\…`, no Composer libraries. `Illuminate\Support\Facades\DB` only in `src/Store/`.
- Every PHP file opens with the header (purpose, `@package krafty-sprouts/apple-news`, `@since 0.1.0`, `@license GPL-2.0-or-later`) before `declare(strict_types=1)`. Every class has a docblock; every public member has one with `@since 0.1.0`. Comments say why.
- Words a person sees go through `__()`.
- No workarounds. Where Teme lacks something, the code has a comment `Teme gap: temecms/teme#<n>` with a sentence on what goes there, and the plugin does without.
- Never a real key in a file or test. No test reaches Apple.
- Tests run from `the Teme checkout` with `DB_DATABASE=apple_news_test`, after checking that `bootstrap/cache/config.php` doesn't exist and that `config:show database.connections.pgsql.database` prints `apple_news_test`. One run at a time. Never run Teme's own suite.
- Commit after every task, Conventional Commits.
- Run command, called **TEST** below: `DB_DATABASE=apple_news_test php artisan test --compact workshop/plugins/apple-news/tests/<File>`

## Review Focus

1. Text holding `<`, `&` or a `javascript:` link: escaped, and the link dropped. (Task 3)
2. An article with an empty title, or no body at all: Refused with a sentence, nothing sent. (Task 4)
3. The secret pasted with spaces or a line break, or not base64: spaces trimmed; otherwise "That key secret isn't right". (Task 2)
4. Published, unpublished and published again before any job runs: one live article, in either job order. (Task 7)
5. Apple answering HTML or an empty body with a 200: treated as no answer, never a crash, never "Live". (Task 2)

## Files

| Path | Responsibility |
|---|---|
| `teme-plugin.json`, `composer.json`, `pint.json`, `LICENSE`, `README.md`, `CHANGELOG.md`, `.gitattributes`, `.gitignore` | package |
| `database/migrations/2026_12_25_000001_create_apple_news_tables.php` | the three tables |
| `src/AppleNews.php` | plugin class: hooks, jobs, panel, column, area |
| `src/Options.php` | reads the settings |
| `src/Store/{State,Article,Articles,Rule,Rules,Sections}.php` | the tables |
| `src/Apple/{Signer,Multipart,Client,Answer,AppleRefused,AppleAway,AppleBusy}.php` | Apple's API |
| `src/Format/{Inline,LinkAddresses,MediaAddresses,Look,BlockConverter,Built,ArticleBuilder}.php`, `src/Format/Blocks/*.php` | Teme document to Apple News Format |
| `src/Sending/{Choices,Decision,Facts,Sender,Remover}.php` | what to send and when |
| `src/Jobs/*.php` | one class per declared job |
| `src/Admin/{Area,Panel,StateColumn,Words}.php` | the screens |
| `src/Import/FromWordPress.php` | the import |

---

### Task 1: Package, settings and tables

**Files:** the package files above, the migration, `src/AppleNews.php`, `src/Options.php`, `src/Store/*`. Test: `tests/PackageTest.php`, `tests/StoreTest.php`.

**Interfaces — produces:**
- `Options::__construct(SettingsReader, SecretReader)`; `GROUP = 'plugin.apple-news'`; `ready(): bool`, `channel(): string`, `keyId(): string`, `secret(): string`, `covers(string $type): bool`, `types(): list<string>`, `excluded(): list<string>`, `sendsNew()`, `updates()`, `removes()`, `needsWhole(): bool`, `look(): Look`.
- `enum State: string` — `NotSent, Removed, Processing, Live, NotUpdated, Refused, NotSure, StillThere, TakenDown`.
- `Article` readonly: `itemId, title, appleId, revision, address, State state, reason, list<string> leftOut, checksum, bool removedByHand, bool wasSent, ?sentAt`.
- `Articles` static: `get(string $itemId): ?Article`, `getMany(list): array`, `change(string $itemId, array $values): void` (upsert), `lock(string $itemId, int $seconds = 120): ?string` (token, or null when held), `unlock(string $itemId, string $token): void`, `processing(int $limit): list<Article>`, `page(...)`.
- `Rule` readonly: `id, order, categories, tags (slugs), section, ?bool sponsored, ?bool ai, bool never`; `Rules::all(): list<Rule>`, `save`, `delete`, `get`.
- `Sections::replace(list<array{id,name,default}>)`, `all()`.

Settings keys: `channel_id`, `key_id`, `key_secret` (secret), `types` (default `["post"]`), `excluded` (term, category, multiple), `send_new`, `send_updates`, `send_removals` (true), `needs_whole` (select `send`/`hold`, default `send`), `body_font`, `heading_font`, `body_size` (18, 12–30), `text_color`, `heading_color`, `link_color`, `background_color`, `show_date`, `show_excerpt`, `show_image` (true), `ending`.

- [ ] Write `PackageTest`: the plugin enables; its settings save; every `src`, `tests` and `database` PHP file has a header with the three tags before `declare(strict_types=1)`; every public method under `src` has a docblock with `@since`.
- [ ] Add to `PackageTest`: the set of `Teme gap: temecms/teme#<n>` markers under `src` and in `FINDINGS.md`'s open entries is the same. It is skipped until Task 8, when the last marker is in.
- [ ] Write `StoreTest`: `change` then `get` round-trips every field; a second `lock` answers null; an expired lock can be taken; `unlock` with the wrong token leaves it held.
- [ ] Create the database `apple_news_test`, run the two guards, run TEST. Expected: FAIL, no manifest.
- [ ] Write the package, migration, `Options` and `Store`. `lock` is one conditional UPDATE, so two workers can't both win.
- [ ] TEST passes. Commit `feat: the package, its settings and its tables`.

### Task 2: Talking to Apple

**Files:** `src/Apple/*`. Test: `tests/AppleTest.php`.

**Interfaces — produces:**
- `Signer::header(string $method, string $url, string $keyId, string $secret, DateTimeImmutable $at, string $contentType = '', string $body = ''): string`
- `Multipart::of(string $boundary, array $document, array $metadata): string`
- `Client::__construct(OutboundHttp, Options)`; `channel(): array`, `sections(): list<array{id,name,default}>`, `create(array $document, array $metadata): Answer`, `update(string $appleId, string $revision, array $document, array $metadata): Answer`, `read(string $appleId): Answer`, `delete(string $appleId): void`.
- `Answer` readonly: `id, revision, state, address, bool applied` (false for a 202).
- `AppleRefused(string $code, string $sentence, int $status)`; `AppleAway` (no answer, 5xx, unreadable answer); `AppleBusy(int $seconds)`.

Signing: `METHOD . url . date . contentType . body`, HMAC-SHA256 with the base64-decoded secret, base64 result, `HHMAC; key=…; signature=…; date=…`, date `Y-m-d\TH:i:s\Z`.

- [ ] Write tests: the header for a GET and a POST equals values worked out with `openssl dgst`; multipart has `name=metadata` (JSON under `data`) and `name=article.json; filename=article.json`; each of 201, 200, 202, 400/409 `WRONG_REVISION`, 404, 429 with `Retry-After: 90`, 503, 200 with HTML, 200 with nothing gives the answer or exception above; no exception message holds the secret; a secret with surrounding spaces signs as without them; one that isn't base64 throws `AppleRefused('BAD_SECRET', …)`.
- [ ] Run: FAIL. Implement. `delete()` throws `AppleRefused('CANNOT_DELETE', …)` until temecms/teme#1762; it is the only place that knows.
- [ ] Run: PASS. Commit `feat: sign and send requests to Apple News`.

### Task 3: Words, links and simple blocks

**Files:** `src/Format/{Inline,LinkAddresses,MediaAddresses,BlockConverter}.php`, `src/Format/Blocks/{Prose,Heading,Quote,Table,Code,Callout,Divider}.php`. Test: `tests/BlocksTest.php`.

**Interfaces — produces:**
- `Inline::html(array $nodes): string`; tags only `strong em s code sub sup a br`; underline and highlight keep their words and lose the mark.
- `LinkAddresses::address(string $href): ?string`: `teme://content/<id>` through `ItemCardReader`, http(s) and mailto as they are, anything else null.
- `MediaAddresses::image(string $mediaId): ?array{address, width, height, alt}` and `file(string $mediaId): ?string`: always null until temecms/teme#1763; the only place that knows.
- `interface BlockConverter { public function convert(array $node, Inline $inline): ?array; }` answering `list<array>` of Apple components, or null for "can't be sent".

- [ ] Write one test per block in the spec's table with exact components, plus: `<script>` and `&` in text come out escaped; a `javascript:` link keeps its words only; a link to a draft keeps its words only; two neighbouring paragraphs and a list are one `body`; a task list shows ☐ and ☑; a nested list nests.
- [ ] Run: FAIL. Implement. Run: PASS. Commit `feat: turn an article's words into Apple's format`.

### Task 4: Media, embeds and the whole document

**Files:** `src/Format/Blocks/{Image,Gallery,Sound,Film,Embed,Button}.php`, `src/Format/{Look,Built,ArticleBuilder}.php`. Test: `tests/ArticleTest.php`.

**Interfaces — produces:**
- `Look` readonly, from the settings; `styles(): array`, `textStyles(): array`, `layout(): array`.
- `ArticleBuilder::build(ItemBody $body, ItemCard $card, Look $look, bool $ai): Built`; `Built` readonly: `array document`, `list<string> leftOut`.

The document has `version` "1.31", `identifier` the item's ID, `title`, `language`, `layout`, `components`, `componentTextStyles`, `metadata.canonicalURL`, `metadata.thumbnailURL`, `metadata.contentGenerationType` "AI" when set.

- [ ] Write tests: a full document compared whole; YouTube watch, `youtu.be`, Vimeo and Dailymotion addresses become their embed addresses; X, Instagram, Facebook and TikTok their roles; another embed a link; an image listed in `leftOut` as "1 picture"; custom HTML and an unknown block left out and listed; an empty title and an empty body each throw `CannotBuild` with a sentence.
- [ ] Run: FAIL. Implement. Run: PASS. Commit `feat: build the whole article`.

### Task 5: What to send

**Files:** `src/Sending/{Choices,Decision,Facts}.php`. Test: `tests/DecisionTest.php`.

**Interfaces — produces:**
- `Choices` readonly: `send` (`follow|always|never`), `audience`, `hidden`, `sponsored`, `preview`, `ai`; `Choices::from(array $own)`.
- `Facts::terms(string $itemId, string $publishedRevisionId, string $personId): ?array`: slugs by taxonomy when the working revision is the published one, else null.
- `Decision::of(Choices, array $terms, list<Rule>, Options): Decision` readonly: `bool send`, `string why`, `list<string> sections`, `array metadata`, `bool ai`.

- [ ] Write tests: the article beats rules; first rule wins for sponsored and AI; sections of all matching rules, once each; "never" by rule and by excluded category; "always" beats both; unpublished changes give null; a person who may not read the item gives null; an unset boolean is left out of the metadata.
- [ ] Run: FAIL. Implement. Run: PASS. Commit `feat: decide what goes to Apple News`.

### Task 6: Sending

**Files:** `src/Sending/Sender.php`, `src/Jobs/{SendArticle,CheckStates,CheckConnection,SendExisting,SendChosen}.php`; modify `src/AppleNews.php`, `teme-plugin.json`. Test: `tests/SendingTest.php`.

**Interfaces — produces:** `Sender::send(string $itemId, string $personId, bool $byHand): State`. Jobs `send-article` (`{itemId, byHand?}`), `check-states` (every five minutes), `check-connection`, `send-existing` (25 a run, then queues the next), `send-chosen` (list action payload).

- [ ] Write tests, one for every row of "What sends an article by itself" and every line of "What Apple answers", and: the same content twice sends once; a held lock queues another try and sends nothing; a row left at "create started" becomes NotSure and sends nothing; a create with no answer is NotSure and isn't retried; unknown categories are Refused with nothing sent; Send now on an unpublished article sends nothing; someone without `publish` sends nothing from the list action.
- [ ] Run: FAIL. Implement. Run: PASS. Commit `feat: send and update articles`.

### Task 7: Removing

**Files:** `src/Sending/Remover.php`, `src/Jobs/RemoveArticle.php`; modify `src/AppleNews.php`, `teme-plugin.json`. Test: `tests/RemovingTest.php`.

**Interfaces — produces:** `Remover::remove(string $itemId, bool $byHand): State`. Notices `still_there` (audience `manage`) and `wrong_key` (audience `plugins.manage`, once until a request works).

- [ ] Write tests with a stand-in for `Client::delete`: unpublish, trash, delete for good and going private each remove; 204 and 404 clear the Apple ID; a refusal keeps it, gives StillThere and one notice; publish, unpublish, publish with the jobs run in either order ends with one live article; removing by hand is remembered.
- [ ] Run: FAIL. Implement. Run: PASS. Commit `feat: take articles down`.

### Task 8: The screens

**Files:** `src/Admin/*`; modify `src/AppleNews.php`, `teme-plugin.json`. Test: `tests/ScreensTest.php`.

Permissions `publish` (editor, author) and `manage` (editor). Panel `status` on post and page with actions Send now, Remove, Check status. Fields under `searchSection`, placement `side`, types `["*"]`. Column `state`, a badge. Area pages `articles` (read-only record, `item: true`, filter by state, row action Remove) and `rules`.

- [ ] Write tests: the panel's words and tone for each state; an author can't open the area; a rule saves, comes back and is ordered; a rule with an unknown section, or with no category or tag, is refused; the column answers for a page of rows with one query; the section choices come from `Sections`.
- [ ] Run: FAIL. Implement. Run: PASS. Commit `feat: the panel, the list column and the area`.

### Task 9: Coming from WordPress

**Files:** `src/Import/FromWordPress.php`; modify `teme-plugin.json`. Test: `tests/ImportTest.php`.

- [ ] Write tests: the key, channel and switches are saved; an Apple ID, address and revision land on the right article and its next update is an update; `apple_news_api_deleted` becomes Removed; options on a post fill the article's own fields; automation rules become rules through `termFor`; a command-line run reports that the key must be entered by hand; importing sends nothing.
- [ ] Run: FAIL. Implement. Run: PASS. Commit `feat: bring Apple News across from WordPress`.

### Task 10: Finish

- [ ] README (what it does, setup, what it can't send yet, not affiliated with Apple), CHANGELOG, `FINDINGS.md`.
- [ ] Pint and PHPStan clean; the whole `tests` folder passes.
- [ ] A fresh reviewer reads the branch against the spec; fix what is real.
- [ ] On the local Teme site, once the person has added the folder to `TEME_PLUGIN_PATHS`: enable, open each screen, check the console. No key is entered.
- [ ] No tag and no release until temecms/teme#1762 and #1763 are in Teme.

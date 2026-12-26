# Publish to Apple News for Teme: design

Status: approved 25/12/2026.

## What it's for

A Teme site with an approved Apple News channel publishes its articles there without anyone copying them over. Publishing, updating and unpublishing in Teme does the same on Apple News, and the editor shows where each article stands.

It is for any Teme site, so someone who has never seen the plugin must be able to set it up from its own screens.

The guide for what it does is the WordPress plugin Publish To Apple News (alleyinteractive/apple-news 2.9.2, itself from Beezwax). None of its code is copied.

## Decided by the maintainer

- Built fresh for Teme, not ported.
- For any Teme site.
- Native to Teme: its contracts, settings, editor panel, area, lists and jobs. Nothing WordPress-shaped is carried over.
- Proper file headers, comments and `@since` tags throughout (see Code standards).
- No workarounds. Whatever Teme lacks is filed on Teme's list, and the code keeps a marked place, naming the issue, where the real thing will fit.

## Goals

- Publish, update and remove articles, by themselves or by hand.
- Turn Teme's article blocks into good Apple News Format, and say plainly what was left out.
- Never post an article twice, and never claim it is live when Apple hasn't said so.
- Bring existing Apple article IDs across from WordPress.

## Not in the first version

- Several looks per site (the original's themes), and a look per category. The first version has one look.
- Editing Apple's JSON by hand.
- Recipes, podcasts, maps, pull quotes, and videos as the cover.
- Copying the original's 150 or so design options.
- Paid articles (`isPaid`): not in Apple's current documentation.
- Editing or posting anything from Apple News back to Teme.

## What would make it a failure

- An article taken down in Teme that stays on Apple News with nobody told.
- Duplicate articles.
- A setup only a developer can finish.

## Constraints

- Teme's contracts only, no Composer libraries.
- Apple fetches pictures from the site's public address. A site on a local address can send words, but Apple can't load its pictures.

**What Teme lacks.** Each is filed, and none is worked around. Until Teme has it, the plugin does without and says so.

| Issue | Missing | Until then |
|---|---|---|
| temecms/teme#1762 | A `DELETE` request | An article that should be gone is "Still on Apple News" |
| temecms/teme#1763 | Addresses of pictures, audio and video in an article | They are left out and listed |
| temecms/teme#1764 | An article's field listing the channel's sections | Sections come from rules |
| temecms/teme#1765 | Hearing a live change made in quick edit | Apple gets it at the next publish or Send now |
| temecms/teme#1766 | A published article's categories and byline | No byline. An article with unpublished changes waits, because its published categories aren't known |
| temecms/teme#1767 | A permission on a list action | Everyone who may edit sees the button; the job refuses those without the permission |
| temecms/teme#1768 | A panel on every content type | The panel is on Posts and Pages |
| temecms/teme#1769 | A setting listing the channel's sections | Articles no rule matches go to the channel's own default section |
| temecms/teme#1770 | Whether a failed request ever left | A create with no answer is "Not sure" |
| temecms/teme#1771 | The address of a link to a category, a person or a file | The link is sent as its words |
| temecms/teme#1773 | A term's slug from its ID | The original's automation rules aren't imported, and the report says so |
| temecms/teme#1774 | An importer writing type and term settings | Content types and excluded categories aren't imported, and the report says so |
| temecms/teme#1775 | A job counting as started when it starts | Each job reports progress first |
| temecms/teme#1776 | A renamed term's old slug | Choose a renamed category again; the settings say so |
| temecms/teme#1772 | Sending a new plugin's notices in Teme's testing kit | Tests only: they start a fresh request |

In the code, each place reads `Teme gap: temecms/teme#<number>`, with one sentence on what goes there. A test checks that every marker is in `FINDINGS.md` and every open gap there has its marker, so none is forgotten when Teme catches up.

Changed on 26/12/2026: 0.1.0 is released and listed before #1762 and #1763 are in Teme, as an early version whose page says what it can't do. `requires.teme` names the plugin kit, `^1.36`, and rises when a gap is closed.

## Approaches

1. **Fresh, from Teme's blocks to Apple's components (chosen).** Little code, and fits Teme's screens. Apple's odd cases have to be found by testing.
2. **Port the original.** Years of fixes, but it reads WordPress HTML, its screens and storage would be rewritten anyway, and the plugin would have to be GPLv3 or later.

## Names

Package `krafty-sprouts/apple-news`, code `apple-news`, label "Publish to Apple News", PHP namespace `KraftySprouts\AppleNews`, licence GPL-2.0-or-later. Not affiliated with Apple, and the README says so.

## Setting it up

The plugin has its own area, "Apple News", with the pages Articles and Rules, and Settings last.

| Setting | Kind | Default |
|---|---|---|
| Channel ID | text | |
| API key ID | text | |
| API key secret | secret | |
| Content types | types, several | Posts |
| Send when published | yes/no | on |
| Update when changed | yes/no | on |
| Remove when unpublished, trashed, deleted or made private | yes/no | on |
| Never send these categories | category terms, several | none |
| When part of an article can't be sent | send without it / don't send | send without it |
| Body, heading fonts | select of fonts Apple has | Apple's system fonts |
| Body size; text, heading, link and background colours | number, colours | plain, readable defaults |
| Show date / excerpt / featured image | yes/no each | on |
| Text at the end of each article | text | empty |

Saving a new channel, key ID or secret checks the connection by itself, so there is nothing else to press, and a banner says what is missing until it works.

Buttons: **Check connection** (reads the channel, says its name, and refreshes its sections) and **Send existing articles** (asks first; works through published articles of the chosen types that were never sent, in small runs).

Articles no rule matches go to the channel's own default section.

Dark mode is left to Apple, which adapts colours by itself.

## Rules

A rule says: articles in these categories or tags get this section, and optionally "sponsored", "made with AI", or never sent. Rules are records in the area, each with a form and an order number. All matching rules' sections are used together; for the other values the first matching rule that sets one wins. What someone sets on the article itself wins over every rule, except that a "never" from any rule or excluded category is only overridden by "always" on the article.

Sections are chosen by name from the list the last connection check brought.

## In the editor

Fields in the side panel, "Apple News", kept with the article:

- Send to Apple News: follow the settings / always / never
- Section: once Teme allows it (#1764)
- Audience: not set / kids / general / mature
- Hidden from feeds, Sponsored, Preview only, Made with AI

A panel shows where it stands:

    Live on Apple News
      Last sent      25/12/2026, 14:20
      Left out       1 custom HTML block
      Address        https://apple.news/...
    [ Send now ]  [ Remove ]  [ Check status ]

Send now sends the **published** version, never the draft; for an unpublished article it says to publish first.

Two permissions:

- **Publish to Apple News** (editors and authors): the panel and the list action, for articles they may edit.
- **Manage Apple News** (editors): the area, with everyone's articles and the rules.

Settings stay with whoever manages plugins.

The content list gets an "Apple News" column with the state, and "Send to Apple News" for one or many rows. Teme shows that action to everyone who may edit, so the job itself checks the permission and refuses.

The panel is on Posts and Pages (#1768). Another chosen type still gets the fields, the column and the list action.

## States

| State | Meaning |
|---|---|
| Not sent | Never sent |
| Removed | Taken off by someone here; not sent again by itself |
| Processing | Apple has it and hasn't finished |
| Live | Apple says it is live |
| Live, not updated | It is on Apple News, but a rule, category or type now says never, so it gets no updates |
| Refused | Apple or the plugin refused it, with the reason in plain words |
| Not sure | A create got no answer, so it may or may not have arrived |
| Still on Apple News | It should be gone, and removing it hasn't worked yet |
| Taken down | Apple took it down |

Teme's own screens show a waiting job; the plugin doesn't record one, since Teme doesn't say when a waiting job is cancelled.

## Sending

**What sends an article by itself**

| What happens | Result |
|---|---|
| Published for the first time | created, when "Send when published" is on |
| Changed, and on Apple News | updated, when "Update when changed" is on |
| Changed, and never sent | nothing: fixing an old article never posts it. "Always" on the article does |
| Unpublished, trashed or private, then public again | created again, if it was on Apple News before |
| Removed by hand | nothing, until someone presses Send now, even when Apple couldn't be asked yet |
| First published as private, or taken down before its first send ran | sent once it is public |
| A tag changed in a draft of a live article | nothing until the draft is published |
| "Send existing articles" pressed | every article never sent, whatever the switch for new ones says |
| Categories or tags changed on a live article | updated, like any change |
| Imported | nothing |

**The steps**

1. A hook (`ContentPublished`, `ContentRestored`, `ContentVisibilityChanged` to public, `TermAssigned`) queues `send-article`. It only decides and queues.
2. The job takes the article's own lock, a row in the plugin's table that expires, so two jobs never send one article at once. It checks the article is still public.
3. It works out the options: the article's own, then rules, then settings. "Never" stops here. An article already on Apple News becomes "Live, not updated" and is left there for a person to remove; nothing is taken down as a side effect of changing a rule.
   Hidden, sponsored and preview always go out as yes or no, because Apple keeps whatever an update leaves out.
4. It builds the document and a checksum of the document and metadata. The same checksum as last time sends nothing.
5. No Apple ID: it records "create started", checks once more that the article is public, then creates. Otherwise it reads the article for its current revision, then updates.
6. It keeps Apple's ID, revision, address and state, and what was left out.

A job that finds "create started" and no answer, because the last run was cut off, becomes Not sure rather than creating again.

**Categories.** They are read as the person the job runs for, and only when the published version is also the working copy, because then they are the published ones. Otherwise the article isn't sent: Refused, with the reason. An excluded article is never sent by accident.

**Byline.** Left out until Teme gives the published one (#1766). What a plugin can read today misses people without an account, so a byline built from it could name the wrong person.

Every five minutes a schedule asks Apple about articles still processing, and stops asking after a day.

**What Apple answers**

- **Wrong revision** (400 or 409): read again and update once more, then Refused.
- **Not found on update**: it was deleted at Apple, on purpose as far as we know. It becomes Removed, and isn't posted again by itself.
- **202 on update**: Apple optimised the article and didn't apply the update. Say so; don't retry.
- **429**: queue again after `Retry-After`, up to a day.
- **5xx or no answer on update, read or removal**: the job's ordinary retries.
- **No answer on create**: Not sure, never retried alone. Teme doesn't say whether the request left (#1770), so this can also show when it never did. It is sent again only from the panel, with the box ticked that says it isn't in News Publisher; never from a list or by itself.
- **Duplicate, title too long (over 200), only preview allowed, wrong key**: Refused, with a sentence saying what to do. A wrong key or clock also sends a notice to the people who manage plugins, once until a request works again.

## Removing

`ContentUnpublished`, `ContentTrashed`, `ContentDeleted` and `ContentVisibilityChanged` (away from public) queue `remove-article`, under the same lock. The Apple ID is kept until Apple confirms (204, or not found). When it can't be removed, the article stays listed as "Still on Apple News", with its last known title, and the people who may manage Apple News get a notice.

An article Apple never confirmed (Not sure), or one taken down while the key is missing, is told to people too: it may still be there.

Before sending or removing, a job checks what the article is now, so publishing and unpublishing quickly ends in the right place whatever order the jobs run in.

## Talking to Apple

Host `news-api.apple.com`, agreed when the plugin is enabled. Requests are signed with HHMAC: HMAC-SHA256 over method, address, date, then content type and body for a POST, keyed with the base64-decoded secret. The multipart body is built by the plugin and sent with `postRaw`, because the exact bytes are signed. Secrets never reach a log, a job's payload or an error message.

## From Teme's blocks to Apple's

| Teme | Apple |
|---|---|
| Title, excerpt, date | title, intro, byline (the date; names need #1766) |
| Featured image | header photo and thumbnail |
| Paragraphs, lists, bold, links and so on | body, as Apple's HTML; neighbours joined into one body |
| Task list | list with ☐ and ☑ |
| Heading 2 to 4 | heading2 to heading4 |
| Quote | quote |
| Table | htmltable |
| Code, snippet | body with `pre` and `code` |
| Callout | container with a background |
| FAQ, Steps | body, with the questions and step titles in bold |
| Divider | divider |
| Button | link_button |
| Image, gallery | photo with caption, gallery (needs #1763) |
| Audio, video | audio, video (needs #1763) |
| Embed: YouTube, Vimeo, Dailymotion | embedwebvideo |
| Embed: X, Instagram, Facebook, TikTok | tweet, instagram, facebook_post, tiktok |
| Any other embed | a link to it |
| Custom HTML, imported blocks, other plugins' cards, anything unknown | left out and listed |

Links to other articles are stored by ID; each becomes its public address, or plain text when it isn't public. Only the HTML tags Apple accepts are ever written, built from the blocks and escaped, never copied from the article.

The document names format version 1.31, uses the item's ID as its identifier, and gives the article's address as the canonical one.

Each block type has its own small converter, so one can be tested or added alone.

## What it keeps

- `apple_news_articles`: item ID, title, Apple ID, revision, address, state, reason, what was left out, checksum, whether it was removed by hand, the lock, when sent.
- `apple_news_rules`: the rules and their order.
- `apple_news_sections`: the channel's sections, by name.

Choices made on an article are kept with the article by Teme, not in these tables.

## Coming from WordPress

Declared to Teme's import: the options `apple_news_settings` and `apple_news_automation`, and the original's `apple_news_*` values on posts and pages. Brought across: the channel and key, the automatic choices, each article's Apple ID, address and choices. An imported article with an Apple ID is updated, not posted again. Looks aren't brought. An article the original marked as deleted comes across as Removed. A section chosen on one article waits for Teme to allow that field, and is counted in the report. An import from a file carries no options, and one started from the command line has no person to save settings for, so the report says the key and rules must be entered by hand.

An imported article isn't sent just because it was imported.

## Code standards

- Every PHP file opens with Teme's file header, before `declare(strict_types=1)`: one to three sentences on what the file is for, `@package krafty-sprouts/apple-news`, `@since`, `@license GPL-2.0-or-later`. No author, year or copyright.
- Every class has a docblock saying what it is for. Every public method, constant and property says what it does or answers, with `@since`. A later change adds its own `@since` line.
- `@since` is the plugin's version that first held it: 0.1.0 for all of the first version.
- Comments say why, not what: an Apple rule, with where it is documented, or a Teme limit, with its issue.
- Every word a person sees goes through `__()`.
- Pint, PHPStan and Pest, as Teme uses them. A test checks that no file lacks its header.

## Testing

- Test-first, with Teme's testing kit against the database `apple_news_test`, from the local Teme site, as the workshop's rules say.
- Converters: a document in, exact Apple JSON out, for every row above.
- Signing: checked against a fixed key, date and body worked out separately.
- Each answer from Apple listed above, using the kit's fake outbound door. No test reaches Apple.
- Someone without the permission can't send or remove, from the list action included.
- Every row of "What sends an article by itself", two jobs at once, and a run cut off after "create started".
- Before release: a real run against an approved channel, with Preview only on, from a site Apple can reach. That needs a channel and is the maintainer's to arrange.

## Left to the builder

File layout, the exact wording of messages, which Apple system fonts to list, the default colours, and how many articles each run of Send existing articles takes.

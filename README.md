# Publish to Apple News, for Teme

Publishes your articles to your Apple News channel, keeps them up to date, and shows where each one stands.

Not made by Apple, and not affiliated with it. "Apple News" is a trademark of Apple Inc.

**This is an early version.** Before you use it, know that:

- it can't take an article down from Apple News: you delete it in News Publisher yourself;
- it sends the featured image, but not the pictures, audio or video inside an article;
- it doesn't send the writer's name;
- its tests run against a stand-in for Apple News. It hasn't been tried on a live channel yet, so start with one article marked **Preview only**.

The first three wait for something in Teme: see [What it can't do yet](#what-it-cant-do-yet).

## What it does

- Sends an article when it is first published, and updates it when it changes.
- Turns Teme's own blocks into Apple News Format: text, headings, lists, quotes, tables, code, callouts, buttons, questions, steps, YouTube, Vimeo and Dailymotion videos, and posts from X, Instagram, Facebook and TikTok.
- Says plainly what couldn't be sent, and why.
- Shows where each article stands: in the editor, on a page of its own, and in the content lists (turn on **Apple News** under **Columns**).
- Files articles in your channel's sections by category or tag, with rules you write.
- Never posts an article twice. When Apple doesn't answer, it says it isn't sure, and leaves it to you.

## Setting it up

You need an [Apple News channel](https://support.apple.com/guide/news-publisher/), and to be its administrator.

**Before you connect:** once it is connected, every new article of the chosen types is sent. To look around first, turn off **Send new articles** in the settings.

1. Open News Publisher at [icloud.com](https://www.icloud.com), then **Settings**, **Apple News API**, and click **Get an API Key**.
2. Apple shows a channel ID, a key ID and a secret. It shows the secret only once.
3. In Teme, open **Apple News**, then **Settings**, paste the three, and save.

Saving checks the connection, and **Tools › Jobs** says which channel it reached. That is all: the next article you publish goes to Apple News.

To send what you published before, use **Send existing articles**. Articles you never sent stay off Apple News when you edit them.

Until Apple approves your channel it takes only previews: tick **Preview only** on an article to try it.

Apple fetches your pictures from your site, so the site must be one anyone can reach.

## On one article

In the editor's side panel, under **Apple News**: always or never send it, its audience, and whether it is sponsored, made with AI, hidden from feeds or a preview. These count once the article is published.

The **Apple News** panel shows where the article stands, and has **Send now**, **Check status** and **Remove**.

## Who may do what

- **Publish to Apple News** (editors and authors): send and remove the articles they may edit.
- **Manage Apple News** (editors): see every article, remove any of them, and write the rules.
- The settings are for whoever manages plugins.

## If you rename a category

Rules and the categories that are never sent remember a category by its address. If you change that address, choose the category again in both places ([temecms/teme#1776](https://github.com/temecms/teme/issues/1776)).

## Coming from WordPress

If your site used the plugin Publish To Apple News, turn this one on before you import. It brings the channel and its key, the switches, and which Apple article each post is, so nothing is posted twice. The report lists what to set again by hand.

## What it can't do yet

Each waits for something in Teme, and none is worked around. The full list is in [FINDINGS.md](FINDINGS.md).

- **Take an article down.** When you unpublish an article here, it is listed as still on Apple News, and you are told to delete it in News Publisher ([temecms/teme#1762](https://github.com/temecms/teme/issues/1762)).
- **Send the pictures, audio and video inside an article.** The featured image goes; the rest are listed as left out ([temecms/teme#1763](https://github.com/temecms/teme/issues/1763)).
- **Show who wrote it** ([temecms/teme#1766](https://github.com/temecms/teme/issues/1766)).

## Support

Questions and faults: [the plugin's issues](https://github.com/Krafty-Sprouts-Media-LLC/apple-news/issues).

## Licence

GPL-2.0-or-later. What it does was modelled on the WordPress plugin [Publish To Apple News](https://github.com/alleyinteractive/apple-news); none of its code is used.

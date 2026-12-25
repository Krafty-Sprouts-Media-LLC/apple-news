# Findings: where Teme got in the way

None is worked around. In the code, `Teme gap: temecms/teme#<number>` marks where each will fit. When one is fixed, write `Fixed in Teme <version>` on its Issue line and take its marker out.

## 1. No DELETE request through the outbound door

Apple News removes an article only with `DELETE /articles/{articleId}`. `OutboundHttp` has GET and POST only.

- Issue: temecms/teme#1762
- Until it's fixed: an article that should be gone is listed as "Still on Apple News". The first release waits for it.

## 2. No address for the pictures and files inside an article

`ItemBody` gives an image, gallery, audio or video block's media ID, and nothing turns it into an address.

- Issue: temecms/teme#1763
- Until it's fixed: those blocks are left out and listed. The first release waits for it.

## 3. An article's own field can't take its choices from the plugin

The manifest's schema allows `"choices": "plugin"` on a `searchSection` field; `SeoValidator` refuses the key and asks for `options`.

- Issue: temecms/teme#1764
- Until it's fixed: Apple News sections come from rules only.

## 4. Quick edit changes a live article without announcing it

`UpdateContentDetails` can put a new title, slug, author or date live, and announces only changed terms.

- Issue: temecms/teme#1765
- Until it's fixed: such a change reaches Apple at the next publish or Send now.

## 5. A published article's terms and byline can't be read

`ItemBody` has neither. `draft()` gives the working copy's terms, and leaves out credited people with no account.

- Issue: temecms/teme#1766
- Until it's fixed: no byline is sent, and an article with unpublished changes isn't sent.

## 6. A list action has no permission

Everyone who may edit an item sees the button.

- Issue: temecms/teme#1767
- Until it's fixed: the job refuses people without the plugin's permission.

## 7. A panel can't be on every content type

`editorPanels[].types` must name each type.

- Issue: temecms/teme#1768
- Until it's fixed: the panel is on Posts and Pages.

## 8. A settings select can't take its choices from the plugin

`OffersSettingChoices` serves `switches` alone.

- Issue: temecms/teme#1769
- Until it's fixed: articles no rule matches go to the channel's own default section.

## 9. A failed request doesn't say whether it left

`RequestFailed` is the same for a refused connection and a timeout.

- Issue: temecms/teme#1770
- Until it's fixed: a create with no answer is "Not sure" and is never retried alone.

## 10. No address for a link to a category, a person or a file

Links are stored by ID, and only an item's address can be read.

- Issue: temecms/teme#1771
- Until it's fixed: such a link is sent as its words.

## 11. The testing kit can't send a plugin's notices in the test that enables it

Teme's list of notice kinds is built before the plugin is enabled. A real site isn't affected.

- Issue: temecms/teme#1772
- Until it's fixed: the tests that need notices start a fresh request after enabling, in `tests/Support/Told.php`.

## 12. A term's slug can't be read from its ID

The import says which term a WordPress one became by ID; everything the plugin compares uses slugs.

- Issue: temecms/teme#1773
- Until it's fixed: the original's automation rules aren't brought, and the import's report says to make them again.

## 13. An importer can't write the plugin's term and type settings

- Issue: temecms/teme#1774
- Until it's fixed: the content types and the excluded categories aren't brought, and the report says so.

## 14. A job that has started still holds its unique key

Teme counts a run as waiting until its handler calls `progress()`, so a second publish during a send would be dropped.

- Issue: temecms/teme#1775
- Until it's fixed: each handler reports progress as its first step, as the jobs guide asks anyway.

## 15. A renamed category's old slug isn't given

The excluded categories and the rules are kept by slug, and Teme doesn't say what a renamed term's slug was.

- Issue: temecms/teme#1776
- Until it's fixed: after renaming a category's address, choose it again in the settings and rules. The settings and the README say so.

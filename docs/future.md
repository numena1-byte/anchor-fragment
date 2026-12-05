# To look at in a future revision

## Draft box: partial matches are silent (noted 2 Dec 2026)

A quotation that matches nothing well (status `partial`) gets no flag in the draft box, whatever paragraph number is typed after it. Example: the 1997 wording of CCC 2352 ("lessen, if not even reduce to a minimum, moral culpability"), cited as AL 302 or AL 305. The index holds the current CCC wording (as hashed word runs; the plugin keeps no paragraph text of web-page documents), so the best match is only partial, and "Wording differs" fails because AL quotes only part of the sentence.

Ideas, in the order to try them:
1. Flag "Wrong citation" when the best match is a different paragraph and clearly better than the cited one, even if only partial. Count the effect on the archive (read-only) first, and log it in parser-log.md.
2. Add the 1997 wording of CCC 2352 to data/catechism-editions.json, so "Old wording" fires. Needs the text.
3. AL to CCC cross references (AL 302 quotes CCC 2352). The xref table only holds CCC footnotes, CCC to other documents.

## Inline quotation button: pick sentences (noted 4 Dec 2026, not built)

Built in 0.23.2: an "Inline" checkbox in the Insert quotation dialog. Ticked, the paragraph appears in a text box; the author trims it to the words needed, and it is inserted in the sentence in curly quotation marks with the linked source after it (inner double quotation marks become single). The box warns past 700 characters. The author has to do the trimming, and may decide it is not worth it; try it in real use first.

Idea for a later version: after "Find passage", split the paragraph into sentences and select the first one; "+ next sentence" and "- last sentence" buttons (or clicking a sentence to start there) extend the selection, with a counter ("212 / 700 characters") that stops the extension at the limit. Contiguous sentences only; skipping one would need an ellipsis, which the checker already reads. The splitter should err on the side of not splitting ("St. Thomas", "no. 291", stops inside quotations); the text box stays as a fallback. About an hour or two of work, no parser or graph change.

The 700-character limit is the parser's own limit for a quotation inside running text (block quotations have none). Archive count on staging, 4 Dec 2026, all text between quotation marks outside blockquotes, 3,372 published posts: 21,107 with curly marks (mean 13 words, median 6, 90% under 34 words, 58 over 700 characters = 0.27%, 7 over 1,500) and 5,498 with straight marks (221 over 700 characters, probably false pairings from a missing closing mark). If the limit is ever raised it should be raised in the parser for curly marks only, with the whole-graph comparison, so the box, the button and the graph keep one rule. First list the 58 and see how many cite a Vatican paragraph.

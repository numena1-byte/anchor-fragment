# To look at in a future revision

## Draft box: partial matches are silent (noted 2 Dec 2026)

A quotation that matches nothing well (status `partial`) gets no flag in the draft box, whatever paragraph number is typed after it. Example: the 1997 wording of CCC 2352 ("lessen, if not even reduce to a minimum, moral culpability"), cited as AL 302 or AL 305. The stored document text and the index hold the current CCC wording, so the best match is only partial, and "Wording differs" fails because AL quotes only part of the sentence.

Ideas, in the order to try them:
1. Flag "Wrong citation" when the best match is a different paragraph and clearly better than the cited one, even if only partial. Count the effect on the archive (read-only) first, and log it in parser-log.md.
2. Add the 1997 wording of CCC 2352 to data/catechism-editions.json, so "Old wording" fires. Needs the text.
3. AL to CCC cross references (AL 302 quotes CCC 2352). The xref table only holds CCC footnotes, CCC to other documents.

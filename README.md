# anchor-fragment
Commentary anchor plugin for Wordpress. Focused on Vatican documents for now. Local for individual sites and open to other sites via AT Protocol.

## Layout

* `anchor-fragment/` – the WordPress plugin (this folder is what gets installed)
* `tests/run.php`, `tests/match.php`, `tests/ingest.php` – local tests for the parser and fragment builder, the matcher, and the multi-page fetch (`php tests/run.php anchor-fragment`, and so on). `node tests/afetch.mjs anchor-fragment` tests the expired-token retry; `tests/shortcode.php` tests the link shortcode and the inline quotation; `tests/semantic.php` tests the second opinion; `node tests/worker.mjs` tests the reference Worker.
* `worker/af-semantic-worker.js` – a reference second-opinion service (a Cloudflare Worker). Not part of the plugin.
* `dist/anchor-fragment.zip` – built copy of the plugin, used to install on a staging site with `wp plugin install <raw URL pinned to a commit> --force`. It is build output: rebuild it from `anchor-fragment/` whenever the plugin changes.

## Status

Prototype. Staging only.

* Fetches Vatican documents on the server, finds numbered paragraphs and builds `#:~:text=` links to them.
* Matches quotations in posts to the paragraph they came from, using a hashed index of 5-word runs.
* 11 single-page documents (encyclicals, Vatican II texts, Dilexi te) plus the Catechism, which is about 370 pages and is fetched from the test page in a resumable job.
* Not yet: canon law (locators like "Can. 1234 §2"), other languages.

## Second opinion (optional, 0.13)

When an author cites a paragraph and the quoted words are not in it, the cause is either a wrong cite or a faithful translation, and comparing runs of words cannot tell which. A second-opinion service compares meaning instead.

The plugin does nothing here until a site owner enters the address and key of such a service (Tools > Anchor Fragment Test > Second opinion) and presses the button. For each citation the words could not confirm (`not_found`, or a typed cite in a translation post) it sends the quotation, the cited document (id, title, address) and the paragraph number, and nothing else. The service answers with signals; the plugin applies its own rule and, when a model reads the cited paragraph as a faithful translation and the paragraph is close enough in meaning (0.13.1: at least 50% similar, at any rank, because short quotations rank badly), marks the edge `semantic`. A very close paragraph that a model nonetheless sees as different is left as unclear, since it may be another English translation. That status is never `high`, and it is not in the default view. Anything else leaves the edge as it was, with the answer shown beside it on the review screen.

The request and answer format is in the header of `anchor-fragment/includes/class-af-semantic.php`. `worker/af-semantic-worker.js` is a service that follows it: create a Cloudflare Worker, paste the file, add a Workers AI binding named `AI` and a secret named `KEY`, deploy, and enter the Worker's address and the key on the test page. It reads only vatican.va pages, and only documents whose paragraphs are numbered. For the Catechism, which spans many pages, the plugin reads the cited paragraph itself and sends it with the quotation (`passage`); A PDF (Amoris laetitia) is handled the same way, using the paragraph text an author added from it on this site (its HTML page on vatican.va is only a cover); paragraphs with no text added are not asked. Quotations whose words were found in a document the registry does not hold, and very short ones, are not sent.

## 0.13.1

Cites of a work the registry does not hold ("(EV 56)", "HV no. 20") are no longer attached to a registered document named in the same sentence. Donum veritatis, Evangelium vitae and Humanae vitae are registered; `DV`, shared by Dei verbum and Donum veritatis, is settled by the words, or by the document named just before. The second-opinion rule is as above, answers made under the 0.13.0 rule are read again under the new one from the signals they kept, and the Worker takes a `passage` for multi-page documents. Redeploy `worker/af-semantic-worker.js` to use these.


## 0.13.2

Humanae vitae, Evangelium vitae and Donum veritatis print a signature line and the notes after the last numbered paragraph. The parser read all of that as part of the last paragraph (HV 31 came to nearly 7,000 characters), so a quotation matching a footnote was pinned on it. A document can now name where its last paragraph ends (`parse.end_at` in the registry, a regular expression); the three documents end at "Given in/at ..." or "NOTES". Documents are fetched again when their parse options change, so the three need "Fetch" once on the test page.

## 0.14.0

A new screen, Tools > Citations to fix, lists the quotations whose cite and words disagree (or whose cite could not be found, or whose words fit several paragraphs). One card per quotation, grouped by post: what you cited, where the words are, a plain-words diagnosis (next to the cited paragraph, same document, another document), links to both paragraphs on vatican.va, a side-by-side comparison of the two paragraphs with the quoted words highlighted, and a link to edit the post. Nothing in a post is changed. For each card you can record "my cite is right", "the cite needs fixing" or "ignore"; the card leaves the to-do list and the choice can be undone. A decision survives matching the post again. Filters: kind, to do / decided, document, words in the title. "Download these as CSV" saves the list.

## 0.14.1

A cite that starts the sentence right after a quotation and is its subject ("... Catechism 1735 concerns freedom and culpability") is now a mention of that paragraph, not the quotation's source. Before, it was attached to the quotation just ended, so a footnote quoted from a pope's text (which merely names the Catechism paragraph) showed up as "cited Catechism 1735, not found". Cites in brackets or ending the sentence after the quotation are unaffected.

## 0.14.2

- **Earlier wordings of revised paragraphs.** The Catechism's no. 2267 (the death penalty) was rewritten in 2018, and the vatican.va text is the new one, so posts quoting the 1997 wording showed up as "not found". The plugin now ships `data/catechism-editions.json`: hashed five-word runs (never text) of the old no. 2267, merged into the Catechism's index when matching. A quotation of the old wording matches paragraph 2267 as usual. The file can take other paragraphs and other revised documents.
- **Context on the review cards.** Each card on Tools > Citations to fix now shows a few words either side of the quotation, so you can see what the cite was read from. It appears once the post is matched again.

## 0.16.1

On "Citations to fix", the filters are named "Citation and text disagree" and "Text not found".

## 0.32.0: Related citations ranks on stronger evidence

A post that shares a single text with this one is no longer enough, unless few other posts cite that text. Each shared text counts for its rarity (1 / ln(2 + n)^2, n = other posts citing it). The total is divided by the geometric mean of the two posts' sizes, so a long post that shares one text is not as close as a short one, and a small bonus rewards posts that cite the same documents. A post qualifies with at least two shared texts, or with one text that makes up at least half of what this post cites (so a post that cites a single text is related to others citing it); weaker matches are left out, so a post may show fewer cards, or none.

## 0.31.1

Cited in this post: the documents sit side by side and wrap, using the full width of the box.

## 0.31.0: one box, cited texts first

The Related citations block is now one box with two parts: "Cited in this post" first (each document with its texts as small tags), then "You may also like…" (the carousel of posts that cite the same texts). Each part is its own method (`AF_Related::cited_part()`, `AF_Related::related_part()`), and the option `af_related_parts` (default `cited,related`; `related,cited` swaps them; one name shows only that part) or the `af_related_parts` filter controls which appear and in what order. To use this in place of a theme's own related posts, switch the theme's off (in Hueman Pro: Customizer > Single post > Related posts).

## 0.30.2

Related citations: no list bullets beside the carousel cards.

## 0.30.1

Related citations: card links and buttons keep their own look against theme link styles.

## 0.30.0: Related citations after each post

Every post (and page) that has confident citations gets a block after its text: a carousel of other posts that cite the same texts (headline, featured image, date, and the texts they share), and a list of the documents the post cites. Only confident citations count. Posts are ranked by shared texts, with a text that many posts cite counting for less than a rare one. The carousel has a switch between "Across the site" (the default) and "Same author"; an "Other sites" tab appears only when something supplies AT-record results through the `af_related_cross_site` filter (returning a list of { title, url, image, date, site, shared[] }). Turn the block off with the option `af_related` set to 0 or the `af_related_enabled` filter; the option `af_related_scope` set to `author` makes the author tab the default. Results are cached for six hours.

## 0.29.0: document cloud per author

Citation views gains "Document cloud per author" (one small cloud per author with at least 8 posts, sized by that author's own posts). (0.29.0 also had a cloud of all documents; it was dropped as not adding much beyond the bar chart. docCloud() is still in views.js, switched off.)

## 0.28.0: Citation views trimmed to five

Citation views shows five views for now: Most cited documents (renamed from "Which documents get cited"), Most cited texts, Citations over the years, Documents cited together and Texts cited together. The match-confidence chart, the companions card, the topics grid and card (tags, authors, categories) and the heat strips are switched off in the page but still in the code (assets/views.js and class-af-views.php), so they can be turned back on.

## 0.27.0: by author and category

On Citation views, the topics grid and the "What a topic cites" card have a "By tag / author / category" switch. By author shows what each writer cites (is there a distinctive canon per author?); by category does the same for categories. Everything else works as for tags: click a cell for its posts, a name for its texts, hide rows with ×. Hidden rows are remembered per grouping, in the browser only.

## 0.26.0: topics from tags

Citation views uses the posts' own tags as topic signals (no topic data to maintain; the af_views_taxonomies filter can add categories). Three additions:

- **Topics and the documents they cite:** a grid with a row per tag (40 busiest, at least 8 posts in the graph) and a column per document; each cell is the posts under the tag that cite the document, shaded by share of the tag's posts; click a cell for the posts. Tags that are really people, series or formats can be hidden with the cross (remembered in the browser only).
- **What a topic cites:** pick a tag and see the texts its posts cite, most cited, or most distinctive (lift: how many times more often a text turns up under the tag than across all posts).
- **Companions card:** shows the tags of the posts that cite the chosen text; each tag opens the topic card, and the topic card's bars open the companions card.

Data: GET /anchorfrag/v1/views (adds "topics") and GET /anchorfrag/v1/views/topic?tag=&doc=.

## 0.25.2: bars show lift when ranked by distinctiveness

In "What a text is cited with", the bars show posts in common for "most often" and lift (times more often together than chance) for "most distinctive".

## 0.25.1: fix

The companions route and its address were missing in 0.25.0 (the card could not load); added. Citation views now also builds REST addresses correctly on sites with plain permalinks.

## 0.25.0: what a text is cited with

Citation views gains a card for one text: pick any cited text (type it, e.g. "amoris-laetitia 303") and see which other texts the same posts cite, as a bar chart. Two rankings: "most often" (posts in common) and "most distinctive" (lift: how much more often the two texts appear together than their own popularity would explain, so very popular texts do not crowd out real companions). Click a bar for the posts that cite both, with a button to look at that companion next. Data: GET /anchorfrag/v1/views/neighbours?doc=&loc=.

## 0.24.3: terminology

Words used on screen: posts cite documents. A section of a post is a "paragraph"; a section of a document is a "text" (headlines may be exceptions). Citation views follows this now; the other screens still say "paragraph" for document sections and will be changed as they are touched.

## 0.24.2: registry ids as labels

Citation views labels documents by registry id ("dei-verbum") instead of the short code, because two documents share "DV".

## 0.24.1: patterns when colours run out

In Citation views, documents beyond the 14 palette colours reuse a colour with a pattern (stripes, then dots, cross-hatch, lines), in the charts and on the network circles.

## 0.24.0: Citation views

Tools > Citation views draws the citation graph. Charts (Chart.js): posts per document, how sure the matcher is, citations per year, the most cited paragraphs (click for the posts). Heat strips: one per document, each paragraph shaded by the posts that cite it. Networks (Cytoscape.js): documents cited together, and the forty most cited paragraphs cited together. A selector switches between confident matches and the wider set with weaker ones. Both libraries ship in assets/vendor (MIT licences included) and load only on that page. Data: GET /anchorfrag/v1/views.

## 0.23.3: expired page token

An editor tab or the "Citations to fix" page left open for many hours could show "Cookie check failed": WordPress gives each page a security token that expires, and the box, the quote dialog, the Yes/No answers and the fix page kept sending the old one. They now ask WordPress for a fresh token and repeat the request once. If that fails too, the login itself has expired and the message says so: "Your login has expired. Log in again in another tab, then try again." (`assets/af-fetch.js`, tested by `node tests/afetch.mjs anchor-fragment`.) The Anchor Fragment Test page under Tools has its own requests and is not changed.

## 0.23.0 to 0.23.2: link shortcode, inline quotation

* **`[af]` shortcode.** `[af doc="AL" p="291"]as Francis says[/af]` turns the words into a link to that paragraph on vatican.va (with the paragraph highlighted, like the cite links). `[af AL 291]words[/af]` works too, and so does a shortcode with no words, `[af doc="AL" p="291"]`, which reads "AL 291". The document can be its short code, title, alias or registry id. It is typed by hand; there is no button for it.
* **It only links.** It quotes nothing and checks nothing about the words inside it. The graph records it as a `mention` of that paragraph with basis `link` (not reviewed, like other mentions). A shortcode with no words that comes right after a quotation reads as that quotation's cite.
* **The draft box** flags a shortcode that names a document the registry does not have or a paragraph the document does not have; the shortcode itself is marked in the editor. Curly quotes pasted from Google Docs or Word are read.
* **Inline quotation.** The "Insert quotation" dialog has an "Inline" checkbox. Ticked, it inserts the paragraph in curly quotation marks with the source in brackets after it, in the sentence at the cursor, instead of a block quotation. Ticking it shows the paragraph in a text box so you can cut it down to the words you need (0.23.2); the source is added after them. The citation check reads an inline quotation of up to 700 characters, so the box warns when it is longer. The matcher reads it like any quotation with a typed cite. (0.23.1: quotation marks inside the paragraph become single ones, so a paragraph that itself quotes, like Amoris laetitia 291, is read as one quotation and not four.)
* The match of existing posts is unchanged: no post in the archive uses the shortcode, so a rebuild moves nothing.

## 0.17.0 / 0.17.1: Citation check box in the classic editor

A box called "Citation check" in the right-hand column of the classic editor (posts and pages). When you pause typing for about two and a half seconds, or paste, the draft is sent to `POST /anchorfrag/v1/draft-check`, which runs the same analyzer used on saved posts and lists only the strong findings:

- the cite and the words disagree (the quoted words are in another paragraph), and
- the cite names a paragraph of a document we have indexed, and the quoted words are not in that document.

Nothing is fetched, saved or written to the graph, and the text is never changed. Mentions, quotations with no cite, quotations that fit several documents, and drafts tagged or titled as translations are not flagged. Footnotes do not survive a paste from Google Docs or Word, so a cite that exists only in a footnote cannot be seen. (0.22.2: more US/UK pairs (program/programme, defense/defence, dialog/dialogue). 0.22.1: the "Wording differs" gate is 70% of the words with at least 8 matching, so a short quotation that differs at its end (11 of 14 words) is caught. 0.22.0: "Wording differs" in the box: a quotation with a firm cite whose words only partly match, where most of them (70% or more with at least 8 words in a row of matching runs, at least 12 judged) are in the cited paragraph and a short stretch is not, is listed with the words that differ and the translation-or-paraphrase question (Yes: counted in the graph; No: left out). US and UK spellings (centre/center, flavour/flavor, organise/organize) are treated as the same word; ellipses and [brackets] split the quotation so what was left out is not compared; drafts that look like translations are not compared. It uses only the stored word-run index, so the words shown are lower case and a word or two next to the difference may be marked too. A long quotation with one changed word still counts as a match and is not flagged; the flag catches the short ones. The differing words are also marked in the editor. 0.21.0 (parser): a soft hyphen (U+00AD, the invisible line-break hint a copy from a PDF or Word leaves inside words) is removed before words are compared, instead of splitting the word in two. Amoris laetitia is only available as a PDF, so copies of its paragraphs often carry them; 43 posts do. 0.20.2: the marks are a yellow highlight only, with no underline (a red wavy line reads as a spelling error). 0.20.1: the same words quoted twice are each marked at their own place. 0.20.0: the words of each problem are marked in the visual editor (a yellow highlight on the start of the quotation and on its cite), and clicking a problem's heading in the box scrolls to those words and selects them. The marks are display only (the CSS Custom Highlight API in the editor's own document): nothing is added to the post, so nothing can be saved by accident. In the Text tab only the click-to-select works. 0.19.3: a quotation that has a cite of its own is checked even when a cite borrowed from the text before it was also read, and paragraph numbers up to six digits are compared. 0.19.2 (parser): the dash cite accepts a paragraph number of up to six digits, so a mistyped "— CCC #235234" is kept as the cite and flagged. 0.19.1: a cite of two letters such as "BL #303" or "AL #999" is now checked too (it needed three letters before). 0.19.0 (parser): a blockquote whose last paragraph ends with a closing quotation mark, then a dash and a name and number in the same paragraph ("…ideal”. — AL #303"), now has that as its cite. Before, only a cite in parentheses or on a line of its own was read. 0.18.5: "Uncited quotation" is switched off (AF_Draft::$show_uncited): roughly one quotation in six in the archive has no cite, so it would be the commonest message and the least certain. The rule is kept, ready to turn back on as a quiet suggestion. 0.18.4: a draft too long to check no longer says "No quotations found". 0.18.3: when the draft has note markers ([1], a superscript number), "Uncited quotation" adds that a cite in a note cannot be seen. 0.18.2: found by testing every case in the editor: a quotation too short to place is no longer reported as "Cited text not found"; a cite that was only guessed from the quotation before it is no longer treated as the author's (a quotation with no cite of its own whose words are elsewhere is "Uncited quotation", and unmatched words with only a guessed cite say nothing); a note marker such as [1] after a quotation means the cite is in a note, so it is not "Uncited". 0.18.1: answering again with nothing undoes the answer in the graph too. 0.18.0: "Cited text not found" asks "Is this a translation or a paraphrase?" with Yes and No buttons. Yes: the editor stops flagging it and the graph counts the cite (confirmed). No: the editor stops flagging it and the cite is left out of the graph (rejected). The answer is kept with the post (post meta af_draft_answers, by quotation fingerprint, document and paragraph), is applied to the graph at once if the post is already there, and again each time the post is matched; if the quotation is edited, the question comes back. On Citations to fix a No shows as "left out of the graph". 0.17.6: three more findings: "Uncited quotation" (the words are in one of our documents and nothing names a cite for them; the heading is the paragraph to cite), "Old wording" (the words match only an earlier wording of a paragraph, as with the Catechism no. 2267 before 2018), and "Cited text not found" now asks whether the text is a translation or a paraphrase. 0.17.5: a paragraph number past the end of a document is also caught when the words were placed by the document named. 0.17.4: the four labels are "Wrong citation", "Cited text not found", "Cited document not in Registry" (a cite the plugin cannot read as any document it has) and "Cited paragraph does not exist" (a registry document with a number past its last paragraph). 0.17.3: a quotation whose words are in one of our documents, with a cite that cannot be read as any of them ("Veritatis splendor 20": a document we do not have), is flagged as a wrong citation, with where the words are. 0.17.2: each problem is headed by its anchor, with the labels "Wrong citation" and "Citation not found". 0.17.1: the box now looks for the visual editor until it finds it; in 0.17.0 it could miss the editor and only react to the Text tab.)

## What is reviewed, and what is only recorded

Reviewed (the review lists and "Citations to fix"): `conflict` (the cite and the words disagree) and `not_found` (a typed cite whose words are not in the paragraph or anywhere else we hold). Recorded in the database but not reviewed, for now: `mention` (a paragraph the author names near a quotation, not as its source), `shared` (the same words in several paragraphs, with no cite from the author), `translation`, `unchecked` and `no_index`. They stay in the graph table with their status, so they can be listed or reviewed later.

## 0.16.0

New edge status `shared`: a quotation with no cite from the author whose words are found, equally well, in several paragraphs (scripture, a prayer, a text the Catechism quotes from another document). It used to be `ambiguous`, which was listed for review as "several paragraphs fit". Nothing is wrong with these, so they are no longer on the review lists, and (unlike cross-references) they are not in the default graph view, since the post did not cite any one of those paragraphs. They are still recorded, and the filter "same words in several documents" shows them. The match result for a quotation still says `ambiguous`; only the graph changes. A graph made by an older version needs "Match all posts" with "redo posts already matched".

## 0.15.6

A sentence after a quotation that ends by introducing the next one ("Paragraph 39 of that document says:") belongs to the next quotation. It was being read as the cite of the quotation before it, in post 1732 the quoted title of a pastoral letter, which became "Catechism 39" and was not found.

## 0.15.5

A bare number with no document still makes the guess that goes by the words alone, as before 0.14.5; the second guess is added beside it, not in its place.

## 0.15.4

The second guess for a bare number is kept until another work is named, instead of being cleared by a quotation whose lead names none.

## 0.15.3

A bare number after a quotation ("(1)", "#12") is tried against two documents when there are two guesses: the one cited last, and the one named in the text before the last quotation that had no cite of its own. The quotation's words decide which counts. In 0.14.5 the second replaced the first, which lost "(1)" and "(2)" in post 16860 (an earlier Dignitatis humanae cite, overwritten by a passing mention) and "paragraph 230" in post 9914. 0.15.2's narrower rule lost the 13 Fratelli Tutti cites 0.14.5 had gained in post 11188, so it is replaced.

## 0.15.2

The document carried on to a bare number after a quotation is taken from the work named just before the quotation (the last 90 characters), not from one named further back. In 0.14.5 a document named further back replaced the one an earlier cite had set, and "(1)" and "(2)" in post 16860 stopped agreeing with Dignitatis humanae.

## 0.15.1

Snapshots tell edges apart by their basis as well, so edges of one quotation that share a document and paragraph are no longer merged; an edge that changes basis is shown as one move.

## 0.15.0

Snapshots of the citation graph, for checking what a change to the parser's rules moved. There is no screen for it: `POST /graph/snapshot?label=` saves every edge's status (no text; the six newest are kept), and `GET /graph/diff?a=<label>&b=current&transition=` lists the edges that moved with the words around each quotation. Both are for administrators and editors. See `docs/parser-log.md` for the record of what each rule change moved.

## 0.14.5

Found by comparing the whole graph under 0.14.2 and 0.14.3 (every difference: 5 cards):

- `This teaching is found in the now twice-revised paragraph 2267 of the Catechism`: a sentence that says where the quotation is found names its source.
- A bare `(#12)` after a quotation takes its document from the work named just before the earlier quotation when that quotation had no cite of its own (Dignitatis humanae, in post 3815), where it used to fall back to the Catechism.
- The other differences were correct: six "not found" cards became mentions, and two false conflicts (a cite given to the wrong quotation, and a Compendium number) went away.

## 0.14.4

Two cites that 0.14.3 wrongly turned into mentions:

- `... Never again war!” (Fratelli Tutti 258)`: a bracketed cite right after the closing mark that ends the quotation is the quotation's cite, not a cite inside it.
- `Catechism 1735 concerns freedom. It says, “...”`: when the sentence introducing the quotation is only a pronoun and a verb ("It says,"), the sentence before it counts as the introduction.

## 0.14.3

Reading what follows a quotation more carefully. A cite is no longer taken from text after the quotation when that text is the author's own sentence rather than a cite:

- "Citing Amoris Laetitia 292, he added ..." and "It's also a rejection of Lumen Gentium 25 ..." (a capitalised word that does not begin a document's name, a code, or a "cf./see").
- "(Footnote 39 says, ...)" and "(Note that ... paragraph 2296 of the Catechism ...)" (a bracket that is a sentence).
- "The revised formulation of Catechism #2267, states:" (a sentence that introduces the next quotation).
- A closing quotation mark with no opening one before it: the cite sits inside the quotation, which nested quotation marks ended early.

A bracket or a dash and a name still attribute, as before. Also, "(Compendium of the CCC 176)" is no longer read as Catechism 176, since the Compendium has its own numbers. The text after the quotation still tells which document is being discussed.

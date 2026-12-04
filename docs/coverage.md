# Coverage of the native input profile

[English](coverage.md) · [Français](fr/coverage.md)

Version 0.6 adds text transformation, propagated decorations and inter-word justification to the native paginator. **It does not yet implement complete
CSS1, CSS2 or a complete modern CSS module.** Development and qualification follow
the [CSS level sequence](css-levels.md). Existing later-level capabilities remain
explicit extensions; they do not close missing CSS1 requirements.

| Area | Implemented profile | Remaining limits |
|---|---|---|
| HTML | Explicit UTF-8 HTML5 parser, repaired tree, title/lang, headings, paragraphs, containers, inline emphasis, definition lists, images, tables and text links. Recognized HTML4 Strict doctypes remain accepted by the HTML5 pipeline. | No JavaScript, general form controls, SVG, MathML, media, ARIA remapping or arbitrary custom-element layout. |
| Cascade | Author stylesheets, catalog style/link and ordered `@import`, inline style, specificity, source order, `!important`, inheritance and global keywords. Original declarations are validated before cascading; invalid shorthands are discarded atomically in Report mode. | No user-origin sheet, layers, scope or custom properties. Reject remains strict; Report recovers selected syntax errors, not every browser error case. Escaped declaration values remain unsupported. |
| Selectors | Type/class/ID, escaped identifiers, groups, descendant/child/sibling and supported structural selectors via Symfony. Selector lists are validated atomically and their trees are bounded. | Pseudo-elements and dynamic link/interaction states remain rejected. This is not a full Selectors specification. |
| Media | Simple print/all selection, with screen rules excluded. | No media features or `@page`. Page geometry is an explicit object. |
| Fonts | Supplied static TrueType faces labeled by style, weight (100–900) and small-caps variant. CSS1/CSS 2.1 font matching across ordered family names, explicit generic bindings and the default family, with per-character fallback by grapheme cluster. Size keywords, `bolder`/`lighter`, `oblique` and synthesized `small-caps`; atomic `font` shorthand; embedded programs, GSUB/GPOS and selectable Unicode. | No system lookup, synthetic bold, italic or oblique, OpenType `smcp`, missing-character symbol, zero size, `ex` unit, variable fonts, WOFF, CFF, bidi or complex-script layout. Kerning and ligatures do not cross a font change. Each styled run contributes the metrics of its first matching face to the line box; a character taken from a fallback face does not change it. |
| Text | Normal/nowrap/pre/pre-wrap, explicit line breaks, left/center/right alignment and inter-word justification on soft wraps; inherited none/capitalize/uppercase/lowercase with source Unicode retained; propagated underline/overline/line-through, static blink; shaped line measurement, nonbreaking spaces, signed word/letter spacing, first-line indentation and explicit line heights. | No automatic word splitting, hyphenation, first-letter/first-line or inline vertical-align. Casing is rejected for tr/az/lt, nl capitalization and el uppercase. Other language tailoring and full Unicode segmentation remain unqualified. Final and BR-ended lines are not justified; pre/pre-wrap content is not expanded. Decoration positions and thicknesses use a fixed documented convention. Spacing percentages, negative total advances and nonzero letter spacing across a grapheme split between spans remain unsupported. Preserved tabs with nonzero spacing and indents leaving no positive width fail explicitly. Full value/context qualification remains open. |
| Colors | Validated RGB integer/percentage forms with range clipping, 3/6-digit hex, supported named colors, currentColor, transparent backgrounds/borders. | No arbitrary alpha, gradients, background images, ICC CSS colors or all modern color functions. |
| Boxes | Positive lengths, width percentages, block/inline flow, positive sibling/parent/empty-block margin collapse, padding, independent border sides, eight visible border styles plus none, backgrounds, root/body canvas propagation and explicit heights. Fixed-height visible overflow is retained in the bounded float profile; ordinary-flow overflow remains rejected. | No negative/auto/percentage margins, percentage padding/heights, decorated inline boxes, positioning, flex or grid. |
| Floats | Explicit-width left/right floats, nested contexts, line exclusion, left/right/both clearance, suppressed list markers through `display:block`. | Every document containing visible floats must fit on one page; no float fragmentation, float/table combinations, intrinsic float sizing or parent-child margin collapse in float contexts. Decorated normal-flow blocks overlapping earlier floats and floats introduced after text on the same line are rejected. |
| Static controls | Opt-in radio snapshots preserve checked/disabled state as vector appearances with logical Form/PrintField attributes. | Rejected by default; no PDF fields, submission or JavaScript. Other controls, custom radio box sizing/decorations and block/floating radios are rejected. |
| Tables | Explicit fixed columns, captions above the table, rectangular rows, cell padding/backgrounds, top/middle/bottom alignment, TH scope, repeated header artifacts and row-boundary pagination. | No intrinsic auto layout, row/column spans, collapsed borders, tfoot, styled row groups, captions below or splitting an oversized row. |
| Lists | Ordered start/value and disc/circle/square/decimal/none markers, nested lists with logical L/LI/Lbl/LBody. | No Roman/alphabetic numbering, list images, inside markers or list shorthand. |
| Pagination | A uniform page geometry, forced breaks and legacy aliases, paragraph widows/orphans, break-inside avoidance when the group fits. | An oversized avoid group fragments with a diagnostic. An indivisible line/image/row larger than a page fails. No running headers, page counters or named pages. |
| Images | Explicit PNG/JPEG bytes; proportion-preserving intrinsic sizing or explicit dimensions, PNG alpha and alternative text/decorative artifacts. | No implicit resource fetching or automatic support for arbitrary image formats. |
| PDF | PDF 1.7, embedded fonts, metadata/lang, structure tree, page-aware MCRs, URI link annotations with OBJRs, artifacts. | No PDF/A or PDF/UA conformance claim, form fields, digital signatures or internal destinations in this module. |

The [CSS1 examples](css1.md) illustrate text formatting, font properties, text spacing/indentation, borders and the selected historical float case. The registry
contains 55 `partial` and 7 `unsupported` entries; none is fully qualified.
Release evidence records the exact candidate and tool versions.

Definition lists retain `dl/dt/dd` in the source model and project to `Sect/P/Sect`
in the PDF structure; richer definition-list semantics are not claimed. Plain
inline wrappers can split around blocks; decorated wrappers or link/language
scopes spanning those blocks are rejected explicitly.

All geometry uses a content-box model. UA defaults belong to this package and
are not browser default-style equivalence. For reproducible templates, specify
font sizes, line heights, margins and the fixed table model explicitly.

Tests are split by parser/cascade, layout, font shaping, rendering and end-to-end
conversion. The example oracle checks output independently with qpdf, pypdf and
Poppler. Chromium/Firefox witnesses compare selected computed styles, not complete
printed-page equivalence. See the release artifacts for exact tool versions and
results; passing selected witnesses does not qualify a whole CSS level.

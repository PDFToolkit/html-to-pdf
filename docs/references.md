# Primary references and provenance

[English](references.md) · [Français](fr/references.md)

Reviewed on 2026-12-04. This independent MIT implementation uses primary
HTML/CSS specifications to define its supported profile. Its examples use
original illustrations and separately licensed fonts.

| Reference | Use and scope |
|---|---|
| [WHATWG HTML parsing](https://html.spec.whatwg.org/multipage/parsing.html) | HTML syntax and parsing; implemented through the explicit Masterminds HTML5 dependency. |
| [CSS 2](https://www.w3.org/TR/CSS2/) | Core boxes, text and table terminology; only the documented profile is implemented. |
| [CSS1](https://www.w3.org/TR/2008/REC-CSS1-20080411/) | Historical property/behavior inventory and RGB range handling; shared definitions follow the corrected specifications. |
| [CSS syntax errors](https://www.w3.org/TR/CSS2/syndata.html#parsing-errors) | Declaration-local rejection and bounded recovery; complete browser recovery is not claimed. |
| [CSS imports and cascade](https://www.w3.org/TR/CSS2/cascade.html#at-import) | Import source order, relative sheet identity, specificity and importance. Fetching is replaced by an explicit catalog. |
| [CSS border properties](https://www.w3.org/TR/CSS2/box.html#border-properties) | Independent sides and shorthand semantics; the package documents its own keyword widths and supported contexts. |
| [CSS1 font properties](https://www.w3.org/TR/2008/REC-CSS1-20080411/#font-properties) | Font matching order, family lists, style, variant, weight, size and shorthand values of section 5.2. Its status note gives precedence to CSS 2.1 where both define a feature. |
| [CSS 2.1 fonts](https://www.w3.org/TR/2011/REC-CSS2-20110607/fonts.html) | Revised matching steps, the selection order of missing weights and the font-independent `bolder`/`lighter` chart (15.2 and 15.6). The missing-character symbol it recommends is not drawn. |
| [CSS Fonts 4, font-size](https://www.w3.org/TR/css-fonts-4/#font-size-prop) | Permission to scale `larger` and `smaller` by a fixed ratio instead of stepping through the keyword table; no other part of this module is claimed. |
| [CSS 2.1 text](https://www.w3.org/TR/2011/REC-CSS2-20110607/text.html) | Shared definitions for inherited text spacing, first-line indentation, case transformation, decoration propagation and inter-word justification. Browser/PDF witnesses scope the implemented geometry; full text conformance remains unqualified. |
| [CSS Cascade 5](https://www.w3.org/TR/css-cascade-5/) | Cascade/inheritance concepts; no claim for all levels, layers or scopes. |
| [CSS Values 4](https://www.w3.org/TR/css-values-4/#absolute-lengths) | Absolute conversion: 1in = 96px = 72pt. |
| [CSS Fragmentation 3](https://www.w3.org/TR/css-break-3/) | Page-break and widow/orphan concepts within the supported profile. |
| [Tagged PDF FAQ](https://pdfa.org/resource/tagged-pdf-q-a/) | Logical structure and accessibility context; tagging alone is not certification. |
| [qpdf checking](https://qpdf.readthedocs.io/en/stable/cli.html#option-check) | Independent syntax/reference checks, not a full semantic or accessibility oracle. |

The HTML/CSS standards are broader than this package. The coverage matrix and
tests define what this release actually implements.

The generated fixture illustrations are original MIT assets. The example Lato
fonts retain the OFL-1.1 notice under `examples/assets/fonts/LICENCE.txt`; the
Noto Sans test face retains its OFL notice under `tests/Fixtures/fonts/OFL.txt`.
Published PDFToolkit test image provenance is recorded alongside the fixtures.

The historical `test5526c.htm` and `sec5526c.gif` are unmodified development
fixtures under the W3C BSD licensing option. Their [notice](../resources/css1/w3c/NOTICE)
and [manifest](../resources/css1/w3c/provenance.json) retain source URLs, retrieval
date, exact hashes and licensing references. The GIF includes historical browser
chrome; it is not a full-image pixel oracle. Selected regression evidence does
not assert conformance for the full W3C suite or imply endorsement.

"""Independent native PDF evidence for the original CSS1 text-formatting witness.

Reads actual embedded font cmap/hmtx tables, glyph IDs, source Unicode, explicit
text matrices, painted rectangles and link bounds; trusts no PHP layout export.
Browser captures verify visible decoration lines independently of computed CSS.
"""
from __future__ import annotations

import argparse
import json
import math
from pathlib import Path
import struct

from PIL import Image
import pypdf
from pypdf import PdfReader
from pypdf.generic import ContentStream, DictionaryObject, NameObject

from pdf_text_oracle import PdfTextOracle
from validate_fonts import EmbeddedFont, SourceProgram, read_commands
from validate_text_spacing import FixtureSource, compact, digest, run

ROOT = Path(__file__).resolve().parents[1]
TRANSFORMS = {
    "t-upper": "U1 CAFÉ STRASSE 123", "t-lower": "l2 école strasse 123",
    "t-cap": "C3 Élève Déjà Vu", "t-inherit": "I4 PARENT Mixed child FIN",
    "t-boundary": "B5 Le Petit Monde", "t-none": "n6 Unchanged Café",
}
DECORATIONS = {"d-under": ["under"], "d-over": ["over"], "d-strike": ["strike"],
               "d-all": ["under", "over", "strike"], "d-origin": ["under"], "d-nested": ["under"], "d-blink": []}
JUSTIFY = ("j-soft", "j-break", "j-pre", "j-nbsp")
RED, BLUE = (192 / 255, 32 / 255, 32 / 255), (32 / 255, 64 / 255, 192 / 255)
# Native placement convention: offsets in a top-down coordinate system, and a
# thickness of max(.5pt, fontSize/16). Browser engines choose different metrics.
OFFSETS = {"under": .1, "over": -.8, "strike": -.3}
TOLERANCE_PT = .025


class Checks(list):
    def add(self, case, property, expected, actual, passed):
        self.append({"case": case, "property": property, "expected": expected, "actual": actual, "passed": bool(passed)})

    def near(self, case, property, expected, actual, tolerance=TOLERANCE_PT):
        self.add(case, property, expected, actual, math.isfinite(actual) and abs(actual - expected) <= tolerance)


def observe(reader, program):
    commands, rectangles = [], []
    for number, page in enumerate(reader.pages, 1):
        fonts = {str(name): EmbeddedFont(font.get_object(), {"supplied": program}) for name, font in page["/Resources"]["/Font"].items()}
        contents = page.get_contents()
        assert contents is not None and len(contents.get_data()) <= 16_777_216
        operations = ContentStream(contents, reader).operations
        assert len(operations) <= 300_000
        filtered, saved, color, pending = [], [], (0, 0, 0), None
        for operands, operator in operations:
            if operator == b"q":
                saved.append(color)
            elif operator == b"Q":
                assert saved and pending is None
                color = saved.pop()
            elif operator == b"rg":
                color = tuple(map(float, operands))
                assert len(color) == 3 and all(0 <= value <= 1 for value in color)
            elif operator == b"g":
                color = (float(operands[0]),) * 3
            elif operator == b"re":
                assert pending is None and len(operands) == 4
                pending = dict(zip(("x", "y", "width", "height"), map(float, operands)))
                assert all(math.isfinite(value) for value in pending.values()) and pending["width"] > 0 and pending["height"] > 0
                continue
            elif operator == b"f":
                assert pending is not None, "Only explicit rectangle fills are accepted"
                rectangles.append({**pending, "page": number, "color": color})
                pending = None
                continue
            elif operator == b"BMC":
                assert list(operands) == ["/Artifact"], "Only decoration artifacts may omit marked-content properties"
                operands, operator = [NameObject("/Artifact"), DictionaryObject()], b"BDC"
            filtered.append((operands, operator))
        assert not saved and pending is None
        commands += read_commands(filtered, fonts, number)
    return commands, rectangles


def cases_from_commands(commands, source, program):
    mapping = [(char, index) for index, command in enumerate(commands) for char in command["actual"] if not char.isspace()]
    text = "".join(char for char, _ in mapping)
    assert text == compact("".join(source.text)), "ActualText must preserve the complete original case-sensitive source"
    cases = {}
    for name, expected in source.cases.items():
        needle = compact(expected)
        assert text.count(needle) == 1, "Every case must be uniquely identified by its source"
        start = text.index(needle)
        indices = list(dict.fromkeys(index for _, index in mapping[start:start + len(needle)]))
        selected = [commands[index] for index in indices]
        glyphs = [{**glyph, "page": command["page"], "y": command["y"], "size": command["size"],
                   "advance": program.advance(glyph["gid"]) * command["size"]}
                  for command in selected for glyph in command["glyphs"]]
        lines = []
        for glyph in glyphs:
            if not lines or (glyph["page"], glyph["y"]) != (lines[-1][0]["page"], lines[-1][0]["y"]):
                lines.append([])
            lines[-1].append(glyph)
        cases[name] = {"commands": selected, "glyphs": glyphs, "lines": lines}
    assert set(cases) == set(TRANSFORMS) | set(DECORATIONS) | set(JUSTIFY)
    return cases


def transform_checks(cases, program):
    checks = Checks()
    spaces = {program.glyph(" "), program.glyph("\u00a0")}
    for name, expected in TRANSFORMS.items():
        glyphs = [glyph for glyph in cases[name]["glyphs"] if glyph["gid"] not in spaces]
        actual = [glyph["gid"] for glyph in glyphs]
        wanted = [program.glyph(char) for char in compact(expected)]
        checks.add(name, "actualVisualGlyphIds", wanted, actual, wanted == actual and None not in wanted)
        for index, glyph in enumerate(glyphs):
            checks.near(name, "visualFontSize:" + str(index), 12, glyph["size"])
    return checks


class PairKerning:
    """Independent OpenType GPOS kern feature reader for horizontal pair advances.

    Coverage and class formats 1/2, pair positioning formats 1/2, and extension
    lookups are read directly from the supplied font, with bounded offsets.
    """
    def __init__(self, program):
        self.data = program.tables["GPOS"]
        self.lookups = []
        features, lookups = self.u16(6), self.u16(8)
        indices = set()
        for index in range(self.u16(features)):
            record = features + 2 + index * 6
            if self.data[record:record + 4] == b"kern":
                feature = features + self.u16(record + 4)
                indices.update(self.u16(feature + 4 + offset * 2) for offset in range(self.u16(feature + 2)))
        assert len(indices) <= 256
        for index in sorted(indices):
            assert index < self.u16(lookups)
            lookup = lookups + self.u16(lookups + 2 + 2 * index)
            kind = self.u16(lookup)
            for subtable in range(self.u16(lookup + 4)):
                start = lookup + self.u16(lookup + 6 + subtable * 2)
                actual = kind
                if kind == 9:
                    assert self.u16(start) == 1
                    actual, start = self.u16(start + 2), start + struct.unpack_from(">I", self.data, start + 4)[0]
                # The fixture has no contextual kerning. Any additional advance
                # from such a lookup still fails the emitted-position comparison.
                assert actual in (2, 8), "Unexpected kern lookup type"
                if actual == 2:
                    self.lookups.append(start)

    def u16(self, offset):
        assert 0 <= offset <= len(self.data) - 2
        return struct.unpack_from(">H", self.data, offset)[0]

    def coverage(self, offset, glyph):
        format, count = self.u16(offset), self.u16(offset + 2)
        assert count <= 65535
        if format == 1:
            for index in range(count):
                if self.u16(offset + 4 + 2 * index) == glyph:
                    return index
        else:
            assert format == 2
            for index in range(count):
                record = offset + 4 + 6 * index
                start, end = self.u16(record), self.u16(record + 2)
                if start <= glyph <= end:
                    return self.u16(record + 4) + glyph - start
        return None

    def class_value(self, offset, glyph):
        format = self.u16(offset)
        if format == 1:
            start, count = self.u16(offset + 2), self.u16(offset + 4)
            return self.u16(offset + 6 + (glyph - start) * 2) if start <= glyph < start + count else 0
        assert format == 2
        for index in range(self.u16(offset + 2)):
            record = offset + 4 + index * 6
            if self.u16(record) <= glyph <= self.u16(record + 2):
                return self.u16(record + 4)
        return 0

    def value(self, offset, format):
        assert 0 <= format <= 255
        advance = 0
        for bit in range(8):
            if format & (1 << bit):
                value = struct.unpack_from(">h", self.data, offset)[0]
                if bit == 2:
                    advance = value
                else:
                    assert value == 0, "This horizontal witness has no glyph offsets, vertical advances or device corrections"
                offset += 2
        return advance

    def advance(self, first, second):
        total = 0
        for start in self.lookups:
            coverage = self.coverage(start + self.u16(start + 2), first)
            if coverage is None:
                continue
            format, value1, value2 = self.u16(start), self.u16(start + 4), self.u16(start + 6)
            size1, size2 = value1.bit_count() * 2, value2.bit_count() * 2
            record = None
            if format == 1:
                assert coverage < self.u16(start + 8)
                pairs = start + self.u16(start + 10 + coverage * 2)
                for index in range(self.u16(pairs)):
                    pair = pairs + 2 + index * (2 + size1 + size2)
                    if self.u16(pair) == second:
                        record = pair + 2
                        break
            else:
                assert format == 2
                first_class = self.class_value(start + self.u16(start + 8), first)
                second_class = self.class_value(start + self.u16(start + 10), second)
                assert first_class < self.u16(start + 12) and second_class < self.u16(start + 14)
                record = start + 16 + (first_class * self.u16(start + 14) + second_class) * (size1 + size2)
            if record is not None:
                total += self.value(record, value1)
                assert self.value(record + size1, value2) == 0, "No second-glyph advance adjustment in this witness"
        return total


def justification_checks(cases, letter_spacing=.75, program=None):
    checks = Checks()
    kerning = PairKerning(program) if program is not None else None
    for name in JUSTIFY:
        lines = cases[name]["lines"]
        assert len(lines) >= 2, "Justification witnesses must have multiple lines"
        for index, line in enumerate(lines):
            visible = [glyph for glyph in line if not glyph["text"].isspace()]
            soft = name in ("j-soft", "j-nbsp") and index < len(lines) - 1
            right = visible[-1]["x"] + visible[-1]["advance"] + letter_spacing
            checks.add(name, "lineRightEdge:" + str(index), 246 if soft else "less than 236pt", right,
                       abs(right - 246) <= TOLERANCE_PT if soft else right < 236)
            if name != "j-pre":
                checks.near(name, "lineLeftEdge:" + str(index), 36, visible[0]["x"])
            spaces = []
            for position, (previous, following) in enumerate(zip(line, line[1:])):
                kern = kerning.advance(previous["gid"], following["gid"]) * previous["size"] / program.units if kerning is not None else 0
                delta = following["x"] - previous["x"] - previous["advance"] - letter_spacing - kern
                if previous["text"] in (" ", "\u00a0"):
                    spaces.append(delta)
                    checks.add(name, "wordGap:" + str(index) + ":" + str(position), "positive" if soft else 0, delta,
                               delta > .1 if soft else abs(delta) <= TOLERANCE_PT)
                else:
                    checks.near(name, "unchangedGlyphAdvance:" + str(index) + ":" + str(position), 0, delta)
            if soft:
                assert spaces, "A justified line must actually contain expandable spaces"
                checks.near(name, "uniformInterwordExpansion:" + str(index), 0, max(spaces) - min(spaces))
    return checks


def decoration_checks(cases, rectangles):
    checks, used = Checks(), set()
    for name, kinds in DECORATIONS.items():
        assert len(cases[name]["lines"]) == 1
        line = cases[name]["lines"][0]
        baseline, page, size = line[0]["y"], line[0]["page"], 12
        selected = [(index, rect) for index, rect in enumerate(rectangles) if rect["page"] == page and abs(rect["y"] - baseline) < 14]
        used.update(index for index, _ in selected)
        left, right = line[0]["x"], line[-1]["x"] + line[-1]["advance"]
        expected = [(kind, RED, left, right) for kind in kinds]
        if name == "d-nested":
            child = next(command for command in cases[name]["commands"] if command["actual"] == "blue addition")
            last = child["glyphs"][-1]
            # Child advances come from the same supplied font, already observed above.
            end = next(glyph["x"] + glyph["advance"] for glyph in line if glyph["x"] == last["x"])
            expected.append(("over", BLUE, child["glyphs"][0]["x"], end))
        assigned = set()
        for kind, color, start, end in expected:
            y, thickness = baseline - size * OFFSETS[kind] - max(.5, size / 16), max(.5, size / 16)
            matches = [(index, rect) for index, rect in selected if abs(rect["y"] - y) <= TOLERANCE_PT and all(abs(a - b) < 1e-6 for a, b in zip(rect["color"], color))]
            assigned.update(index for index, _ in matches)
            spans = sorted((rect["x"], rect["x"] + rect["width"]) for _, rect in matches)
            checks.add(name, kind + ":present", True, bool(matches), bool(matches))
            if not matches:
                continue
            checks.near(name, kind + ":start", start, spans[0][0])
            checks.near(name, kind + ":end", end, spans[-1][1])
            for index, rect in matches:
                checks.near(name, kind + ":thickness:" + str(index), thickness, rect["height"])
            for index, (previous, following) in enumerate(zip(spans, spans[1:])):
                checks.near(name, kind + ":continuous:" + str(index), previous[1], following[0])
        checks.add(name, "onlyExpectedDecorationLayers", len(selected), len(assigned), len(selected) == len(assigned))
    checks.add("document", "allPaintedRectanglesAccountedFor", len(rectangles), len(used), len(used) == len(rectangles))
    return checks


def colored_lines(image, color):
    """Long painted runs distinguish decoration lines from isolated glyph ink."""
    image = image.convert("RGB")
    assert image.width <= 1000 and image.height <= 100
    found = []
    for y in range(image.height):
        longest, start, positions = 0, None, []
        for x in range(image.width + 1):
            red, green, blue = image.getpixel((x, y)) if x < image.width else (255, 255, 255)
            match = red - green > 35 and red - blue > 35 if color == "red" else blue - red > 35 and blue - green > 25
            if match:
                positions.append(x)
            if match and start is None:
                start = x
            elif not match and start is not None:
                longest = max(longest, x - start)
                start = None
        if longest >= 40:
            extent = positions[-1] - positions[0] + 1
            found.append({"y": y, "length": extent, "coverage": len(positions) / extent, "longest": longest})
    bands = []
    for row in found:
        if not bands or row["y"] > bands[-1][-1]["y"] + 1:
            bands.append([])
        bands[-1].append(row)
    return [max(band, key=lambda row: row["length"]) for band in bands]


def browser_checks(browser, folder, source, font):
    assert browser["status"] == "pass" and browser["sourceSha256"] == digest(source) and browser["fontSha256"] == digest(font)
    assert set(browser["browsers"]) == {"chromium", "firefox"}
    checks = Checks()
    for engine, row in browser["browsers"].items():
        assert row["passed"] and row["fontBinding"] == {"family": "ExplicitWitness", "status": "loaded", "faces": 1}
        for name, kinds in DECORATIONS.items():
            capture = row["decorations"][name]
            assert Path(capture["file"]).name == capture["file"]
            path = folder / capture["file"]
            assert path.stat().st_size <= 1_048_576 and digest(path.read_bytes()) == capture["sha256"]
            with Image.open(path) as image:
                red, blue = colored_lines(image, "red"), colored_lines(image, "blue")
            checks.add(name, engine + ":visibleRedLines", len(kinds), red, len(red) == len(kinds))
            checks.add(name, engine + ":visibleBlueLines", 1 if name == "d-nested" else 0, blue, len(blue) == (1 if name == "d-nested" else 0))
            if kinds:
                expected = row["observed"][name]["textWidth"]
                checks.add(name, engine + ":originColorExtent", expected, min(band["length"] for band in red) if red else 0,
                           bool(red) and all(abs(band["length"] - expected) <= 3 and band["coverage"] >= .8 for band in red))
    return checks


def outline_bounds(program, glyph):
    """The actual supplied glyf bounding box, including overhanging glyph ink."""
    long_offsets = struct.unpack_from(">h", program.tables["head"], 50)[0]
    assert long_offsets in (0, 1)
    form, step, multiplier = (">I", 4, 1) if long_offsets else (">H", 2, 2)
    start, end = [struct.unpack_from(form, program.tables["loca"], (glyph + index) * step)[0] * multiplier for index in (0, 1)]
    return struct.unpack_from(">hhhh", program.tables["glyf"], start + 2) if end > start else (0, 0, 0, 0)


class TextFormattingPdfOracle:
    def __init__(self, pdf, manifest, output, browser_report, qpdf="qpdf", pdftotext="pdftotext", pdftoppm="pdftoppm"):
        self.pdf, self.manifest, self.output, self.browser_report = map(Path, (pdf, manifest, output, browser_report))
        self.qpdf, self.pdftotext, self.pdftoppm = qpdf, pdftotext, pdftoppm

    def inspect(self):
        self.output.mkdir(parents=True, exist_ok=True)
        report = {"status": "fail", "pypdf": pypdf.__version__, "tolerancePt": TOLERANCE_PT,
                  "scope": "Selected CSS1 transformations, source Unicode, decoration origin/color/extent and soft-wrap interword justification; no complete CSS1 or PDF conformance claim"}
        try:
            assert self.pdf.stat().st_size <= 16_777_216 and self.manifest.stat().st_size <= 1_048_576 and self.browser_report.stat().st_size <= 8_388_608
            source_bytes = (ROOT / "examples/sources/text-formatting.html").read_bytes()
            font = (ROOT / "tests/Fixtures/fonts/NotoSans-Regular.ttf").read_bytes()
            source, program = FixtureSource(source_bytes.decode("utf-8")), SourceProgram(font)
            receipt = json.loads(self.manifest.read_text())
            assert receipt["engine"] == "native-php" and receipt["diagnostics"] == []
            assert receipt["sourceSha256"] == digest(source_bytes) and receipt["pdfSha256"] == digest(self.pdf.read_bytes())
            assert receipt["fonts"] == [{"family": "Noto Sans (explicit fallback)", "sha256": digest(font)}]
            report["receipt"], report["qpdf"] = receipt, run(self.qpdf, "--check", str(self.pdf))
            reader = PdfReader(self.pdf, strict=True)
            assert len(reader.pages) == receipt["pages"] == 2
            assert reader.trailer["/Root"]["/MarkInfo"]["/Marked"] and "/StructTreeRoot" in reader.trailer["/Root"]
            for page in reader.pages:
                assert abs(float(page.mediabox.width) - 595.275590551) < .01 and abs(float(page.mediabox.height) - 841.88976378) < .01
                assert tuple(page.cropbox) == tuple(page.mediabox) and int(page.get("/Rotate", 0)) == 0 and float(page.get("/UserUnit", 1)) == 1
            report["textOracle"] = PdfTextOracle().inspect(reader)
            assert compact(report["textOracle"]["text"]) == compact("".join(source.text)), "ToUnicode must preserve the original source"
            poppler = run(self.pdftotext, "-raw", "-enc", "UTF-8", str(self.pdf), "-")
            assert compact(poppler) == compact("".join(source.text)), "Poppler must preserve source case, accents and expansions"
            (self.output / "poppler-text.txt").write_text(poppler, encoding="utf-8")
            commands, rectangles = observe(reader, program)
            cases = cases_from_commands(commands, source, program)
            assert all(0 <= glyph["x"] < 595.28 and 0 < glyph["y"] < 841.89 for case in cases.values() for glyph in case["glyphs"])
            checks = Checks(transform_checks(cases, program) + justification_checks(cases, program=program) + decoration_checks(cases, rectangles))
            browsers = json.loads(self.browser_report.read_text())
            checks += browser_checks(browsers, self.browser_report.parent, source_bytes, font)
            annotations = [(number, annotation.get_object()) for number, page in enumerate(reader.pages, 1) for annotation in page.get("/Annots", [])]
            links = cases["j-soft"]["lines"]
            assert len(annotations) == len(links), "One link rectangle for every justified source line"
            for index, ((page, annotation), line) in enumerate(zip(annotations, links)):
                assert annotation["/Subtype"] == "/Link" and annotation["/A"]["/URI"] == "https://example.org/css1-formatting"
                rectangle = tuple(map(float, annotation["/Rect"]))
                assert all(glyph["page"] == page and rectangle[0] - .01 <= glyph["x"] < rectangle[2] and rectangle[1] <= glyph["y"] <= rectangle[3] for glyph in line)
                ink = [(glyph["x"] + outline_bounds(program, glyph["gid"])[0] * glyph["size"] / program.units,
                        glyph["x"] + outline_bounds(program, glyph["gid"])[2] * glyph["size"] / program.units) for glyph in line]
                checks.near("j-soft", "linkLeft:" + str(index), min(line[0]["x"], *(left for left, _ in ink)), rectangle[0])
                checks.near("j-soft", "linkRight:" + str(index), max(line[-1]["x"] + line[-1]["advance"] + .75, *(right for _, right in ink)), rectangle[2])
            report.update(cases=cases, rectangles=rectangles, checks=checks, comparisons=len(checks),
                          failed=[check["case"] + ":" + check["property"] for check in checks if not check["passed"]])
            assert all(check["passed"] for check in checks), "Visual glyphs, decorations, justification or browser witnesses failed: " + ", ".join(report["failed"][:8])
            run(self.pdftotext, "-bbox-layout", str(self.pdf), str(self.output / "text-bounds.xhtml"))
            run(self.pdftoppm, "-r", "96", "-png", str(self.pdf), str(self.output / "native"))
            report["renders"] = [{"file": path.name, "sha256": digest(path.read_bytes())} for path in sorted(self.output.glob("native-*.png"))]
            assert len(report["renders"]) == 2
            report["status"] = "pass"
        except Exception as error:
            report["error"] = str(error) or type(error).__name__
        (self.output / "pdf-report.json").write_text(json.dumps(report, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
        return report


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    for name in ("pdf", "manifest", "output", "browser-report"):
        parser.add_argument("--" + name, type=Path, required=True)
    for name in ("qpdf", "pdftotext", "pdftoppm"):
        parser.add_argument("--" + name, default=name)
    args = parser.parse_args()
    report = TextFormattingPdfOracle(args.pdf, args.manifest, args.output, args.browser_report, args.qpdf, args.pdftotext, args.pdftoppm).inspect()
    print(json.dumps({"status": report["status"], "comparisons": report.get("comparisons"), "error": report.get("error")}))
    return 0 if report["status"] == "pass" else 1


if __name__ == "__main__":
    raise SystemExit(main())

"""Negative controls for independent text-formatting geometry and paint checks."""
import copy
import tempfile
from pathlib import Path
import unittest

from PIL import Image, ImageDraw

from validate_fonts import SourceProgram
from validate_text_formatting import (
    BLUE, DECORATIONS, JUSTIFY, OFFSETS, RED, ROOT, TRANSFORMS,
    TextFormattingPdfOracle, colored_lines, decoration_checks,
    justification_checks, transform_checks,
)


def all_pass(checks):
    return bool(checks) and all(check["passed"] for check in checks)


def line(soft=False, nbsp=False):
    positions = [36, 41, 138.5, 143.5, 241] if soft else [36, 41, 44, 49, 52]
    return [{"text": text, "x": x, "advance": 3 if text.isspace() else 5}
            for text, x in zip("a\u00a0b c" if nbsp else "a b c", positions)]


def justify_fixture():
    return {name: {"lines": [line(name in ("j-soft", "j-nbsp"), name == "j-nbsp"), line()]} for name in JUSTIFY}


def decoration_fixture():
    cases, rectangles = {}, []
    for index, (name, kinds) in enumerate(DECORATIONS.items()):
        baseline = 700 - index * 30
        glyphs = [{"x": x, "y": baseline, "page": 1, "advance": 8} for x in (36, 44, 52)]
        cases[name] = {"lines": [glyphs], "commands": [{"actual": "blue addition", "glyphs": [glyphs[1]]}]}
        for kind in kinds:
            rectangles.append({"x": 36, "y": baseline - 12 * OFFSETS[kind] - .75, "width": 24, "height": .75, "page": 1, "color": RED})
        if name == "d-nested":
            rectangles.append({"x": 44, "y": baseline - 12 * OFFSETS["over"] - .75, "width": 8, "height": .75, "page": 1, "color": BLUE})
    return cases, rectangles


class TextFormattingOracleTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.program = SourceProgram((ROOT / "tests/Fixtures/fonts/NotoSans-Regular.ttf").read_bytes())

    def test_exact_transformed_glyphs_and_source_size(self):
        cases = {name: {"glyphs": [{"gid": self.program.glyph(char), "size": 12} for char in expected]} for name, expected in TRANSFORMS.items()}
        self.assertTrue(all_pass(transform_checks(cases, self.program)))
        for name in TRANSFORMS:
            with self.subTest(case=name):
                corrupt = copy.deepcopy(cases)
                corrupt[name]["glyphs"][0]["gid"] = 0
                self.assertFalse(all_pass(transform_checks(corrupt, self.program)))
        cases["t-upper"]["glyphs"][-1]["size"] = 9.6
        self.assertFalse(all_pass(transform_checks(cases, self.program)), "Unexpected small-capital synthesis must fail")

    def test_only_soft_wraps_expand_interword_spaces(self):
        self.assertTrue(all_pass(justification_checks(justify_fixture(), letter_spacing=0)))
        for name, index, replacement in (("j-soft", 0, line()), ("j-soft", 1, line(True)),
                                         ("j-break", 0, line(True)), ("j-pre", 0, line(True)), ("j-nbsp", 0, line())):
            with self.subTest(case=name, index=index):
                cases = justify_fixture()
                cases[name]["lines"][index] = replacement
                self.assertFalse(all_pass(justification_checks(cases, letter_spacing=0)))

    def test_unequal_gaps_and_letter_expansion_fail(self):
        for index in (1, 2):
            cases = justify_fixture()
            cases["j-soft"]["lines"][0][index]["x"] += 1
            self.assertFalse(all_pass(justification_checks(cases, letter_spacing=0)))

    def test_origin_color_extent_position_and_thickness(self):
        cases, rectangles = decoration_fixture()
        self.assertTrue(all_pass(decoration_checks(cases, rectangles)))
        for field, value in (("x", 37), ("width", 23), ("y", 700), ("height", 1.5), ("color", BLUE)):
            with self.subTest(field=field):
                corrupt = copy.deepcopy(rectangles)
                corrupt[0][field] = value
                self.assertFalse(all_pass(decoration_checks(cases, corrupt)))
        self.assertFalse(all_pass(decoration_checks(cases, rectangles[1:])), "A missing underline must fail")

    def test_child_cannot_erase_or_recolor_origin(self):
        cases, rectangles = decoration_fixture()
        origin = next(rect for rect in rectangles if rect["y"] == 700 - 4 * 30 - 1.2 - .75)
        origin["color"] = BLUE
        self.assertFalse(all_pass(decoration_checks(cases, rectangles)))

    def test_unexpected_static_blink_line_fails(self):
        cases, rectangles = decoration_fixture()
        rectangles.append({"x": 36, "y": 700 - 6 * 30 - 1.2 - .75, "width": 24, "height": .75, "page": 1, "color": RED})
        self.assertFalse(all_pass(decoration_checks(cases, rectangles)))

    def test_browser_painted_lines_are_not_inferred_from_css(self):
        image = Image.new("RGB", (300, 24), "white")
        self.assertEqual([], colored_lines(image, "red"))
        draw = ImageDraw.Draw(image)
        draw.rectangle((0, 20, 200, 21), fill=(192, 32, 32))
        self.assertEqual(1, len(colored_lines(image, "red")))
        self.assertEqual([], colored_lines(image, "blue"))
        draw.rectangle((0, 2, 100, 2), fill=(32, 64, 192))
        self.assertEqual(1, len(colored_lines(image, "blue")))
        draw.rectangle((90, 20, 110, 21), fill="white")
        self.assertLess(colored_lines(image, "red")[0]["coverage"], 1)

    def test_missing_receipts_produce_a_failed_report(self):
        with tempfile.TemporaryDirectory() as directory:
            report = TextFormattingPdfOracle(Path(directory) / "missing.pdf", "missing.json", directory, "missing-browser.json").inspect()
            self.assertEqual("fail", report["status"])
            self.assertTrue((Path(directory) / "pdf-report.json").is_file())


if __name__ == "__main__":
    unittest.main()

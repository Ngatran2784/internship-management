"""Render linked, single-page reports in Vietnamese."""
import json
import os
from pathlib import Path
import sys
from xml.sax.saxutils import escape

from reportlab.lib import colors
from reportlab.lib.pagesizes import A4
from reportlab.lib.styles import ParagraphStyle
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont
from reportlab.platypus import Paragraph, SimpleDocTemplate, Spacer

fonts = Path(os.environ.get("WINDIR", r"C:\Windows")) / "Fonts"
pdfmetrics.registerFont(TTFont("Arial", str(fonts / "arial.ttf")))
pdfmetrics.registerFont(TTFont("ArialBold", str(fonts / "arialbd.ttf")))
body = ParagraphStyle("Body", fontName="Arial", fontSize=11, leading=17, spaceAfter=9)
heading = ParagraphStyle("Heading", parent=body, fontName="ArialBold", fontSize=19, leading=26,
                         textColor=colors.HexColor("#143b65"), spaceAfter=18)
label = ParagraphStyle("Label", parent=body, fontName="ArialBold", textColor=colors.HexColor("#143b65"))

with open(sys.argv[1], encoding="utf-8") as manifest:
    reports = json.load(manifest)
for report in reports:
    path = Path(report["path"])
    path.parent.mkdir(parents=True, exist_ok=True)
    content = [Paragraph("HỒ SƠ HỌC TẬP", label), Spacer(1, 9), Paragraph(escape(report["title"]), heading)]
    for key in ("period", "student", "topic", "date"):
        content.append(Paragraph(escape(report[key]), body))
    for title, key in [("Phạm vi công việc", "scope"), ("Kết quả thực hiện", "result"), ("Kế hoạch tiếp theo", "next")]:
        content.extend([Paragraph(title, label), Paragraph(escape(report[key]), body)])
    SimpleDocTemplate(str(path), pagesize=A4, title=report["title"], author=report["student"]).build(content)

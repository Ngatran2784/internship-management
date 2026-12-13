"""Render từng lượt nộp báo cáo thành một PDF riêng, gắn với sinh viên, đề tài, đợt, mốc và phiên bản.

Dùng: python tests/seeds/render_seed_reports.py <manifest.json> <thư mục public/uploads/reports/seed>
Bản kê sinh bởi tests/seeds/export_report_manifest.php. Nội dung hư cấu, không chứa dữ liệu cá nhân thật,
không ghi ngày tuyệt đối (ngày nộp trong CSDL tính tương đối theo ngày nạp).
"""
import hashlib
import json
import os
import sys
from pathlib import Path
from xml.sax.saxutils import escape

if hasattr(sys.stdout, 'reconfigure'):
    sys.stdout.reconfigure(encoding='utf-8')

from reportlab.lib import colors
from reportlab.lib.pagesizes import A4
from reportlab.lib.styles import ParagraphStyle
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont
from fontTools import subset
from fontTools.ttLib import TTFont as FTFont
from reportlab.platypus import Paragraph, SimpleDocTemplate, Spacer, Table, TableStyle

fonts = Path(os.environ.get("WINDIR", r"C:\Windows")) / "Fonts"


def register_subset(manifest_path):
    """Chỉ nhúng các glyph thực sự dùng (một phông duy nhất) để mỗi PDF chỉ vài KB."""
    text = Path(manifest_path).read_text(encoding="utf-8") + Path(__file__).read_text(encoding="utf-8")
    text = json.loads(json.dumps(text)) + "0123456789 .,;:()-–«»/%"
    opts = subset.Options()
    opts.layout_features = []
    opts.hinting = False
    opts.notdef_outline = False
    opts.name_IDs = [1, 2]
    font = FTFont(str(fonts / "arial.ttf"))
    sub = subset.Subsetter(opts)
    sub.populate(text="".join(sorted(set(text))))
    sub.subset(font)
    out = Path(manifest_path).with_suffix(".arial-subset.ttf")
    font.save(str(out))
    pdfmetrics.registerFont(TTFont("Arial", str(out)))
    pdfmetrics.registerFont(TTFont("ArialBold", str(out)))
BLUE = colors.HexColor("#143b65")
body = ParagraphStyle("Body", fontName="Arial", fontSize=10, leading=14.5, spaceAfter=5)
small = ParagraphStyle("Small", parent=body, fontSize=9, leading=12.5, textColor=colors.HexColor("#444444"))
title_style = ParagraphStyle("Title", parent=body, fontName="ArialBold", fontSize=16, leading=21, textColor=BLUE, spaceAfter=8)
label = ParagraphStyle("Label", parent=body, fontName="ArialBold", fontSize=10.5, textColor=BLUE, spaceBefore=7, spaceAfter=3)
cell = ParagraphStyle("Cell", parent=body, fontSize=9.5, leading=13, spaceAfter=0)
cellb = ParagraphStyle("CellB", parent=cell, fontName="ArialBold")

STATUS = {"submitted": "Đã nộp, chờ nhận xét", "reviewing": "Đang được nhận xét", "approved": "Đã được chấp nhận",
          "rejected": "Chưa đạt", "resubmit_required": "Yêu cầu chỉnh sửa và nộp lại", "draft": "Bản nháp"}
KIND = {"internship": "Báo cáo thực tập theo mốc tiến độ", "graduation_project": "Báo cáo đồ án theo mốc tiến độ"}
OPENERS = [
    "Báo cáo trình bày kết quả đã thực hiện cho mốc «{m}» của đề tài «{t}».",
    "Nội dung dưới đây tổng hợp công việc thuộc mốc «{m}» trong quá trình thực hiện đề tài «{t}».",
    "Sinh viên báo cáo phần việc hoàn thành ở mốc «{m}», gắn với đề tài «{t}».",
]
SCOPE = [
    "Phạm vi mốc này: {d}",
    "Mục tiêu của mốc: {d}",
    "Yêu cầu của mốc theo kế hoạch: {d}",
]


def pick(options, key):
    return options[int(hashlib.md5(key.encode()).hexdigest(), 16) % len(options)]


def timing(r):
    d = r["days_vs_due"]
    if r["is_late"]:
        return f"nộp trễ {abs(d) if d and d > 0 else 1} ngày so với hạn của mốc"
    if d is not None and d < 0:
        return f"nộp sớm hơn hạn {abs(d)} ngày"
    return "nộp đúng hạn của mốc"


def table(rows):
    t = Table([[Paragraph(escape(a), cellb), Paragraph(escape(b), cell)] for a, b in rows], colWidths=[110, 365])
    t.setStyle(TableStyle([("GRID", (0, 0), (-1, -1), 0.4, colors.HexColor("#b8c4d4")),
                           ("BACKGROUND", (0, 0), (0, -1), colors.HexColor("#eef3f9")),
                           ("VALIGN", (0, 0), (-1, -1), "TOP"), ("TOPPADDING", (0, 0), (-1, -1), 3),
                           ("BOTTOMPADDING", (0, 0), (-1, -1), 3)]))
    return t


def build(r, dest):
    key = f"{r['scode']}-{r['order_index']}-{r['version']}"
    logs = r["logs"]
    v = r["version"]
    total_v = r["current_version"]
    confirmed = sum(1 for x in logs if x["status"] == "confirmed")
    pct = round(100 * r["order_index"] / max(1, r["m_total"]))
    flow = [Paragraph("BÁO CÁO TIẾN ĐỘ", label), Paragraph(escape(r["title"]), title_style)]
    flow.append(table([
        ("Loại báo cáo", KIND[r["ptype"]]),
        ("Sinh viên", f"{r['sname']} ({r['scode']})"),
        ("Đề tài", f"{r['tcode']} – {r['tname']}"),
        ("Đợt", r["pname"]),
        ("Giảng viên hướng dẫn", r["lname"]),
        ("Mốc tiến độ", f"{r['order_index']}/{r['m_total']} – {r['milestone']}"),
        ("Phiên bản", f"Lần nộp thứ {v} (hiện có {total_v} lần nộp), {timing(r)}"),
        ("Trạng thái báo cáo", STATUS.get(r["status"], r["status"])),
    ]))
    flow.append(Paragraph("1. Mục tiêu và phạm vi", label))
    flow.append(Paragraph(escape(pick(OPENERS, key + "o").format(m=r["milestone"], t=r["tname"])), body))
    if r.get("m_desc"):
        flow.append(Paragraph(escape(pick(SCOPE, key + "s").format(d=r["m_desc"])), body))

    flow.append(Paragraph("2. Công việc đã thực hiện", label))
    upto = max(1, min(len(logs), r["order_index"] + (1 if v > 1 else 0)))
    shown = logs[:upto][-4:] if v == 1 else logs[:upto][-5:]
    if shown:
        for x in shown:
            flow.append(Paragraph(escape(f"Tuần {x['week_number']}: {x['work_done']}"), body))
    else:
        flow.append(Paragraph("Chưa có nhật ký tuần được ghi nhận cho phân công này.", body))

    if v > 1:
        flow.append(Paragraph("3. Nội dung chỉnh sửa theo nhận xét của giảng viên", label))
        if r["prev_reviews"]:
            for rv in r["prev_reviews"]:
                flow.append(Paragraph(escape("Nhận xét lần trước: " + (rv["comments"] or "")), body))
                if rv.get("edit_requirements"):
                    flow.append(Paragraph(escape("Yêu cầu chỉnh sửa: " + rv["edit_requirements"]), body))
        flow.append(Paragraph(escape(
            f"Phiên bản này bổ sung minh chứng cho mốc «{r['milestone']}», làm rõ căn cứ lựa chọn phương án và cập nhật "
            f"phạm vi theo yêu cầu. Nội dung bổ sung nằm ở mục 2 và mục 3 để giảng viên đối chiếu với lần nộp {v - 1}."), body))
        sec = 4
    else:
        sec = 3
    flow.append(Paragraph(f"{sec}. Khó khăn và hướng xử lý", label))
    diffs = [x["difficulties"] for x in logs if x.get("difficulties")][:2]
    flow.append(Paragraph(escape(" ".join(diffs) if diffs else "Chưa phát sinh khó khăn đáng kể ở mốc này."), body))
    flow.append(Paragraph(f"{sec + 1}. Tiến độ tổng hợp", label))
    flow.append(Paragraph(escape(
        f"Đã hoàn thành mốc {r['order_index']}/{r['m_total']} (khoảng {pct}% kế hoạch). Nhật ký tuần đã ghi: {len(logs)}, "
        f"trong đó {confirmed} nhật ký được giảng viên xác nhận."), body))
    nxt = [x["plan_next_week"] for x in logs if x.get("plan_next_week")]
    flow.append(Paragraph(f"{sec + 2}. Kế hoạch tiếp theo", label))
    flow.append(Paragraph(escape(nxt[min(len(nxt), upto) - 1] if nxt else "Hoàn thiện nội dung và chuẩn bị cho mốc kế tiếp."), body))
    flow.append(Spacer(1, 6))
    flow.append(Paragraph(escape(f"Mã lượt nộp trong hồ sơ: {r['scode']}-M{r['order_index']}-V{v}."), small))
    dest.parent.mkdir(parents=True, exist_ok=True)
    SimpleDocTemplate(str(dest), pagesize=A4, title=r["title"], author=r["sname"], leftMargin=50, rightMargin=50,
                      topMargin=44, bottomMargin=40).build(flow)


def main():
    manifest, outdir = sys.argv[1], Path(sys.argv[2])
    register_subset(manifest)
    with open(manifest, encoding="utf-8") as fh:
        rows = json.load(fh)
    result = {}
    for r in rows:
        rel = f"{r['pcode']}/{r['scode']}/m{r['order_index']}-v{r['version']}.pdf"
        dest = outdir / rel
        build(r, dest)
        result[r["sid"]] = {"path": "uploads/reports/seed/" + rel, "size": dest.stat().st_size}
    with open(sys.argv[3], "w", encoding="utf-8") as fh:
        json.dump(result, fh)
    print(len(result), "tệp,", sum(x["size"] for x in result.values()), "bytes")


main()

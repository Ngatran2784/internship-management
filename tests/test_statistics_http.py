"""HTTP test cho thống kê và xuất Excel trên CSDL kiểm thử riêng.

Chuẩn bị:
  1. Nạp database/01_schema.sql vào CSDL internship_roles_*.
  2. Chạy tests/seed_dev.php (bài kiểm thử tự chạy tests/test_statistics.php trên cùng CSDL để tạo dữ liệu thống kê).
  3. Mở máy chủ thử với cùng CSDL:
       $env:INTERNSHIP_TEST_DB = 'internship_roles_enterprise_qa'
       & C:/xampp/php/php.exe -S 127.0.0.1:8157 -t public public/index.php
  4. Chạy: $env:INTERNSHIP_TEST_URL = 'http://127.0.0.1:8157'; python tests/test_statistics_http.py
"""

import http.cookiejar
import io
import json
import os
import pathlib
import re
import subprocess
import urllib.error
import urllib.parse
import urllib.request
import xml.etree.ElementTree as ET
import zipfile

DB = os.environ["INTERNSHIP_TEST_DB"]
URL = os.environ.get("INTERNSHIP_TEST_URL", "http://127.0.0.1:8157")
if not re.fullmatch(r"internship_roles_[a-z0-9_]+", DB) or urllib.parse.urlsplit(URL).hostname not in {"127.0.0.1", "localhost"}:
    raise SystemExit("Use an isolated test database and a loopback test server.")

# Tự chuẩn bị dữ liệu: chạy tests/test_statistics.php trên CHÍNH CSDL mà máy chủ thử đang dùng, để bài kiểm thử
# không phụ thuộc thứ tự chạy hay tệp fixture còn sót từ CSDL khác.
ROOT = pathlib.Path(__file__).resolve().parent.parent
PHP = os.environ.get("INTERNSHIP_TEST_PHP", "C:/xampp/php/php.exe")
provision = subprocess.run([PHP, str(ROOT / "tests" / "test_statistics.php")], env={**os.environ, "INTERNSHIP_TEST_DB": DB},
                           capture_output=True, text=True, encoding="utf-8", timeout=600)
if provision.returncode != 0:
    raise SystemExit("Không chuẩn bị được dữ liệu thống kê:\n" + provision.stdout[-2000:] + provision.stderr[-2000:])
FIXTURE = json.loads((ROOT / "tmp" / "statistics_fixture.json").read_text(encoding="utf-8"))
if FIXTURE.get("database") != DB:
    raise SystemExit("Tệp fixture không thuộc CSDL kiểm thử hiện tại.")
XLSX_MIME = "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
NS = {"m": "http://schemas.openxmlformats.org/spreadsheetml/2006/main"}
passed = 0


def check(description, condition):
    global passed
    assert condition, f"FAIL {description}"
    passed += 1
    print(f"PASS {description}", flush=True)


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


class Client:
    def __init__(self, username=None, password=None):
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect()
        )
        if username:
            token = re.search(r'name="_csrf"\s+value="([^"]+)"', self.get("/login")[1].decode("utf-8"))[1]
            status, _, headers = self.request("/login", {"_csrf": token, "username": username, "password": password})
            check(f"đăng nhập {username}", status == 302 and headers.get("Location", "").endswith("/dashboard"))

    def request(self, path, fields=None):
        data = urllib.parse.urlencode(fields).encode() if fields is not None else None
        try:
            response = self.opener.open(urllib.request.Request(URL + path, data=data), timeout=20)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            return response.status, response.read(), response.headers

    def get(self, path):
        return self.request(path)


def query(**params):
    return urllib.parse.urlencode({k: v for k, v in params.items() if v is not None})


def read_xlsx(binary):
    with zipfile.ZipFile(io.BytesIO(binary)) as archive:
        check("tệp tải về là gói .xlsx hợp lệ", archive.testzip() is None and "xl/workbook.xml" in archive.namelist())
        root = ET.fromstring(archive.read("xl/worksheets/sheet1.xml"))
    rows = []
    for row in root.find("m:sheetData", NS):
        cells = {}
        for cell in row:
            column = re.sub(r"\d", "", cell.get("r"))
            if cell.get("t") == "inlineStr":
                cells[column] = cell.find("m:is/m:t", NS).text or ""
            else:
                value = cell.find("m:v", NS)
                cells[column] = None if value is None else float(value.text)
        rows.append(cells)
    return rows


period = str(FIXTURE["period_id"])
anonymous = Client()
status, _, headers = anonymous.get("/statistics")
check("chưa đăng nhập bị chuyển về /login", status == 302 and headers.get("Location", "").endswith("/login"))
status, _, headers = anonymous.get("/statistics/export?" + query(report="students"))
check("chưa đăng nhập không tải được Excel", status == 302 and "spreadsheet" not in headers.get("Content-Type", ""))

student = Client("sv001", "Sv@12345")
for path in ["/statistics", "/statistics/data?report=students", "/statistics/export?report=students"]:
    check(f"sinh viên bị từ chối {path}", student.get(path)[0] == 403)

admin = Client("admin", "Admin@123")
lecturer = Client("gv001", "Gv@12345")
enterprise = Client(FIXTURE["enterprise_user"], FIXTURE["enterprise_password"])

status, body, headers = admin.get("/statistics/data?" + query(report="students", period_id=period))
data = json.loads(body)
check("admin đọc JSON sinh viên theo đợt", status == 200 and data["ok"] and data["rows"][0]["participants"] == 7
      and "application/json" in headers.get("Content-Type", ""))
check("JSON giữ null cho chỉ số không áp dụng",
      json.loads(lecturer.get("/statistics/data?" + query(report="students", period_id=period))[1])["rows"][0]["unassigned"] is None)

for bad in ["abc", "0", "-5", "1.5", "1%20OR%201=1"]:
    status, body, _ = admin.get(f"/statistics/data?report=students&period_id={bad}")
    check(f"period_id '{bad}' trả 422", status == 422 and json.loads(body)["ok"] is False)
check("period_id dạng mảng trả 422", admin.get("/statistics/data?report=students&period_id[]=1")[0] == 422)
check("đợt không tồn tại trả 422", admin.get("/statistics/data?report=students&period_id=999999")[0] == 422)
check("báo cáo không tồn tại trả 404", admin.get("/statistics/data?report=khong-co")[0] == 404)
check("xuất báo cáo không tồn tại trả 404", admin.get("/statistics/export?report=khong-co")[0] == 404)
check("xuất với bộ lọc sai trả 422", admin.get("/statistics/export?report=students&period_id=abc")[0] == 422)

check("doanh nghiệp không xem kết quả điểm", enterprise.get("/statistics/data?report=results")[0] == 403)
check("doanh nghiệp không xuất kết quả điểm", enterprise.get("/statistics/export?report=results")[0] == 403)
check("doanh nghiệp không lọc doanh nghiệp khác",
      enterprise.get("/statistics/data?" + query(report="students", enterprise_id=FIXTURE["other_enterprise_id"]))[0] == 403)
own = json.loads(enterprise.get("/statistics/data?" + query(report="positions", period_id=period))[1])
check("doanh nghiệp xem vị trí của mình", own["ok"] and len(own["rows"]) == 1 and own["rows"][0]["capacity"] == 5)
check("giảng viên không xem báo cáo vị trí", lecturer.get("/statistics/data?report=positions")[0] == 403)

status, body, _ = admin.get("/statistics?" + query(report="students", period_id=period))
html = body.decode("utf-8")
# Tiêu đề trang đồng bộ với tên mục menu ("Thống kê").
check("trang thống kê hiển thị cho admin", status == 200 and '<h1 class="page-title">Thống kê</h1>' in html and "Xuất Excel" in html)
check("tên đợt chứa <script> được escape", "<script>alert(1)</script>" not in html and "&lt;script&gt;alert(1)&lt;/script&gt;" in html)
check("trang có liên kết xuất Excel giữ bộ lọc", f"/statistics/export?period_id={period}&amp;report=students" in html
      or f"/statistics/export?report=students&amp;period_id={period}" in html)
check("trang báo lỗi bộ lọc với 422", admin.get("/statistics?report=students&period_id=abc")[0] == 422)
check("POST /statistics không tồn tại (chức năng chỉ đọc)", admin.request("/statistics", {"report": "students"})[0] == 404)

for report in ["results", "submissions", "students"]:
    filters = query(report=report, period_id=period)
    data = json.loads(admin.get("/statistics/data?" + filters)[1])
    status, binary, headers = admin.get("/statistics/export?" + filters)
    check(f"xuất {report} trả 200 với MIME xlsx", status == 200 and headers.get("Content-Type") == XLSX_MIME
          and "attachment" in headers.get("Content-Disposition", ""))
    rows = read_xlsx(binary)
    labels = [column["label"] for column in data["columns"]]
    header_index = next(i for i, row in enumerate(rows) if [row.get(chr(65 + j)) for j in range(len(labels))] == labels)
    body_rows = rows[header_index + 1: header_index + 1 + len(data["rows"])]
    same = True
    for expected, actual in zip(data["rows"], body_rows):
        for j, column in enumerate(data["columns"]):
            value, cell = expected[column["key"]], actual.get(chr(65 + j))
            if column["type"] in ("int", "decimal"):
                same &= (value is None and cell is None) or (value is not None and cell is not None and abs(cell - value) < 1e-9)
            elif column["type"] == "text":
                same &= (value or None) == (cell or None)
    check(f"Excel {report} khớp dữ liệu JSON cùng bộ lọc ({len(data['rows'])} dòng)", same and len(body_rows) == len(data["rows"]))
    check(f"Excel {report} ghi bộ lọc đợt", any(str(row.get("B", "")).startswith(data["filters"]["period"]["code"]) for row in rows[:5]))

results = read_xlsx(admin.get("/statistics/export?" + query(report="results", period_id=period))[1])
check("tên sinh viên bắt đầu bằng = vẫn là văn bản trong Excel",
      any(row.get("C") == '=HYPERLINK("http://x.test","bấm")' for row in results))
lecturer_rows = json.loads(lecturer.get("/statistics/data?" + query(report="results", period_id=period))[1])["rows"]
lecturer_file = read_xlsx(lecturer.get("/statistics/export?" + query(report="results", period_id=period))[1])
check("giảng viên xuất đúng phạm vi đang xem",
      sum(1 for row in lecturer_file if str(row.get("B", "")).startswith("svstat_")) == len(lecturer_rows) == 3)
empty = read_xlsx(admin.get("/statistics/export?" + query(report="positions", period_id=FIXTURE["empty_period_id"]))[1])
check("xuất báo cáo rỗng có dòng thông báo", any(row.get("A") == "Không có dữ liệu phù hợp bộ lọc." for row in empty))

print(f"{passed} PASS, 0 FAIL")

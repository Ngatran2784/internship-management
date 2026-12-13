"""Tệp báo cáo không còn trên máy chủ: phải hiện thông báo dễ hiểu, không lỗi PHP/500/chuỗi thô."""
import http.cookiejar
import sys
sys.stdout.reconfigure(encoding="utf-8")
import os
from pathlib import Path
import re
import subprocess
import urllib.error
import urllib.parse
import urllib.request

db = os.environ["INTERNSHIP_TEST_DB"]
assert re.fullmatch(r"internship_roles_[a-z0-9_]+", db)
url = os.environ.get("INTERNSHIP_TEST_URL", "http://127.0.0.1:8144").rstrip("/")
assert urllib.parse.urlsplit(url).hostname in {"127.0.0.1", "localhost"}
password = os.environ.get("INTERNSHIP_SEED_PASSWORD", "Cnpm@2026")
mysql = os.environ.get("INTERNSHIP_TEST_MYSQL", "C:/xampp/mysql/bin/mysql.exe")
row = subprocess.check_output([mysql, "-h", "127.0.0.1", "-u", "root", "-BN", db, "-e",
    "SELECT u.username,s.id,s.report_id,s.file_path FROM report_submissions s JOIN internship_reports r ON r.id=s.report_id "
    "JOIN users u ON u.id=r.student_id WHERE s.file_path LIKE 'uploads/reports/%' ORDER BY s.id LIMIT 1"],
    text=True, encoding="utf-8").strip().split("\t")
username, sid, rid, path = row
file = Path("public", path)
assert file.is_file(), file
client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
body = client.open(url + "/login").read().decode()
token = re.search(r'name="_csrf"\s+value="([^"]+)"', body)[1]
client.open(url + "/login", urllib.parse.urlencode({"username": username, "password": password, "_csrf": token}).encode())
fails = 0
def check(name, ok):
    global fails
    print(("PASS " if ok else "FAIL ") + name)
    fails += 0 if ok else 1
hidden = file.with_suffix(".pdf.hidden")
file.rename(hidden)
try:
    with client.open(url + "/internship-reports/download?submission_id=" + sid) as r:
        page = r.read().decode()
        check("tệp thiếu: trả về trang chi tiết (HTTP 200), không 500", r.status == 200 and f"/internship-reports/detail?id={rid}" in r.url)
        check("có thông báo dễ hiểu trong giao diện", "không còn trên máy chủ" in page and "Lịch sử nộp" in page)
        check("không lộ lỗi PHP", not re.search(r"Fatal error|Warning:|Stack trace|Notice:", page))
finally:
    hidden.rename(file)
with client.open(url + "/internship-reports/download?submission_id=" + sid) as r:
    check("tệp trở lại: tải bình thường", r.read(5) == b"%PDF-")
print(f"{3 + 1 - fails} PASS, {fails} FAIL")
raise SystemExit(1 if fails else 0)

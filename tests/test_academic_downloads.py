"""Verify every seeded report PDF over HTTP with the owning student's session, and its content."""
from collections import defaultdict
from pypdf import PdfReader
from concurrent.futures import ThreadPoolExecutor
import http.cookiejar
import os
from pathlib import Path
import re
import subprocess
import urllib.parse
import urllib.request

db = os.environ["INTERNSHIP_TEST_DB"]
assert re.fullmatch(r"internship_roles_presentation(?:_[a-z0-9_]+)?", db)
url = os.environ.get("INTERNSHIP_TEST_URL", "http://127.0.0.1:8144").rstrip("/")
assert urllib.parse.urlsplit(url).hostname in {"127.0.0.1", "localhost"}
# Mật khẩu khởi tạo của 02_seed_data.sql (đã ghi trong README); có thể ghi đè bằng INTERNSHIP_SEED_PASSWORD.
password = os.environ.get("INTERNSHIP_SEED_PASSWORD", "Cnpm@2026")
mysql = os.environ.get("INTERNSHIP_TEST_MYSQL", "C:/xampp/mysql/bin/mysql.exe")
rows = subprocess.check_output([mysql, "-h", "127.0.0.1", "-u", "root", "-BN", db, "-e",
    "SELECT u.username,s.id,s.file_path,s.version FROM report_submissions s JOIN internship_reports r ON r.id=s.report_id "
    "JOIN users u ON u.id=r.student_id WHERE s.file_path LIKE 'uploads/reports/%'"],
    text=True, encoding="utf-8").splitlines()
grouped = defaultdict(list)
for row in rows:
    username, id_, path, version = row.split("\t")
    grouped[username].append((id_, path, version))

def verify(pair):
    username, files = pair
    client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    with client.open(url + "/login", timeout=30) as response:
        body = response.read().decode()
    token = re.search(r'name="_csrf"\s+value="([^"]+)"', body)[1]
    fields = urllib.parse.urlencode({"username": username, "password": password, "_csrf": token}).encode()
    with client.open(url + "/login", fields, timeout=30) as response:
        assert response.url.endswith("/dashboard"), username
    for id_, path, version in files:
        with client.open(url + "/internship-reports/download?submission_id=" + id_, timeout=30) as response:
            content = response.read()
            assert response.status == 200 and response.headers["Content-Disposition"].startswith("attachment"), id_
            assert content.startswith(b"%PDF-") and content == Path("public", path).read_bytes(), id_
        reader = PdfReader(str(Path("public", path)))
        assert len(reader.pages) >= 1, id_
        text = reader.pages[0].extract_text()
        assert username in text and f"Lần nộp thứ {version}" in text, id_
    return len(files)

assert len(rows) >= 263
with ThreadPoolExecutor(max_workers=6) as executor:
    verified = sum(executor.map(verify, grouped.items()))
assert verified == len(rows)
print(f"PASS {verified} PDF downloaded by {len(grouped)} owners and parsed with extractable Vietnamese text")

"""Read-only pagination/role regression on a fresh 02_seed_data.sql database.

Requires beautifulsoup4; INTERNSHIP_TEST_DB=internship_roles_presentation_* and
INTERNSHIP_TEST_URL pointing at a loopback server using the same database.
"""
import http.cookiejar
import math
import os
import re
import subprocess
import sys
import urllib.error
import urllib.parse
import urllib.request
from bs4 import BeautifulSoup

sys.stdout.reconfigure(encoding="utf-8")
DB = os.environ["INTERNSHIP_TEST_DB"]
BASE = os.environ["INTERNSHIP_TEST_URL"].rstrip("/")
assert re.fullmatch(r"internship_roles_presentation_[a-z0-9_]+", DB)
assert urllib.parse.urlsplit(BASE).hostname in {"localhost", "127.0.0.1"}
MYSQL = os.environ.get("INTERNSHIP_TEST_MYSQL", "C:/xampp/mysql/bin/mysql.exe")
checks = 0


def sql(query):
    return subprocess.check_output([MYSQL, "-h", "127.0.0.1", "-P", "3306", "-u", "root", "-BN",
                                    "--default-character-set=utf8mb4", DB, "-e", query], encoding="utf-8").strip()


def check(label, ok):
    global checks
    assert ok, label
    checks += 1
    print("PASS " + label, flush=True)


class Client:
    def __init__(self, username):
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        _, body = self.get("/login")
        token = BeautifulSoup(body, "html.parser").select_one('input[name="_csrf"]')["value"]
        with self.opener.open(BASE + "/login", urllib.parse.urlencode({"username": username,
                "password": os.environ.get("INTERNSHIP_SEED_PASSWORD", "Cnpm@2026"), "_csrf": token}).encode()) as response:
            assert response.url.endswith("/dashboard"), username

    def get(self, path):
        try:
            with self.opener.open(BASE + path, timeout=60) as response:
                return response.status, response.read().decode()
        except urllib.error.HTTPError as error:
            return error.code, error.read().decode()

    def logout(self):
        _, body = self.get('/profile')
        token = BeautifulSoup(body, 'html.parser').select_one('input[name="_csrf"]')['value']
        with self.opener.open(BASE + '/logout', urllib.parse.urlencode({'_csrf': token}).encode(), timeout=60) as response:
            assert response.url.endswith('/login'), 'POST logout must redirect to login'
        _, body = self.get('/dashboard')
        return BeautifulSoup(body, 'html.parser').select_one('input[name="username"]') is not None


def page(client, path, query=None):
    status, html = client.get(path + ("?" + urllib.parse.urlencode(query) if query else ""))
    assert status == 200 and not re.search(r"Fatal error|Warning:|SQLSTATE\[", html), (path, query, status)
    soup = BeautifulSoup(html, "html.parser")
    bodies = soup.select("table tbody")
    # Reports also has a student's milestone table; its paged report table is last.
    rows = bodies[-1].find_all("tr", recursive=False) if bodies else []
    rows = [r for r in rows if not r.select_one("td[colspan]")]
    footer = next((p for p in soup.select(".card-footer p") if "Hiển thị" in p.get_text()), None)
    summary = [int(s.get_text().replace(".", "")) for s in footer.select("strong")] if footer else [0, 0, 0]
    return soup, rows, summary


admin = Client("QT01")
totals = {
    "/users": int(sql("SELECT COUNT(*) FROM users")),
    "/enterprises": int(sql("SELECT COUNT(*) FROM enterprises")),
    "/internship-reports": int(sql("SELECT COUNT(*) FROM internship_reports")),
    "/rubrics/results": int(sql("SELECT COUNT(*) FROM topic_assignments WHERE status='published'")),
    "/placements": int(sql("SELECT COUNT(*) FROM position_placements")),
}
for path, total in totals.items():
    last = max(1, math.ceil(total / 20))
    for raw, expected in [(1, 1), (max(1, last // 2), max(1, last // 2)), (last, last),
                          (-5, 1), (0, 1), ("abc", 1), (999999, last), ("1 OR 1=1", 1)]:
        _, rows, summary = page(admin, path, {"page": raw})
        count = min(20, max(0, total - (expected - 1) * 20))
        check(f"{path} page={raw}: rows/total/bounds", len(rows) == count and summary ==
              ([(expected - 1) * 20 + 1, (expected - 1) * 20 + count, total] if total else [0, 0, 0]))
    for size in [20, 50, 100, -1, 999, "abc"]:
        _, rows, summary = page(admin, path, {"per_page": size})
        check(f"{path} per_page={size}", len(rows) == min(size if size in [20, 50, 100] else 20, total)
              and summary[-1] == total)
    status, html = admin.get(path + "?page[]=2&per_page[]=100&keyword[]=x&period_id[]=1")
    check(f"{path} array inputs do not crash", status == 200 and not re.search(r"Fatal error|Warning:|SQLSTATE\[", html))

filters = {
    "/users": {"keyword": "SV22", "role": "student", "status": "1"},
    "/enterprises": {"keyword": "Công ty", "status": "active"},
    "/rubrics/results": {"keyword": "SV21"},
    "/placements": {"period_id": sql("SELECT period_id FROM internship_positions p JOIN position_placements pp ON pp.position_id=p.id LIMIT 1")},
    "/internship-reports": {"period_id": sql("SELECT period_id FROM internship_reports LIMIT 1")},
}
for path, query in filters.items():
    _, _, summary = page(admin, path, query)
    soup, rows, next_summary = page(admin, path, {**query, "page": 2})
    check(f"{path} filter total stable across pages", summary[-1] == next_summary[-1] and len(rows) <= 20)
    links = soup.select(".pagination a[href]")
    check(f"{path} page links retain filters", all(all(urllib.parse.parse_qs(urllib.parse.urlsplit(a['href']).query).get(k) == [v]
                                                            for k, v in query.items()) for a in links))

for path in ["/users", "/enterprises", "/rubrics/results"]:
    for needle in ["no_such_record_9fd611", "' OR 1=1 --", '\"><svg onload="alert(771)">']:
        soup, rows, summary = page(admin, path, {"keyword": needle, "page": 99999})
        check(f"{path} literal search / XSS {needle!r}", not rows and summary == [0, 0, 0]
              and not soup.select('svg[onload]'))

# Ký tự đại diện của LIKE ('%' và '_') phải được tìm theo NGHĨA ĐEN: số kết quả bằng đúng số bản ghi thực sự chứa
# ký tự đó (đếm độc lập bằng LOCATE, không dùng LIKE). Trước đây bài kiểm thử giả định dữ liệu không có '_' nên kỳ vọng
# rỗng; dữ liệu hợp lệ có tài khoản như "tbm_gv" nên kỳ vọng đúng là "chỉ các bản ghi chứa '_' thật", không phải rỗng.
literal_sql = {
    "/users": "SELECT COUNT(*) FROM users u WHERE LOCATE({n}, u.username) OR LOCATE({n}, u.email) OR LOCATE({n}, u.full_name)",
    "/enterprises": "SELECT COUNT(*) FROM enterprises e WHERE LOCATE({n}, e.code) OR LOCATE({n}, e.name) OR LOCATE({n}, COALESCE(e.tax_code, ''))",
    "/rubrics/results": "SELECT COUNT(*) FROM topic_assignments a JOIN users u ON u.id = a.student_id JOIN topics t ON t.id = a.topic_id"
                        " WHERE a.status = 'published' AND (LOCATE({n}, u.username) OR LOCATE({n}, u.full_name) OR LOCATE({n}, t.name))",
}
all_rows = {path: page(admin, path)[2][-1] for path in literal_sql}
for path, query in literal_sql.items():
    for needle in ["%", "_"]:
        expected = int(sql(query.format(n="'" + needle + "'")))
        _, rows, summary = page(admin, path, {"keyword": needle})
        check(f"{path} '{needle}' is literal: {summary[-1]} results = {expected} records containing '{needle}'",
              summary[-1] == expected and len(rows) == min(expected, 20))
        if expected < all_rows[path]:
            check(f"{path} '{needle}' is not a wildcard (would match all {all_rows[path]} rows)", summary[-1] < all_rows[path])

access = {
    "TBM01": {"/users": 403, "/enterprises": 200, "/rubrics/results": 200, "/placements": 200, "/internship-reports": 403},
    "GV0001": {"/users": 403, "/enterprises": 403, "/rubrics/results": 403, "/placements": 403, "/internship-reports": 200},
    "SV22021": {"/users": 403, "/enterprises": 403, "/rubrics/results": 403, "/placements": 403, "/internship-reports": 200},
    "DN01A": {"/users": 403, "/enterprises": 403, "/rubrics/results": 403, "/placements": 200, "/internship-reports": 200},
}
for username, paths in access.items():
    client = Client(username)
    for path, expected in paths.items():
        code, _ = client.get(path + "?page=999&per_page=100")
        check(f"{username} direct URL {path}", code == expected)
    check(f"{username} POST logout invalidates session", client.logout())
check('QT01 POST logout invalidates session', admin.logout())
print(f"{checks} PASS, 0 FAIL")

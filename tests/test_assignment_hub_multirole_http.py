"""Trang gộp "Phân công đề tài": tài khoản Trưởng bộ môn kiêm Giảng viên phải gửi mode=department_head.

Lỗi gốc: admin_sidebar.php dùng biến vòng lặp $role trong phạm vi view nên $role rò ra ngoài và biểu mẫu
của đợt đồ án mang mode=lecturer, khiến "Tạo phương án phân công" bị từ chối.
Dùng: INTERNSHIP_TEST_DB=internship_roles_xxx INTERNSHIP_TEST_URL=http://127.0.0.1:PORT python tests/test_assignment_hub_multirole_http.py
Cần tài khoản tbm_gv của tests/seed_dev.php.
"""
import http.cookiejar
import os
import re
import subprocess
import urllib.parse
import urllib.request
import uuid

DB = os.environ["INTERNSHIP_TEST_DB"]
URL = os.environ.get("INTERNSHIP_TEST_URL", "http://127.0.0.1:8125").rstrip("/")
if not re.fullmatch(r"internship_roles_[a-z0-9_]+", DB) or urllib.parse.urlsplit(URL).hostname not in {"127.0.0.1", "localhost"}:
    raise SystemExit("Use an isolated test database and a loopback test server.")
MYSQL = os.environ.get("INTERNSHIP_TEST_MYSQL", "C:/xampp/mysql/bin/mysql.exe")


def sql(query):
    return subprocess.check_output([MYSQL, "-h", "127.0.0.1", "-u", "root", "-BN", DB, "-e", query], text=True, encoding="utf-8").strip()


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect())


def fetch(path, fields=None):
    data = urllib.parse.urlencode(fields).encode() if fields is not None else None
    try:
        with client.open(URL + path, data, timeout=30) as response:
            return response.status, response.read().decode("utf-8")
    except urllib.error.HTTPError as error:
        return error.code, error.read().decode("utf-8", "replace")


passed = 0


def check(label, condition):
    global passed
    if not condition:
        raise SystemExit("FAIL " + label)
    passed += 1
    print("PASS", label)


suffix = uuid.uuid4().hex[:6]
period = int(sql(
    f"INSERT INTO internship_periods (code,name,type,start_date,end_date,status) VALUES ('HUB{suffix.upper()}','Đợt đồ án hub {suffix}','graduation_project',CURDATE()-INTERVAL 1 DAY,CURDATE()+INTERVAL 30 DAY,'active'); SELECT LAST_INSERT_ID()"))
try:
    token = re.search(r'name="_csrf"\s+value="([^"]+)"', fetch("/login")[1])[1]
    status, _ = fetch("/login", {"username": "tbm_gv", "password": "TbmGv@123", "_csrf": token})
    check("đăng nhập tài khoản Trưởng bộ môn kiêm Giảng viên", status in (200, 302))
    for tab in ("results", "wishes", "lecturers"):
        status, body = fetch(f"/assignments?type=graduation_project&period_id={period}&tab={tab}")
        modes = set(re.findall(r'name="mode"\s+value="([^"]*)"', body))
        check(f"tab {tab}: trang gộp trả 200", status == 200)
        check(f"tab {tab}: mọi biểu mẫu dùng mode=department_head (gặp {sorted(modes)})", modes <= {"department_head"})
    status, body = fetch(f"/assignments?type=graduation_project&period_id={period}&tab=results")
    check("tab results có biểu mẫu Tạo phương án phân công", "Tạo phương án phân công" in body and 'value="preview"' in body)
finally:
    sql(f"DELETE FROM internship_periods WHERE id={period}")
print(f"{passed} PASS, 0 FAIL")

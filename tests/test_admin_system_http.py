"""HTTP test: Nhật ký hệ thống, Cấu hình hệ thống, khóa đăng nhập và hết hạn phiên.

Chạy trên CSDL kiểm thử riêng đã nạp database/01_schema.sql + tests/seed_dev.php:

    $env:INTERNSHIP_TEST_DB = 'internship_roles_admin_qa'
    & C:/xampp/php/php.exe -S 127.0.0.1:8177 -t public public/index.php      # cửa sổ khác, cùng biến môi trường
    $env:INTERNSHIP_TEST_URL = 'http://127.0.0.1:8177'
    python tests/test_admin_system_http.py

Kiểm thử đặt lại cấu hình về mặc định khi kết thúc.
"""

import glob
import html
import http.cookiejar
import json
import os
import re
import subprocess
import urllib.error
import urllib.parse
import urllib.request
import uuid

DB = os.environ["INTERNSHIP_TEST_DB"]
URL = os.environ.get("INTERNSHIP_TEST_URL", "http://127.0.0.1:8177")
SESSION_DIR = os.environ.get("INTERNSHIP_SESSION_DIR", "C:/xampp/tmp")
if not re.fullmatch(r"internship_roles_[a-z0-9_]+", DB) or urllib.parse.urlsplit(URL).hostname not in {"127.0.0.1", "localhost"}:
    raise SystemExit("Use an isolated test database and a loopback test server.")
MYSQL = os.environ.get("INTERNSHIP_TEST_MYSQL", "C:/xampp/mysql/bin/mysql.exe")
PASSED = 0
KEY = uuid.uuid4().hex[:8]


def sql(query):
    return subprocess.check_output(
        [MYSQL, "-h", "127.0.0.1", "-u", "root", "-N", "-B", "--default-character-set=utf8mb4", DB, "-e", query],
        encoding="utf-8",
    ).strip()


def check(description, condition):
    global PASSED
    assert condition, f"FAIL {description}"
    PASSED += 1
    print(f"PASS {description}", flush=True)


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


class Client:
    def __init__(self):
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoRedirect())
        self.csrf = None

    def request(self, path, fields=None):
        data = urllib.parse.urlencode(fields, doseq=True).encode() if fields is not None else None
        try:
            response = self.opener.open(urllib.request.Request(URL + path, data=data), timeout=20)
            return response.status, response.read().decode("utf-8"), response.headers
        except urllib.error.HTTPError as error:
            return error.code, error.read().decode("utf-8", "replace"), error.headers

    def token(self, path="/login"):
        self.csrf = re.search(r'name="_csrf"\s+value="([^"]+)"', self.request(path)[1])[1]
        return self.csrf

    def login(self, username, password):
        self.token()
        status, _, headers = self.request("/login", {"_csrf": self.csrf, "username": username, "password": password})
        if status == 302 and headers.get("Location", "").endswith("/dashboard"):
            self.token("/profile")
            return True
        return False

    def session_id(self):
        return next(c.value for c in self.jar if c.name == "INTERNSHIP_SESSID")


def login(username, password):
    client = Client()
    check(f"đăng nhập {username}", client.login(username, password))
    return client


def flash_error(client):
    body = client.request("/login")[1]
    match = re.search(r'<div class="text-danger fw-medium">(.*?)</div>', body, re.S)
    return html.unescape(re.sub(r"<[^>]+>", " ", match[1])) if match else body


def settings_payload(client, **overrides):
    values = {
        "_csrf": client.csrf, "system_name": "HỆ THỐNG QUẢN LÝ THỰC TẬP VÀ ĐỒ ÁN", "site_name": "QUẢN LÝ THỰC TẬP & ĐỒ ÁN",
        "audit_page_size": "25", "session_timeout_minutes": "120", "login_max_attempts": "5",
        "login_lock_minutes": "15", "audit_business_events": "1",
        # Cấu hình mới: chỉ tiêu phản biện mặc định (trước đây cố định 5 trong mã) nay là một trường của biểu mẫu.
        "reviewer_default_quota": "5",
    }
    values.update(overrides)
    return values


def settings_db():
    rows = sql("SELECT setting_key, setting_value FROM system_settings")
    return dict(line.split("\t", 1) for line in rows.splitlines() if line)


# Trạng thái đầu trên CSDL kiểm thử: cấu hình mặc định, không có khóa đăng nhập.
sql("DELETE FROM system_settings; DELETE FROM login_attempts")

# ---------------------------------------------------------------- 5 vai trò
check("CSDL kiểm thử có đúng 5 vai trò, không có training_dept",
      sql("SELECT GROUP_CONCAT(name ORDER BY name) FROM roles") == "admin,department_head,enterprise,lecturer,student")

# ---------------------------------------------------------------- Phân quyền
anonymous = Client()
for path in ("/admin/audit-logs", "/admin/settings"):
    status, _, headers = anonymous.request(path)
    check(f"chưa đăng nhập {path} chuyển về /login", status == 302 and headers["Location"].endswith("/login"))
for username, password in (("tbm001", "Tbm@12345"), ("gv001", "Gv@12345"), ("sv001", "Sv@12345"), ("dn001", "Dn@12345"), ("tbm_gv", "TbmGv@123")):
    client = login(username, password)
    for path in ("/admin/audit-logs", "/admin/settings"):
        check(f"{username} bị chặn GET {path} (403)", client.request(path)[0] == 403)
    before = settings_db()
    check(f"{username} bị chặn POST lưu cấu hình",
          client.request("/admin/settings", settings_payload(client, site_name="Bị chiếm quyền"))[0] == 403 and settings_db() == before)
    check(f"{username} bị chặn POST khôi phục mặc định", client.request("/admin/settings/reset", {"_csrf": client.csrf})[0] == 403)

# ---------------------------------------------------------------- Ghi nhật ký đăng nhập
admin = login("admin", "Admin@123")
check("ghi nhật ký đăng nhập thành công kèm IP",
      sql("SELECT CONCAT(actor_name,'|',actor_role,'|',result,'|',ip_address) FROM audit_logs WHERE action='login' ORDER BY id DESC LIMIT 1")
      == "admin|admin|success|127.0.0.1")
secret = f"MatKhauBiMat{KEY}"
probe = Client()
probe.login(f"admin{secret}", secret)
row = sql("SELECT CONCAT(actor_name,'|',actor_role,'|',result) FROM audit_logs WHERE action='login' ORDER BY id DESC LIMIT 1")
check("đăng nhập sai ghi Thất bại, không lưu định danh/mật khẩu đã nhập",
      row == "Chưa xác thực|guest|failure" and sql(f"SELECT COUNT(*) FROM audit_logs WHERE CONCAT_WS(' ',actor_name,description) LIKE '%{secret}%'") == "0")

# ---------------------------------------------------------------- Cấu hình hợp lệ, áp dụng, tải lại
status, _, headers = admin.request("/admin/settings", settings_payload(
    admin, system_name="Cổng Thực tập Đại học Vinh", site_name="THỰC TẬP VINHUNI", audit_page_size="10",
    session_timeout_minutes="30", login_max_attempts="3", login_lock_minutes="1", audit_business_events="0"))
check("lưu cấu hình hợp lệ chuyển hướng về trang cấu hình", status == 302 and headers["Location"].endswith("/admin/settings"))
page = admin.request("/admin/settings")[1]
check("thông báo thành công và giá trị còn sau khi tải lại",
      "Đã lưu cấu hình hệ thống (7 mục thay đổi)" in page and 'value="Cổng Thực tập Đại học Vinh"' in page and 'value="30"' in page
      and re.search(r'value="10"\s+selected', page) is not None)
check("lưu vào CSDL", settings_db()["site_name"] == "THỰC TẬP VINHUNI" and settings_db()["audit_business_events"] == "0")
dashboard = admin.request("/dashboard")[1]
check("tên sidebar và tên hệ thống được áp dụng thực tế",
      "THỰC TẬP VINHUNI" in dashboard and "<title>Tổng quan hệ thống" in dashboard and "| Cổng Thực tập Đại học Vinh</title>" in dashboard)
check("trang đăng nhập dùng tên hệ thống mới", "Cổng Thực tập Đại học Vinh" in Client().request("/login")[1])
check("nhật ký ghi thay đổi cấu hình",
      "Thay đổi:" in sql("SELECT description FROM audit_logs WHERE action='settings' AND result='success' ORDER BY id DESC LIMIT 1"))

# ---------------------------------------------------------------- Cấu hình sai hoặc trống
before = settings_db()
for label, override in (
    ("tên trống", {"site_name": "   "}),
    ("tên chứa thẻ HTML", {"system_name": "<script>alert(1)</script>"}),
    ("tên quá dài", {"site_name": "A" * 101}),
    ("số dòng ngoài danh sách", {"audit_page_size": "7"}),
    ("phiên dưới 5 phút", {"session_timeout_minutes": "4"}),
    ("phiên không phải số", {"session_timeout_minutes": "abc"}),
    ("số lần sai quá lớn", {"login_max_attempts": "11"}),
    ("thời gian khóa số thập phân", {"login_lock_minutes": "1.5"}),
    ("bật/tắt nhật ký sai giá trị", {"audit_business_events": "2"}),
    ("chỉ tiêu phản biện vượt 50", {"reviewer_default_quota": "51"}),
    ("thiếu trường", {"login_lock_minutes": None}),
):
    payload = {k: v for k, v in settings_payload(admin, **override).items() if v is not None}
    status, body, _ = admin.request("/admin/settings", payload)
    check(f"từ chối cấu hình sai: {label} (422, không lưu)", status == 422 and "Chưa lưu được cấu hình" in body and settings_db() == before)
status, body, _ = admin.request("/admin/settings", settings_payload(admin, system_name="<b>x</b>"))
check("giá trị sai được hiển thị lại đã escape", "&lt;b&gt;x&lt;/b&gt;" in body and "<b>x</b>" not in body)
check("ghi nhật ký lưu cấu hình thất bại",
      sql("SELECT result FROM audit_logs WHERE action='settings' ORDER BY id DESC LIMIT 1") == "failure")
check("POST thiếu CSRF bị chặn (403) và không lưu",
      admin.request("/admin/settings", {k: v for k, v in settings_payload(admin, site_name="Không CSRF").items() if k != "_csrf"})[0] == 403
      and settings_db() == before)
check("POST sai CSRF khôi phục bị chặn", admin.request("/admin/settings/reset", {"_csrf": "sai"})[0] == 403 and settings_db() == before)

# ---------------------------------------------------------------- Khóa đăng nhập tạm thời (3 lần, 1 phút)
victim = f"khoa{KEY}"
hashed = subprocess.check_output(["C:/xampp/php/php.exe", "-r", "echo password_hash('Khoa@12345', PASSWORD_BCRYPT);"], encoding="utf-8")
sql(f"INSERT INTO users (username,email,password,full_name) VALUES ('{victim}','{victim}@example.test','{hashed}','Tai khoan khoa thu')")
sql(f"INSERT INTO user_roles (user_id, role_id) SELECT u.id, r.id FROM users u, roles r WHERE u.username='{victim}' AND r.name='student'")
attacker = Client()
for attempt in range(3):
    attacker.login(victim, "SaiMatKhau1")
message = flash_error(attacker)
check("lần sai thứ 3 thông báo khóa tạm thời", "tạm thời bị khóa" in message)
check("đúng mật khẩu khi đang bị khóa vẫn bị từ chối", not Client().login(victim, "Khoa@12345"))
check("ghi nhật ký khóa đăng nhập", sql("SELECT COUNT(*) FROM audit_logs WHERE action='login_locked'") != "0")
check("bảng khóa chỉ lưu băm SHA-256, không lưu tên đăng nhập",
      sql(f"SELECT COUNT(*) FROM login_attempts WHERE identifier_hash = SHA2('{victim}', 256) AND locked_until > NOW()") == "1"
      and sql(f"SELECT COUNT(*) FROM login_attempts WHERE identifier_hash LIKE '%{victim}%'") == "0")
sql(f"UPDATE login_attempts SET locked_until = NOW() - INTERVAL 1 SECOND WHERE identifier_hash = SHA2('{victim}', 256)")
check("hết thời gian khóa thì đăng nhập đúng được", Client().login(victim, "Khoa@12345"))
check("đăng nhập thành công xóa bộ đếm", sql(f"SELECT COUNT(*) FROM login_attempts WHERE identifier_hash = SHA2('{victim}', 256)") == "0")

# ---------------------------------------------------------------- Hết hạn phiên (30 phút đã cấu hình)
idle = login(victim, "Khoa@12345")
session_file = os.path.join(SESSION_DIR, "sess_" + idle.session_id())
with open(session_file, encoding="utf-8") as handle:
    content = handle.read()
check("phiên ghi thời điểm thao tác cuối", "last_activity|i:" in content)
with open(session_file, "w", encoding="utf-8") as handle:
    handle.write(re.sub(r"last_activity\|i:\d+", "last_activity|i:1000", content))
status, _, headers = idle.request("/dashboard")
check("phiên quá 30 phút không thao tác bị đăng xuất", status == 302 and headers["Location"].endswith("/login"))
check("thông báo phiên hết hạn ở trang đăng nhập", "Phiên đăng nhập đã hết hạn" in flash_error(idle))
check("phiên còn hạn vẫn hoạt động bình thường", admin.request("/dashboard")[0] == 200)

# ---------------------------------------------------------------- Nhật ký nghiệp vụ tắt/bật
check("nhật ký nghiệp vụ đang tắt", settings_db()["audit_business_events"] == "0")

# ---------------------------------------------------------------- Đọc, thống kê, lọc, phân trang, chi tiết
marker = f"KIEMTHU{KEY}"
sql("INSERT INTO audit_logs (actor_id,actor_name,actor_role,action,target_type,target_id,result,description,ip_address,created_at) "
    "SELECT NULL,'nguoi_thu','lecturer','update','topic',seq,IF(seq % 4 = 0,'failure','success'),"
    f"CONCAT('{marker} lần ', seq),'10.0.0.' , '2026-01-15 08:00:00' + INTERVAL seq MINUTE "
    "FROM (SELECT a.n + b.n * 10 + 1 AS seq FROM (SELECT 0 n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 "
    "UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) a, (SELECT 0 n UNION SELECT 1 UNION SELECT 2) b) s")
sql("INSERT INTO audit_logs (actor_name,actor_role,action,target_type,result,description,created_at) VALUES "
    "('xss_<script>alert(1)</script>','guest','login','user','failure','<img src=x onerror=alert(1)>',NOW())")
body = admin.request("/admin/audit-logs")[1]
counts = sql("SELECT CONCAT(COUNT(*),'|',SUM(created_at >= CURDATE()),'|',SUM(result='success'),'|',SUM(result='failure')) FROM audit_logs").split("|")
cards = [int(x.replace(".", "")) for x in re.findall(r'<div class="h3 mb-0">([\d.]+)</div>', body)]
check("bốn thẻ thống kê khớp truy vấn CSDL", cards == [int(c) for c in counts])
check("tiêu đề, mô tả và nút làm mới", "Theo dõi và giám sát các hoạt động của người dùng trên hệ thống" in body and "Làm mới" in body)
check("escape dữ liệu nhật ký (XSS)", "<script>alert(1)</script>" not in body and "<img src=x" not in body and "xss_&lt;script&gt;" in body)
status, body, _ = admin.request("/admin/audit-logs?" + urllib.parse.urlencode({"q": marker}))
check("tìm theo nội dung: 30 bản ghi, 10 dòng/trang theo cấu hình",
      status == 200 and "Tổng 30 bản ghi" in body and body.count('data-bs-target="#audit-detail"') == 10 and "Hiển thị <span class=\"fw-medium\">1</span>–<span class=\"fw-medium\">10</span>" in body)
status, body, _ = admin.request("/admin/audit-logs?" + urllib.parse.urlencode({"q": marker, "page": 3}))
check("phân trang trang 3 hiển thị 21–30", "<span class=\"fw-medium\">21</span>–<span class=\"fw-medium\">30</span>" in body)
status, body, _ = admin.request("/admin/audit-logs?" + urllib.parse.urlencode({"q": marker, "page": 99}))
check("trang vượt quá được đưa về trang cuối", status == 200 and "<span class=\"fw-medium\">21</span>–" in body)
for label, params, expected in (
    ("kết quả thất bại", {"q": marker, "result": "failure"}, 7),
    ("vai trò giảng viên + hành động sửa", {"q": marker, "role": "lecturer", "action": "update"}, 30),
    ("tên đăng nhập khớp một phần", {"actor": "nguoi_t", "q": marker}, 30),
    ("khoảng ngày một ngày", {"q": marker, "from": "2026-01-15", "to": "2026-01-15"}, 30),
    ("khoảng ngày không có dữ liệu", {"q": marker, "from": "2026-01-16", "to": "2026-01-20"}, 0),
    ("SQL Injection được coi là chuỗi", {"q": "' OR 1=1 -- "}, 0),
    ("ký tự đại diện % được coi là chữ", {"q": "%"}, 0),
):
    status, body, _ = admin.request("/admin/audit-logs?" + urllib.parse.urlencode(params))
    total = re.search(r"Tổng ([\d.]+) bản ghi", body)
    check(f"lọc {label}: {expected}", status == 200 and total is not None and int(total[1].replace(".", "")) == expected)
check("trạng thái không có dữ liệu", "Không có nhật ký phù hợp" in body)
for label, params in (
    ("ngày sai định dạng", {"from": "15/01/2026"}),
    ("ngày không tồn tại", {"to": "2026-02-30"}),
    ("từ ngày sau đến ngày", {"from": "2026-02-01", "to": "2026-01-01"}),
    ("vai trò đã loại bỏ training_dept", {"role": "training_dept"}),
    ("hành động không hỗ trợ", {"action": "drop"}),
    ("kết quả sai", {"result": "ok"}),
):
    status, body, _ = admin.request("/admin/audit-logs?" + urllib.parse.urlencode(params))
    check(f"bộ lọc không hợp lệ: {label} (422)", status == 422 and "alert-danger" in body)
status, body, _ = admin.request("/admin/audit-logs?" + urllib.parse.urlencode({"q": marker, "page": 1}))
detail = json.loads(html.unescape(re.search(r'data-log="([^"]+)"', body)[1]))
check("chi tiết có đủ trường thực tế, không có mật khẩu/token",
      set(detail) == {"actor", "role", "action", "target", "description", "time", "ip", "result", "success"}
      and detail["ip"] == "10.0.0." and detail["description"].startswith(marker)
      and not re.search(r"password|token|csrf|mat_khau", json.dumps(detail), re.I))
check("nút chi tiết mở modal", 'id="audit-detail"' in body and "Nội dung hoạt động" in body and "Địa chỉ IP" in body)

# ---------------------------------------------------------------- Khôi phục mặc định
status, _, headers = admin.request("/admin/settings/reset", {"_csrf": admin.csrf})
check("khôi phục mặc định", status == 302 and settings_db()["site_name"] == "QUẢN LÝ THỰC TẬP & ĐỒ ÁN"
      and settings_db()["audit_page_size"] == "25" and settings_db()["session_timeout_minutes"] == "120")
check("thông báo khôi phục và ghi nhật ký",
      "Đã khôi phục cấu hình mặc định" in admin.request("/admin/settings")[1]
      and sql("SELECT result FROM audit_logs WHERE action='settings_reset' ORDER BY id DESC LIMIT 1") == "success")
check("có hộp thoại xác nhận khôi phục", 'id="reset-confirm"' in admin.request("/admin/settings")[1])

# ---------------------------------------------------------------- Nhật ký nghiệp vụ bật lại: duyệt đề tài
tbm = login("tbm001", "Tbm@12345")
topic_id = sql(f"INSERT INTO topics (code,name,type,period_id,proposer_id,status) SELECT 'AUD-{KEY}','Đề tài kiểm tra nhật ký','internship',"
               "(SELECT MIN(id) FROM internship_periods WHERE status<>'closed' AND end_date>=CURDATE()),(SELECT id FROM users WHERE username='gv001'),'pending'; SELECT LAST_INSERT_ID()")
status, _, _ = tbm.request("/topics/approve", {"_csrf": tbm.token("/topics/pending"), "id": topic_id})
check("duyệt đề tài ghi nhật ký nghiệp vụ của Trưởng bộ môn",
      sql(f"SELECT CONCAT(actor_name,'|',actor_role,'|',action,'|',result) FROM audit_logs WHERE target_type='topic' AND target_id={topic_id} ORDER BY id DESC LIMIT 1")
      == "tbm001|department_head|approve|success")

print(f"{PASSED} PASS, 0 FAIL")

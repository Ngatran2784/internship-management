"""End-to-end checks of the graduation-project workflow on a disposable DB."""
import concurrent.futures
import http.cookiejar
import json
import os
import re
import subprocess
import urllib.error
import urllib.parse
import urllib.request
import uuid

base = os.environ.get("INTERNSHIP_TEST_URL", "http://127.0.0.1:8141").rstrip("/")
db = os.environ["INTERNSHIP_TEST_DB"]
assert re.fullmatch(r"internship_roles_mcmf_[a-z0-9_]+|internship_roles_mcmf", db)
assert urllib.parse.urlsplit(base).hostname in {"127.0.0.1", "localhost"}
mysql = os.environ.get("INTERNSHIP_TEST_MYSQL", "C:/xampp/mysql/bin/mysql.exe")


def sql(statement):
    return subprocess.check_output([mysql, "-h", "127.0.0.1", "-u", "root", "-BN",
                                    "--default-character-set=utf8mb4", db, "-e", statement], text=True, encoding="utf-8").strip()


def check(label, condition):
    assert condition, "FAIL " + label
    print("PASS " + label, flush=True)


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


class Browser:
    def __init__(self, username, password):
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect())
        self.token = ""
        self.username = username
        self.token = self.csrf(self.call("/login")[1])
        code, _, headers = self.call("/login", {"username": username, "password": password})
        check(f"login {username}", code == 302 and headers["Location"].endswith("/dashboard"))
        self.token = self.csrf(self.call("/profile")[1])

    @staticmethod
    def csrf(html):
        return re.search(r'name="_csrf"\s+value="([^"]+)"', html)[1]

    def call(self, path, data=None):
        encoded = urllib.parse.urlencode({"_csrf": self.token, **data}, doseq=True).encode() if data is not None else None
        req = urllib.request.Request(base + path, data=encoded, headers={"Accept": "application/json"})
        try:
            response = self.opener.open(req, timeout=30)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            return response.status, response.read().decode(), response.headers

    def action(self, action, mode, period, status=302, **fields):
        code, body, _ = self.call("/project-matching", {"mode": mode, "period_id": period, "action": action, **fields})
        assert code == status, f"{self.username} {action}: expected {status}, got {code}: {body[:300]}"
        return code


suffix = uuid.uuid4().hex[:8]
period = int(sql(f"""INSERT INTO internship_periods(code,name,type,start_date,end_date,status)
    VALUES('MCMF-{suffix}','MCMF fixture','graduation_project',CURDATE()-INTERVAL 1 DAY,CURDATE()+INTERVAL 5 DAY,'active');
    SELECT LAST_INSERT_ID();"""))
ids = {user: int(sql(f"SELECT id FROM users WHERE username='{user}'")) for user in
       ["admin", "tbm001", "gv001", "sv001", "dn001", "tbm_gv", "admin_sv"]}
admin = Browser("admin", "Admin@123")
head = Browser("tbm001", "Tbm@12345")
lecturer = Browser("gv001", "Gv@12345")
student = Browser("sv001", "Sv@12345")
enterprise = Browser("dn001", "Dn@12345")
dual = Browser("tbm_gv", "TbmGv@123")
another = Browser("admin_sv", "AdminSv@123")


def topic(label):
    return int(sql(f"""INSERT INTO topics(code,name,description,type,period_id,proposer_id,status,max_students)
    VALUES('MCMF-{suffix}-{label}','Project {label}','Optimization algorithms','graduation_project',{period},{ids['gv001']},'approved',1);
    SELECT LAST_INSERT_ID();"""))


x, y, z = topic("X"), topic("Y"), topic("Z")
path = f"/project-matching?period_id={period}"
code, _, headers = admin.call(path)
check("admin project URL redirects to the read-only assignment hub",
      code == 302 and headers["Location"].endswith(f"/assignments?period_id={period}"))


def html(client, page):
    with client.opener.open(urllib.request.Request(base + page), timeout=30) as response:
        return response.status, response.read().decode()


status, body = html(admin, f"/assignments?period_id={period}&tab=results")
check("admin hub is read-only", status == 200 and "Chế độ chỉ xem" in body and 'value="preview"' not in body
      and "/assignments/reviewer" not in body)
status, body = html(head, f"/assignments?period_id={period}&tab=results")
check("department head hub keeps project actions", status == 200 and 'name="action" value="preview"' in body)
check("enterprise has no project role", enterprise.call(path)[0] == 403)
check("admin cannot run allocation", admin.call("/project-matching", {"action": "preview", "period_id": period})[0] == 403)
check("invalid CSRF denied", head.call("/project-matching", {"action": "preview", "period_id": period, "_csrf": "wrong"})[0] == 403)
head.action("preview", "department_head", "wrong-id", status=422)
# Đợt thực tập (không phải đồ án) phải bị từ chối; chọn đợt theo loại, không giả định ID cố định.
internship_period = int(sql("SELECT id FROM internship_periods WHERE type='internship' ORDER BY id LIMIT 1"))
head.action("preview", "department_head", internship_period, status=422)
unregistered = int(sql(f"INSERT INTO users (username,email,password,full_name,status) SELECT 'mcmf_{suffix}','mcmf_{suffix}@example.test',password,'Unregistered fixture',1 FROM users WHERE id={ids['sv001']}; SELECT LAST_INSERT_ID();"))
sql(f"INSERT INTO user_roles (user_id,role_id) SELECT {unregistered},id FROM roles WHERE name='student'")
# Danh sách đủ điều kiện: Trưởng bộ môn xác nhận các sinh viên hệ thống xét đạt (đợt không đặt quy tắc học vụ).
code, _, _ = head.call("/periods/eligibility", {"period_id": period, "action": "confirm_selected",
                                                 "student_ids[]": [unregistered, ids["sv001"], ids["admin_sv"]]})
check("department head confirms the eligible students", code == 302 and sql(
    f"SELECT COUNT(*) FROM project_eligible_students WHERE period_id={period} AND confirmed_by={ids['tbm001']}") == "3")
check("admin cannot confirm eligibility", admin.call("/periods/eligibility", {"period_id": period, "action": "confirm_all"})[0] == 403)
check("eligibility shortcut keeps the selected project period",
      f'/periods/eligibility?period_id={period}' in html(head, f'/assignments?period_id={period}&tab=wishes')[1])
head.action("eligible", "department_head", period, status=422, student_id=ids["sv001"])
lecturer.action("quota_request", "lecturer", period, slots=2)
check("request is not an official quota", sql(f"SELECT COUNT(*) FROM project_supervisor_quotas WHERE period_id={period}") == "0")
head.action("quota", "department_head", period, lecturer_id=ids["gv001"], slots=2)
for t in (x, y, z):
    head.action("supervisor", "department_head", period, lecturer_id=ids["gv001"], topic_id=t)
lecturer.action("profile", "lecturer", period, fields="thuật toán")
lecturer.action("topic", "lecturer", period, topic_id=x, fields="thuật toán", skills="php", requirements="php")
dual.action("topic", "lecturer", period, status=422, topic_id=x, fields="khác")
student.action("profile", "student", period, fields="thuật toán", skills="php", preferred_lecturer=ids["gv001"])
another.action("profile", "student", period, fields="thuật toán", skills="php")
code, html, _ = student.call(path)
check("recommendation renders in actual HTML", code == 200 and "Thêm nguyện vọng" in html and "Giảng viên mong muốn" in html)
student.action("choices", "student", period, status=422, wish_1=x, wish_2=x)
student.action("choices", "student", period, status=422, wish_1=x, **{"fallbacks[]": [z]})
student.action("choices", "student", period, wish_1=x, consent=1, **{"fallbacks[]": [z]})
another.action("choices", "student", period, wish_1=x, wish_2=y)
stamp = sql(f"SELECT created_at FROM topic_wishes WHERE period_id={period} AND student_id={ids['admin_sv']} AND topic_id={x}")
another.action("choices", "student", period, wish_1=y, wish_2=x)
check("reordering keeps the original timestamp", stamp == sql(
    f"SELECT created_at FROM topic_wishes WHERE period_id={period} AND student_id={ids['admin_sv']} AND topic_id={x}"))
another.action("choices", "student", period, wish_1=x, wish_2=y)
head.action("preview", "department_head", period)


def run():
    return sql(f"SELECT id FROM project_matching_runs WHERE period_id={period} ORDER BY id DESC LIMIT 1")


def result():
    return json.loads(sql(f"SELECT result FROM project_matching_runs WHERE id={run()}"))


# Chưa đánh giá ≠ từ chối: nguyện vọng chưa được GVHD xét vẫn là cạnh hợp lệ (trung lập), chỉ "rejected" mới loại cạnh.
first = result()["rows"]
check("unreviewed registrations stay valid neutral edges",
      str(ids["sv001"]) in first and str(ids["admin_sv"]) in first
      and all(row["topic_id"] in (x, y) for row in first.values()))
check("eligible unregistered student remains in results", str(unregistered) in result()["missing"])
# Xếp thủ công chỉ vào lựa chọn hợp lệ của sinh viên: Y không nằm trong nguyện vọng/dự phòng của sv001.
head.action("manual", "department_head", period, status=422, student_id=ids["sv001"], topic_id=y)
stale = run()
lecturer.action("review", "lecturer", period, topic_id=x, student_id=ids["sv001"], decision="accepted", rank=2)
lecturer.action("review", "lecturer", period, topic_id=x, student_id=ids["admin_sv"], decision="accepted", rank=1)
lecturer.action("review", "lecturer", period, topic_id=z, student_id=ids["sv001"], decision="rejected", reason="Thiếu thời gian")
head.action("review", "department_head", period, topic_id=y, student_id=ids["admin_sv"], decision="confirmed", reason="Đã thẩm định")
head.action("approve", "department_head", period, status=422, run_id=stale)
head.action("preview", "department_head", period)
rows = result()["rows"]
check("global matching yields X and Y despite the supervisor's first preference",
      rows[str(ids["sv001"])]["topic_id"] == x and rows[str(ids["admin_sv"])]["topic_id"] == y)
head.action("approve", "department_head", period, run_id=run())
check("students cannot see drafts in official result", "Nguyện vọng 1 đã xác nhận." not in student.call(f"/assignments/my-result?period_id={period}")[1])
head.action("manual", "department_head", period, student_id=ids["sv001"], topic_id=x)
check("manual placement uses a validated wish", sql(f"SELECT assignment_method FROM topic_assignments WHERE period_id={period} AND student_id={ids['sv001']}") == "manual")
head.action("lock", "department_head", period, student_id=ids["sv001"])
head.action("publish", "department_head", period, status=422, run_id=run())
head.action("preview", "department_head", period)
check("locked result excluded from new flow but capacity reserved", str(ids["sv001"]) not in result()["rows"])
head.action("approve", "department_head", period, run_id=run())
run_id = run()
with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
    outcomes = list(pool.map(lambda client: client.call("/project-matching",
                {"mode":"department_head","period_id":period,"action":"publish","run_id":run_id})[0], [head, dual]))
check("two publication requests produce one success", sorted(outcomes) == [302, 422])
check("exactly two results published once", sql(
    f"SELECT COUNT(*) FROM topic_assignments WHERE period_id={period} AND status='published'") == "2")
check("student sees published result", "Nguyện vọng 1 đã xác nhận." in student.call(f"/assignments/my-result?period_id={period}")[1])
check("legacy HTTP routes cannot bypass project workflow", head.call("/assignments/publish", {"period_id":period})[0] == 409)

# An eligible student without valid wishes needs an explicit, recorded exception.
head.action("quota", "department_head", period, lecturer_id=ids["gv001"], slots=3)
head.action("exception", "department_head", period, status=422, student_id=unregistered,
            topic_id=z, lecturer_id=ids["gv001"], reason="ngắn")
head.action("exception", "department_head", period, status=422, student_id=unregistered,
            topic_id=z, lecturer_id=ids["dn001"], reason="Bổ sung theo quyết định của bộ môn")
head.action("exception", "department_head", period, student_id=unregistered,
            topic_id=z, lecturer_id=ids["gv001"], reason="Bổ sung theo quyết định của bộ môn")
check("exception records reason, actor and lock without inventing wishes", sql(f"""
    SELECT COUNT(*) FROM assignment_exceptions e
    JOIN topic_assignments a ON a.id=e.assignment_id
    JOIN project_assignment_locks l ON l.assignment_id=a.id
    WHERE a.period_id={period} AND a.student_id={unregistered} AND a.status='draft'
      AND e.created_by={ids['tbm001']} AND LENGTH(e.reason)>10
      AND NOT EXISTS (SELECT 1 FROM topic_wishes w WHERE w.period_id=a.period_id AND w.student_id=a.student_id)
""") == "1")
head.action("preview", "department_head", period)
head.action("approve", "department_head", period, run_id=run())
head.action("publish", "department_head", period, run_id=run())
check("exception can be published without changing the two existing results", sql(
    f"SELECT COUNT(*) FROM topic_assignments WHERE period_id={period} AND status='published'") == "3")

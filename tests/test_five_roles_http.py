"""HTTP smoke test on a dedicated XAMPP database seeded with tests/seed_dev.php."""

import datetime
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
URL = os.environ.get("INTERNSHIP_TEST_URL", "http://127.0.0.1:8125")
if not re.fullmatch(r"internship_roles_[a-z0-9_]+", DB) or urllib.parse.urlsplit(URL).hostname not in {"127.0.0.1", "localhost"}:
    raise SystemExit("Use an isolated test database and a loopback test server.")

MYSQL = os.environ.get("INTERNSHIP_TEST_MYSQL", "C:/xampp/mysql/bin/mysql.exe")
suffix = uuid.uuid4().hex[:8]


def sql(query):
    return subprocess.check_output(
        [MYSQL, "-h", "127.0.0.1", "-u", "root", "-N", "-B", "--default-character-set=utf8mb4", DB, "-e", query],
        encoding="utf-8",
    ).strip()


def check(description, condition):
    assert condition, f"FAIL {description}"
    print(f"PASS {description}", flush=True)


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


class Account:
    def __init__(self, username, password):
        self.client = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect()
        )
        self.csrf = self.token(self.request("/login")[1])
        status, _, headers = self.request("/login", {"username": username, "password": password})
        check(f"login {username}", status == 302 and headers.get("Location", "").endswith("/dashboard"))
        self.csrf = self.token(self.request("/profile")[1])

    @staticmethod
    def token(body):
        return re.search(r'name="_csrf"\s+value="([^"]+)"', body)[1]

    def request(self, path, fields=None, json_response=False, upload=False, csrf=True):
        headers = {"Accept": "application/json"} if json_response else {}
        data = None
        if fields is not None:
            if csrf:
                fields = {"_csrf": self.csrf, **fields}
            else:
                headers["Origin"] = "{0.scheme}://{0.netloc}".format(urllib.parse.urlsplit(URL))
            if upload:
                boundary = "internship-test"
                chunks = [f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{val}\r\n'
                          for key, val in fields.items()]
                chunks.append(f'--{boundary}\r\nContent-Disposition: form-data; name="report_file"; filename="test.pdf"\r\n'
                              f'Content-Type: application/pdf\r\n\r\n%PDF-1.4\r\n%%EOF\r\n--{boundary}--\r\n')
                data = "".join(chunks).encode()
                headers["Content-Type"] = f"multipart/form-data; boundary={boundary}"
            else:
                data = urllib.parse.urlencode(fields, doseq=True).encode()
        try:
            response = self.client.open(urllib.request.Request(URL + path, data=data, headers=headers), timeout=10)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            return response.status, response.read().decode("utf-8", "replace"), response.headers

    def expect(self, description, path, status=200, fields=None, text=None, forbidden_text=None, **kwargs):
        actual, body, _ = self.request(path, fields, **kwargs)
        check(f"{description} HTTP {status} (actual {actual})", actual == status and (text is None or text in body)
              and (forbidden_text is None or forbidden_text not in body))
        return body


admin = Account("admin", "Admin@123")
head = Account("tbm001", "Tbm@12345")
lecturer = Account("gv001", "Gv@12345")
student = Account("sv001", "Sv@12345")
enterprise = Account("dn001", "Dn@12345")
dual = Account("tbm_gv", "TbmGv@123")
admin_student = Account("admin_sv", "AdminSv@123")
admin_student.expect("admin and student capability union", "/users")
admin_student.expect("admin and student can register wishes", "/wishes")
admin.expect("result management", "/rubrics/results")
head.expect("department head result management", "/rubrics/results")
lecturer.expect("lecturer cannot lock or publish results", "/rubrics/results", 403)
student.expect("student cannot access result management", "/rubrics/results", 403)
student.expect("student evaluation result page", "/rubrics/student-result")
lecturer.expect("lecturer cannot view student-only result page", "/rubrics/student-result", 403)
admin.expect("S7 enterprise management", "/enterprises")
head.expect("department head enterprise management", "/enterprises")
enterprise.expect("enterprise cannot manage enterprise records", "/enterprises", 403)
student.expect("student cannot manage enterprise records", "/enterprises", 403)
admin.expect("S7 internship positions", "/positions")
enterprise.expect("representative internship positions", "/positions")
student.expect("student cannot manage positions", "/positions", 403)
admin.expect("S7 student placements", "/placements")
enterprise.expect("representative student placements", "/placements")
student.expect("student cannot manage placements", "/placements", 403)
head.expect("result lock requires CSRF", "/rubrics/results/lock", 403, {"assignment_id": 1}, csrf=False)
head.expect("result publication requires CSRF", "/rubrics/results/publish", 403, {"assignment_id": 1}, csrf=False)
# Nghiệp vụ mới: khóa/công bố điểm là việc của Trưởng bộ môn; Quản trị viên chỉ xem kết quả.
admin.expect("admin cannot lock results", "/rubrics/results/lock", 403, {"assignment_id": 1})
admin.expect("admin cannot publish results", "/rubrics/results/publish", 403, {"assignment_id": 1})
admin.expect("admin views rubric sets read-only", "/rubrics", forbidden_text='value="activate"')
admin.expect("admin cannot manage rubric sets", "/rubrics/manage", 403, {"action": "create", "period_id": 1})
lecturer.expect("lecturer cannot open rubric manager", "/rubrics", 403)
enterprise.expect("enterprise cannot grade supervisor form", "/rubrics/supervisor?assignment_id=1", 403)
lecturer.expect("lecturer cannot open enterprise evaluation form", "/rubrics/enterprise?assignment_id=1", 403)
admin.expect("enterprise updates require CSRF", "/enterprises/status", 403, {"id": 1, "status": "inactive"}, csrf=False)
enterprise.expect("placement updates require CSRF", "/placements/end", 403,
                  {"placement_id": 1, "status": "withdrawn"}, csrf=False)
head.expect("head direct account management denied", "/users", 403)
head.expect("GET assignment mutation denied", "/assignments/manual", 404)
head.expect("POST with origin but no CSRF denied", "/assignments/manual", 403, {}, csrf=False, json_response=True)
for who, link in [(admin, "/periods"), (head, "/topics/pending"), (lecturer, "/assignments/my-students"),
                  (student, "/wishes"), (enterprise, "/assignments/enterprise-students"), (dual, "/topics/create")]:
    who.expect(f"dashboard sidebar {link}", "/dashboard", text=f'href="{urllib.parse.urlsplit(URL).path}{link}"')
dual.expect("dual-role review menu", "/dashboard", text=f'href="{urllib.parse.urlsplit(URL).path}/topics/pending"')
admin.expect("admin period management", "/periods/create")
# Quyết định nghiệp vụ: Quản trị viên xem phân công ở chế độ chỉ đọc; mọi thao tác thay đổi vẫn chỉ dành cho TBM.
admin.expect("admin views assignments read-only", "/assignments", text="Chế độ chỉ xem")
admin.expect("admin cannot run assignment matching", "/assignments/auto-match", 403, {"period_id": 1})
admin.expect("admin cannot cancel assignments", "/assignments/cancel", 403, {"assignment_id": 1, "period_id": 1})
admin.expect("admin direct approval denied", "/topics/pending", 403)
student.expect("student direct approval denied", "/topics/pending", 403)
student.expect("student proposal denied", "/topics/create", 403)

head_id, lecturer_id, student_id, dual_id = [int(sql(f"SELECT id FROM users WHERE username='{name}'"))
                                            for name in ["tbm001", "gv001", "sv001", "tbm_gv"]]
period_id = int(sql(
    f"INSERT INTO internship_periods(code,name,type,start_date,end_date,status) VALUES "
    f"('HTTP-{suffix}','Dot thu HTTP','internship',CURDATE()-INTERVAL 2 DAY,CURDATE()+INTERVAL 10 DAY,'active');"
    "SELECT LAST_INSERT_ID()"
))
outside = int(sql("SELECT id FROM internship_periods WHERE type='graduation_project' LIMIT 1"))
head.expect("scoped assignment list", f"/assignments?period_id={period_id}")
dual.expect("dual-role scoped assignment list", f"/assignments?period_id={period_id}")

kind = {"type": "internship", "period_id": period_id, "max_students": 2, "description": "Đề tài thực tập kiểm thử HTTP."}
# Doanh nghiệp không còn đề xuất/tạo/sửa/gửi duyệt đề tài: chặn cả GET (URL trực tiếp) và POST.
enterprise.expect("enterprise topic list denied", "/topics", 403)
enterprise.expect("enterprise create form denied", "/topics/create", 403)
enterprise.expect("enterprise direct POST create denied", "/topics/create", 403,
                  {"code": f"HTTP-DN-{suffix}", "name": "Đề tài doanh nghiệp bị chặn", **kind}, json_response=True)
check("enterprise POST created no topic", sql(f"SELECT COUNT(*) FROM topics WHERE code='HTTP-DN-{suffix}'") == "0")
topic_id = json.loads(lecturer.expect("lecturer creates internship proposal", "/topics/create", 201,
                 {"code": f"HTTP-TT-{suffix}", "name": "Đề tài thực tập kiểm thử", **kind}, json_response=True))["id"]
enterprise.expect("enterprise cannot submit a topic", "/topics/submit", 403, {"id": topic_id}, json_response=True)
enterprise.expect("enterprise cannot edit a topic", f"/topics/edit?id={topic_id}", 403)
enterprise.expect("enterprise cannot view topic detail", f"/topics/detail?id={topic_id}", 403)
lecturer.expect("submit proposal", "/topics/submit", 200, {"id": topic_id}, json_response=True)
head.expect("pending queue", f"/topics/pending?period_id={period_id}", text="Đề tài thực tập kiểm thử")
head.expect("rejection without reason", "/topics/reject", 422, {"id": topic_id}, json_response=True)
head.expect("reject with reason", "/topics/reject", 200, {"id": topic_id, "comments": "Bổ sung kế hoạch."}, json_response=True)
lecturer.expect("proposer sees rejection", f"/topics/detail?id={topic_id}", text="Bổ sung kế hoạch.")
lecturer.expect("resubmit", "/topics/submit", 200, {"id": topic_id}, json_response=True)
head.expect("approve", "/topics/approve", 200, {"id": topic_id}, json_response=True)
student.expect("approved catalog", "/topics", text="Đề tài thực tập kiểm thử")
# Danh sách đủ điều kiện do Trưởng bộ môn xác nhận (xét tự động hoặc ngoại lệ có lý do); Quản trị viên chỉ xem.
admin.expect("admin views eligibility (read-only)", f"/periods/eligibility?period_id={period_id}")
admin.expect("admin cannot confirm eligibility", "/periods/eligibility", 403,
             {"period_id": period_id, "action": "confirm_all"})
student.expect("student cannot confirm eligibility", "/periods/eligibility", 403,
               {"period_id": period_id, "action": "exception", "student_id": student_id, "reason": "Tự thêm mình vào danh sách"})
head.expect("head confirms exception with reason", "/periods/eligibility", 302,
            {"period_id": period_id, "action": "exception", "student_id": student_id, "reason": "Kiểm thử HTTP: Bộ môn chấp thuận ngoại lệ."})
check("exception enrolment stored with reason", sql(
    f"SELECT exception_reason IS NOT NULL FROM project_eligible_students WHERE period_id={period_id} AND student_id={student_id}") == "1")
student.expect("save wish", "/wishes/save", 302, {"period_id": period_id, "topic_id_1": topic_id}, json_response=True)
check("wish persisted", sql(f"SELECT COUNT(*) FROM topic_wishes WHERE student_id={student_id} AND period_id={period_id}") == "1")
head.expect("matching preview", f"/assignments/preview?period_id={period_id}", json_response=True)
# Supply a qualified lecturer proposer for the automatic matching path.
auto_topic = json.loads(lecturer.expect("lecturer creates own proposal", "/topics/create", 201,
                 {"code": f"HTTP-GV-{suffix}", "name": "Đề tài giảng viên kiểm thử", **kind}, json_response=True))["id"]
lecturer.expect("lecturer submits proposal", "/topics/submit", 200, {"id": auto_topic}, json_response=True)
head.expect("approve lecturer proposal", "/topics/approve", 200, {"id": auto_topic}, json_response=True)
student.expect("edit wish", "/wishes/save", 302, {"period_id": period_id, "topic_id_1": auto_topic, "topic_id_2": topic_id})
head.expect("automatic allocation", "/assignments/auto-match", 302, {"period_id": period_id})
check("automatic allocation persisted", sql(f"SELECT assignment_method FROM topic_assignments WHERE period_id={period_id} AND student_id={student_id}") == "auto")

head.expect("manual assignment", "/assignments/manual", 302,
            {"period_id": period_id, "topic_id": topic_id, "student_id": student_id, "lecturer_id": lecturer_id})
assignment_id = int(sql(f"SELECT id FROM topic_assignments WHERE period_id={period_id} AND student_id={student_id}"))
head.expect("reject reviewer with invalid CSRF", "/assignments/reviewer", 403,
            {"assignment_id": assignment_id, "reviewer_id": dual_id, "period_id": period_id, "_csrf": "invalid"})
head.expect("reject reviewer for wrong period", "/assignments/reviewer", 302,
            {"assignment_id": assignment_id, "reviewer_id": dual_id, "period_id": outside})
head.expect("reject supervisor as reviewer", "/assignments/reviewer", 302,
            {"assignment_id": assignment_id, "reviewer_id": lecturer_id, "period_id": period_id})
head.expect("reject reviewer without lecturer role", "/assignments/reviewer", 302,
            {"assignment_id": assignment_id, "reviewer_id": student_id, "period_id": period_id})
check("invalid reviewer requests do not mutate data", sql(f"SELECT COUNT(*) FROM assignment_reviewers WHERE assignment_id={assignment_id}") == "0")
head.expect("wrong-period cancellation denied", "/assignments/cancel", 422,
            {"assignment_id": assignment_id, "period_id": outside}, json_response=True)
admin_student.expect("other student cannot see draft result", f"/assignments/my-result?period_id={period_id}", text="chưa")
# Điều kiện giao GVPB là "Công bố phân công đề tài": bản nháp bị từ chối kể cả khi gọi thẳng endpoint.
head.expect("draft assignment rejects reviewer", "/assignments/reviewer", 302,
            {"assignment_id": assignment_id, "reviewer_id": dual_id, "period_id": period_id})
check("draft reviewer request does not mutate data", sql(f"SELECT COUNT(*) FROM assignment_reviewers WHERE assignment_id={assignment_id}") == "0")
head.expect("draft hub explains publication first", f"/assignments?period_id={period_id}&tab=results",
            text="Công bố phân công đề tài trước khi giao phản biện")
head.expect("edit draft to another topic", "/assignments/manual", 302,
            {"period_id": period_id, "topic_id": auto_topic, "student_id": student_id, "lecturer_id": lecturer_id})
check("manual reassignment keeps one student row", sql(f"SELECT COUNT(*) FROM topic_assignments WHERE period_id={period_id} AND student_id={student_id}") == "1")
head.expect("restore draft topic", "/assignments/manual", 302,
            {"period_id": period_id, "topic_id": topic_id, "student_id": student_id, "lecturer_id": lecturer_id})

head.expect("publish", "/assignments/publish", 302, {"period_id": period_id})
# Publication locks both wish write routes and is the precondition for appointing a reviewer.
before_wishes = sql(f"SELECT CONCAT(id, ':', topic_id, ':', priority) FROM topic_wishes WHERE period_id={period_id} AND student_id={student_id}")
student.expect("published wishes cannot be replaced", "/wishes/save", 302,
               {"period_id": period_id, "topic_id_1": auto_topic})
student.expect("published wishes cannot be deleted", "/wishes/delete", 302, {"period_id": period_id})
check("publication preserves wishes", before_wishes == sql(
    f"SELECT CONCAT(id, ':', topic_id, ':', priority) FROM topic_wishes WHERE period_id={period_id} AND student_id={student_id}"))
check("publication does not create a reviewer", sql(f"SELECT COUNT(*) FROM assignment_reviewers WHERE assignment_id={assignment_id}") == "0")
head.expect("appoint first reviewer after publication", "/assignments/reviewer", 302,
            {"assignment_id": assignment_id, "reviewer_id": dual_id, "period_id": period_id})
check("published reviewer persisted", sql(f"SELECT lecturer_id FROM assignment_reviewers WHERE assignment_id={assignment_id}") == str(dual_id))
replacement = int(sql(f"INSERT INTO users(username,email,password,full_name,status) "
    f"SELECT 'reviewer_{suffix}','reviewer_{suffix}@example.test',password,'Replacement reviewer',1 FROM users WHERE id={lecturer_id}; SELECT LAST_INSERT_ID()"))
sql(f"INSERT INTO user_roles(user_id,role_id) SELECT {replacement},id FROM roles WHERE name='lecturer'")
rubric = int(sql(f"INSERT INTO rubrics(period_id,form_type,name,status) VALUES({period_id},'reviewer','HTTP reviewer rubric','active'); SELECT LAST_INSERT_ID()"))
sql(f"INSERT INTO rubric_evaluations(assignment_id,rubric_id,form_type,evaluator_id) VALUES({assignment_id},{rubric},'reviewer',{dual_id})")
for form_status in ["draft", "submitted", "locked", "published"]:
    sql(f"UPDATE rubric_evaluations SET status='{form_status}' WHERE assignment_id={assignment_id} AND form_type='reviewer'")
    head.expect(f"reviewer cannot change with {form_status} form", "/assignments/reviewer", 302,
                {"assignment_id": assignment_id, "reviewer_id": replacement, "period_id": period_id})
    check(f"{form_status} form retains its reviewer", sql(
        f"SELECT lecturer_id FROM assignment_reviewers WHERE assignment_id={assignment_id}") == str(dual_id))
# A department head who also proposes topics must use another head's review.
own_topic = json.loads(dual.expect("head lecturer proposes topic", "/topics/create", 201,
    {"code": f"HTTP-SELF-{suffix}", "name": "Đề tài kiểm tra tự duyệt", **kind}, json_response=True))["id"]
dual.expect("head lecturer submits own topic", "/topics/submit", 200, {"id": own_topic}, json_response=True)
dual.expect("head cannot approve own topic", "/topics/approve", 422, {"id": own_topic}, json_response=True)
dual.expect("head cannot reject own topic", "/topics/reject", 422,
            {"id": own_topic, "comments": "Tự từ chối đề tài."}, json_response=True)
check("self review leaves pending topic and no review history", sql(
    f"SELECT CONCAT(status, ':', (SELECT COUNT(*) FROM topic_approvals WHERE topic_id={own_topic})) FROM topics WHERE id={own_topic}") == "pending:0")
student.expect("reviewer visible after publication", f"/assignments/my-result?period_id={period_id}", text="Giảng viên phản biện")
dual.expect("reviewer sees assigned student", f"/assignments/my-students?period_id={period_id}", text="Phản biện")
# Quyền doanh nghiệp đi theo vị trí thực tập – tiếp nhận sinh viên (không theo người đề xuất đề tài).
enterprise_user = int(sql("SELECT id FROM users WHERE username='dn001'"))
enterprise_id = sql(f"SELECT enterprise_id FROM enterprise_representatives WHERE user_id={enterprise_user} AND status='active' LIMIT 1")
if not enterprise_id:
    enterprise_id = sql(f"INSERT INTO enterprises(code,name) VALUES('HTTP-ENT-{suffix}','Doanh nghiệp kiểm thử HTTP'); SELECT LAST_INSERT_ID()")
    sql(f"INSERT INTO enterprise_representatives(enterprise_id,user_id) VALUES({enterprise_id},{enterprise_user})")
enterprise.expect("enterprise without placement does not see student", f"/assignments/enterprise-students?period_id={period_id}",
                  forbidden_text="sv001")
position = int(sql(f"INSERT INTO internship_positions(enterprise_id,period_id,topic_id,code,title,capacity,status) "
                   f"VALUES({enterprise_id},{period_id},{topic_id},'HTTP-POS-{suffix}','Vị trí kiểm thử',2,'open'); SELECT LAST_INSERT_ID()"))
sql(f"INSERT INTO position_placements(position_id,assignment_id,status,started_at,created_by) VALUES({position},{assignment_id},'active',NOW(),{enterprise_user})")
enterprise.expect("enterprise sees placed student", f"/assignments/enterprise-students?period_id={period_id}", text="sv001")

roles = dict(line.split("\t") for line in sql("SELECT name,id FROM roles").splitlines())
name = f"http_{suffix}"
password = "Test@12345"
admin.expect("create account", "/users/create", 302, {
    "username": name, "email": f"{name}@example.test", "full_name": "Tài khoản HTTP", "password": password,
    "password_confirm": password, "status": 1, "role_ids[]": [roles["enterprise"]],
})
new_account = Account(name, password)
new_id = int(sql(f"SELECT id FROM users WHERE username='{name}'"))
new_account.expect("other enterprise topic denied", f"/topics/detail?id={topic_id}", 403)
admin.expect("edit user and grant multiple roles", "/users/update", 302, {
    "id": new_id, "email": f"{name}@example.test", "full_name": "Đã cập nhật", "status": 1, "_roles_submitted": 1,
    "role_ids[]": [roles["enterprise"], roles["lecturer"]],
})
new_account.expect("role grant applies to active session", "/assignments/my-students")
admin.expect("revoke lecturer role", "/users/roles", 302, {"user_id": new_id, "role_ids[]": [roles["enterprise"]]})
new_account.expect("revocation applies to active session", "/assignments/my-students", 403)
admin.expect("lock account", "/users/status", 302, {"id": new_id, "status": 0})
new_account.expect("existing session invalidated", "/dashboard", 302)
admin.expect("unlock account", "/users/status", 302, {"id": new_id, "status": 1})
new_account = Account(name, password)
today = datetime.date.fromisoformat(sql("SELECT CURDATE()"))
admin.expect("create milestone", "/milestones/create", 302, {
    "period_id": period_id, "title": "Mốc báo cáo HTTP", "start_date": today,
    "due_date": f"{today + datetime.timedelta(days=5)}T23:59", "status": "active", "order_index": 1,
})
milestone = int(sql(f"SELECT id FROM milestones WHERE period_id={period_id} LIMIT 1"))
student.expect("submit activity log", "/internship-logs/store", 302, {
    "period_id": period_id, "week_number": 1, "log_date": today,
    "work_done": "Đã hoàn thành công việc kiểm thử.", "save_mode": "submit",
})
log_id = int(sql(f"SELECT id FROM internship_logs WHERE period_id={period_id} AND student_id={student_id} LIMIT 1"))
new_account.expect("other enterprise direct log denied", f"/internship-logs/detail?id={log_id}", 403)
enterprise.expect("own enterprise confirms log", "/internship-logs/confirm", 302,
                  {"id": log_id, "supervisor_comment": "Đã xác nhận."})
check("log confirmed", sql(f"SELECT status FROM internship_logs WHERE id={log_id}") == "confirmed")
student.expect("submit report file", "/internship-reports/submit", 302,
               {"milestone_id": milestone, "title": "Báo cáo kiểm thử"}, upload=True)
report_id = int(sql(f"SELECT id FROM internship_reports WHERE milestone_id={milestone}"))
submission_id = int(sql(f"SELECT id FROM report_submissions WHERE report_id={report_id}"))
raw_file = sql(f"SELECT file_path FROM report_submissions WHERE id={submission_id}")
new_account.expect("other enterprise report denied", f"/internship-reports/detail?id={report_id}", 403)
new_account.expect("other enterprise download denied", f"/internship-reports/download?submission_id={submission_id}", 403)
student.expect("raw upload URL denied even to owner", "/" + raw_file, 403)
head.expect("head progress", f"/assignments/progress?period_id={period_id}&student_id={student_id}", text="Mốc báo cáo HTTP")
dual.expect("reviewer progress", f"/assignments/progress?period_id={period_id}&student_id={student_id}", text="Mốc báo cáo HTTP")
new_account.expect("unassigned enterprise cannot view progress", f"/assignments/progress?period_id={period_id}&student_id={student_id}", 403)
lecturer.expect("assigned supervisor can download", f"/internship-reports/download?submission_id={submission_id}", text="%PDF")
lecturer.expect("supervisor reviews report", "/report-reviews/store", 302, {
    "report_id": report_id, "submission_id": submission_id, "decision": "approved", "comments": "Báo cáo đạt yêu cầu.", "score": "8.5",
})
student.expect("student views assessment", f"/internship-reports/detail?id={report_id}", text="Báo cáo đạt yêu cầu.")
# admin_sv có vai trò Quản trị viên nên được xem nhật ký/báo cáo ở chế độ chỉ đọc, nhưng không được sửa.
admin_student.expect("admin role reads log by ID (read-only)", f"/internship-logs/detail?id={log_id}")
admin_student.expect("other student cannot edit log by ID", f"/internship-logs/edit?id={log_id}", 403)
admin_student.expect("admin role downloads report (read-only)", f"/internship-reports/download?submission_id={submission_id}", text="%PDF")
admin_student.expect("admin role cannot review report", "/report-reviews/store", 403, {
    "report_id": report_id, "submission_id": submission_id, "decision": "approved", "comments": "x", "score": "9"})
new_account.expect("other enterprise still cannot view log", f"/internship-logs/detail?id={log_id}", 403)
head.expect("unpublish keeps submitted history", "/assignments/unpublish", 302, {"period_id": period_id})
check("published assignment with history remains visible", sql(f"SELECT status FROM topic_assignments WHERE id={assignment_id}") == "published")
head.expect("cannot transfer progress to another topic", "/assignments/manual", 422,
            {"period_id": period_id, "topic_id": auto_topic, "student_id": student_id, "lecturer_id": lecturer_id}, json_response=True)
head.expect("cannot cancel assignment with logs and reports", "/assignments/cancel", 422,
            {"assignment_id": assignment_id, "period_id": period_id}, json_response=True)
check("refused cancellation keeps assignment published", sql(f"SELECT status FROM topic_assignments WHERE id={assignment_id}") == "published")
check("academic records retained", sql(f"SELECT COUNT(*) FROM internship_reports WHERE assignment_id={assignment_id}") == "1")
head.expect("automatic matching refused while published results exist", "/assignments/auto-match", 409,
            {"period_id": period_id}, json_response=True)
check("automatic matching leaves published assignment unchanged", sql(f"SELECT status FROM topic_assignments WHERE id={assignment_id}") == "published")

enterprise.expect("enterprise keeps report access while assignment is active", f"/internship-reports/detail?id={report_id}", 200)
admin.expect("unknown route", "/missing-http-test", 404)

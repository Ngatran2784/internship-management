"""Mục "Báo cáo" gộp của giảng viên (tab Tất cả / Cần nhận xét / Đã nhận xét) qua HTTP, chỉ trên CSDL cách ly.

Kiểm tra: sidebar chỉ còn "Báo cáo"; URL cũ /report-reviews chuyển về tab mới (giữ đợt); "Cần nhận xét" chỉ là
phiên bản mới nhất mà CHÍNH GVHD chưa nhận xét; nộp bản mới → quay lại "Cần nhận xét", giữ lịch sử bản cũ;
GVPB và GV khác không có quyền nhận xét (gộp giao diện không mở rộng quyền); thẻ dashboard mở đúng tab.

Chạy: INTERNSHIP_TEST_DB=internship_roles_xxx INTERNSHIP_TEST_URL=http://127.0.0.1:8127/... python tests/test_lecturer_reports_http.py
"""
import datetime
import pathlib
import re

HERE = pathlib.Path(__file__).resolve().parent
source = (HERE / "test_five_roles_http.py").read_text(encoding="utf-8")
helpers = {}
exec(compile(source.split("admin = Account")[0], "test_five_roles_http_helpers", "exec"), helpers)
sql, check, Account, suffix = helpers["sql"], helpers["check"], helpers["Account"], helpers["suffix"]
passwords = dict(re.findall(r'Account\("(\w+)", "([^"]+)"\)', source))


def new_user(name, copy_from, role):
    uid = int(sql(f"INSERT INTO users(username,email,password,full_name,status) SELECT '{name}','{name}@example.test',password,"
                  f"'Test {name}',1 FROM users WHERE username='{copy_from}'; SELECT LAST_INSERT_ID()"))
    sql(f"INSERT INTO user_roles(user_id,role_id) SELECT {uid},id FROM roles WHERE name='{role}'")
    return uid


# ------------------------------------------------------------------ Dữ liệu riêng: GVHD, GVPB, GV khác, sinh viên, đợt
sup_name, rev_name, oth_name, st_name = f"hd_{suffix}", f"pb_{suffix}", f"gk_{suffix}", f"sb_{suffix}"
sup_id = new_user(sup_name, "gv001", "lecturer")
rev_id = new_user(rev_name, "gv001", "lecturer")
oth_id = new_user(oth_name, "gv001", "lecturer")
st_id = new_user(st_name, "sv001", "student")
head_id = int(sql("SELECT id FROM users WHERE username='tbm001'"))
period = int(sql(f"INSERT INTO internship_periods(code,name,type,start_date,end_date,status) VALUES('BC-{suffix}','Report test period {suffix}',"
                 f"'internship',CURRENT_DATE,DATE_ADD(CURRENT_DATE,INTERVAL 60 DAY),'active'); SELECT LAST_INSERT_ID()"))
topic = int(sql(f"INSERT INTO topics(code,name,type,period_id,proposer_id,status,max_students) VALUES('BC-{suffix}','Report test topic',"
                f"'internship',{period},{sup_id},'approved',2); SELECT LAST_INSERT_ID()"))
assignment = int(sql(f"INSERT INTO topic_assignments(period_id,student_id,topic_id,lecturer_id,status,assignment_method) "
                     f"VALUES({period},{st_id},{topic},{sup_id},'published','manual'); SELECT LAST_INSERT_ID()"))
sql(f"INSERT INTO assignment_reviewers(assignment_id,lecturer_id) VALUES({assignment},{rev_id})")
today = datetime.date.fromisoformat(sql("SELECT CURDATE()"))
milestone = int(sql(f"INSERT INTO milestones(period_id,title,start_date,due_date,order_index,status,created_by) VALUES({period},"
                    f"'Report milestone {suffix}','{today}','{today + datetime.timedelta(days=5)} 23:59:00',1,'active',{head_id}); SELECT LAST_INSERT_ID()"))

sup = Account(sup_name, passwords["gv001"])
rev = Account(rev_name, passwords["gv001"])
oth = Account(oth_name, passwords["gv001"])
student = Account(st_name, passwords["sv001"])


def tabs(account, extra=""):
    status, body, _ = account.request(f"/internship-reports?period_id={period}{extra}")
    assert status == 200, status
    counts = dict(re.findall(r'href="[^"]*internship-reports(?:\?[^"]*?tab=(\w+))?[^"]*"[^>]*>\s*[^<]+<span class="ui-tab-count[^"]*">(\d+)</span>', body))
    return {("all" if k == "" else k): int(v) for k, v in counts.items()}, body


def listed(account, tab):
    body = account.request(f"/internship-reports?period_id={period}&tab={tab}")[1]
    return f"detail?id={report}" in body


# ------------------------------------------------------------------ 1. Menu và URL cũ
status, body, _ = sup.request("/dashboard")
check("sidebar giảng viên không còn mục riêng Báo cáo cần nhận xét",
      "/report-reviews" not in body and "/internship-reports" in body)
status, _, headers = sup.request(f"/report-reviews?period_id={period}")
check("URL cũ chuyển về tab Cần nhận xét, giữ đợt",
      status == 302 and headers.get("Location", "").endswith(f"/internship-reports?tab=review&period_id={period}"))

# ------------------------------------------------------------------ 2. Sinh viên nộp v1
student.request("/internship-reports/submit", {"milestone_id": milestone, "title": "Báo cáo tuần"}, upload=True)
report = int(sql(f"SELECT id FROM internship_reports WHERE milestone_id={milestone} AND student_id={st_id}"))
sub1 = int(sql(f"SELECT id FROM report_submissions WHERE report_id={report} AND version=1"))
counts, body = tabs(sup)
check("GVHD: v1 nằm ở Cần nhận xét (1/1/0)", counts == {"all": 1, "review": 1, "reviewed": 0})
flat = re.sub(r"\s+", " ", body)
check("tab đúng nhãn Tất cả / Cần nhận xét / Đã nhận xét",
      all(f"> {x}<span class=\"ui-tab-count" in flat for x in ("Tất cả", "Cần nhận xét", "Đã nhận xét")))
check("liên kết tab giữ đợt đang chọn", f"tab=review&amp;period_id={period}" in body)
check("GVHD thấy báo cáo trong tab Cần nhận xét", listed(sup, "review") and not listed(sup, "reviewed"))
status, body, _ = sup.request(f"/dashboard?period_id={period}")
check("dashboard: thẻ Báo cáo cần nhận xét mở thẳng tab, giữ đợt",
      f"/internship-reports?tab=review&amp;period_id={period}" in body and "ui-stat-link" in body)

counts, _ = tabs(rev)
check("GVPB không có báo cáo cần nhận xét (không mở rộng quyền)", counts.get("review", 0) == 0 and not listed(rev, "review"))
check("GVPB không nhận xét được", rev.request("/report-reviews/store", {
    "report_id": report, "submission_id": sub1, "decision": "comment_only", "comments": "x"})[0] == 403)
check("GVPB không mở được trang nhận xét", rev.request(f"/report-reviews/create?report_id={report}")[0] == 403)
check("GV khác không xem được báo cáo", oth.request(f"/internship-reports/detail?id={report}")[0] == 403)
check("GV khác không nhận xét được", oth.request("/report-reviews/store", {
    "report_id": report, "submission_id": sub1, "decision": "comment_only", "comments": "x"})[0] == 403)
check("GV khác không thấy trong danh sách", not listed(oth, "all"))

# ------------------------------------------------------------------ 3. GVHD nhận xét trong trang chi tiết → Đã nhận xét
status, body, _ = sup.request(f"/internship-reports/detail?id={report}")
check("trang chi tiết có tải tệp và form nhận xét", status == 200 and f"download?submission_id={sub1}" in body and 'id="review-form-body"' in body)
status, _, headers = sup.request("/report-reviews/store", {
    "report_id": report, "submission_id": sub1, "decision": "resubmit_required", "comments": "Nhận xét bản v1.",
    "edit_requirements": "Bổ sung chương 2.", "score": "", "return": "detail"})
check("lưu nhận xét quay lại trang chi tiết", status == 302 and f"detail?id={report}" in headers.get("Location", ""))
counts, _ = tabs(sup)
check("GVHD: sau nhận xét chuyển sang Đã nhận xét (1/0/1)", counts == {"all": 1, "review": 0, "reviewed": 1})
check("báo cáo hiện ở tab Đã nhận xét", listed(sup, "reviewed") and not listed(sup, "review"))

# ------------------------------------------------------------------ 4. Sinh viên nộp v2 → quay lại Cần nhận xét, giữ lịch sử
student.request("/internship-reports/submit", {"milestone_id": milestone, "title": "Báo cáo tuần (sửa)"}, upload=True)
check("đã có phiên bản v2", sql(f"SELECT current_version FROM internship_reports WHERE id={report}") == "2")
counts, _ = tabs(sup)
check("GVHD: v2 quay lại Cần nhận xét (1/1/0)", counts == {"all": 1, "review": 1, "reviewed": 0})
status, body, _ = sup.request(f"/internship-reports/detail?id={report}")
check("giữ lịch sử nhận xét bản cũ, ghi rõ phiên bản", "Nhận xét bản v1." in body and "Phiên bản v1 (bản cũ)" in body)
sub2 = int(sql(f"SELECT id FROM report_submissions WHERE report_id={report} AND version=2"))
check("form nhận xét nhắm phiên bản mới nhất", f'name="submission_id" value="{sub2}"' in body)
check("không nhận xét lại bản cũ", sup.request("/report-reviews/store", {
    "report_id": report, "submission_id": sub1, "decision": "comment_only", "comments": "Bản cũ"})[0] in (302, 409, 422)
      and sql(f"SELECT COUNT(*) FROM report_reviews WHERE report_id={report}") == "1")
counts, _ = tabs(rev)
check("GVPB vẫn không có việc cần nhận xét sau bản mới", counts.get("review", 0) == 0)
check("sidebar giảng viên có số báo cáo cần nhận xét", re.search(r'internship-reports"[^>]*>.*?ui-nav-badge[^>]*>\s*1\s*<', sup.request("/dashboard")[1], re.S) is not None)

# ------------------------------------------------------------------ 5. Lọc đợt khác không lộ dữ liệu
status, body, _ = sup.request("/internship-reports?tab=review&period_id=999999")
check("đợt không thuộc phạm vi: bỏ lọc, trang vẫn mở", status == 200)
print("Hoàn tất kiểm thử mục Báo cáo của giảng viên.")

"""Trọn luồng phân công phản biện qua HTTP (chỉ chạy trên CSDL cách ly và máy chủ loopback).

TBM giao GVPB trong "Phân công đề tài → Kết quả phân công" → đúng GV thấy hồ sơ ở mục Phản biện →
chấm phiếu phản biện → TBM khóa → công bố → sinh viên xem điểm. Kiểm tra: không giao GVHD, không tự phân công,
giảng viên không tự nhận hồ sơ, GV khác bị từ chối, không đổi GVPB khi đã có phiếu, phiếu đã khóa không sửa được.

Chạy: INTERNSHIP_TEST_DB=internship_roles_xxx INTERNSHIP_TEST_URL=http://127.0.0.1:8127/... python tests/test_reviewer_assignment_http.py
"""
import os
import pathlib
import re

HERE = pathlib.Path(__file__).resolve().parent
source = (HERE / "test_five_roles_http.py").read_text(encoding="utf-8")
# Dùng lại trình trợ giúp (kiểm tra CSDL cách ly, sql(), check(), Account) và tài khoản kiểm thử của bộ test năm vai trò.
helpers = {}
exec(compile(source.split("admin = Account")[0], "test_five_roles_http_helpers", "exec"), helpers)
sql, check, Account, suffix = helpers["sql"], helpers["check"], helpers["Account"], helpers["suffix"]
passwords = dict(re.findall(r'Account\("(\w+)", "([^"]+)"\)', source))

# ------------------------------------------------------------------ Dữ liệu riêng của lần chạy
def new_user(name, copy_from, role):
    uid = int(sql(f"INSERT INTO users(username,email,password,full_name,status) SELECT '{name}','{name}@example.test',password,"
                  f"'Test {name}',1 FROM users WHERE username='{copy_from}'; SELECT LAST_INSERT_ID()"))
    sql(f"INSERT INTO user_roles(user_id,role_id) SELECT {uid},id FROM roles WHERE name='{role}'")
    return uid

supervisor_id = int(sql("SELECT id FROM users WHERE username='gv001'"))
head_id = int(sql("SELECT id FROM users WHERE username='tbm001'"))
reviewer_name, other_name, student_name = f"rv_{suffix}", f"ot_{suffix}", f"st_{suffix}"
reviewer_id = new_user(reviewer_name, "gv001", "lecturer")
other_id = new_user(other_name, "gv001", "lecturer")
student_id = new_user(student_name, "sv001", "student")
period = int(sql(f"INSERT INTO internship_periods(code,name,type,start_date,end_date,status) VALUES('RV-{suffix}','Reviewer test period',"
                 f"'internship',CURRENT_DATE,DATE_ADD(CURRENT_DATE,INTERVAL 60 DAY),'active'); SELECT LAST_INSERT_ID()"))
topic = int(sql(f"INSERT INTO topics(code,name,type,period_id,proposer_id,status,max_students) VALUES('RV-{suffix}','Reviewer test topic',"
                f"'internship',{period},{supervisor_id},'approved',2); SELECT LAST_INSERT_ID()"))
assignment = int(sql(f"INSERT INTO topic_assignments(period_id,student_id,topic_id,lecturer_id,status,assignment_method) "
                     f"VALUES({period},{student_id},{topic},{supervisor_id},'published','manual'); SELECT LAST_INSERT_ID()"))
criteria = {}
for form in ("supervisor", "reviewer"):
    rubric = int(sql(f"INSERT INTO rubrics(period_id,form_type,name,status) VALUES({period},'{form}','Rubric {form} {suffix}','active'); SELECT LAST_INSERT_ID()"))
    criteria[form] = (rubric, [int(sql(f"INSERT INTO rubric_criteria(rubric_id,title,weight,max_score,sort_order) "
                                       f"VALUES({rubric},'Criterion {i}',{w},10,{i}); SELECT LAST_INSERT_ID()")) for i, w in ((1, 40), (2, 60))])

def form_fields(form, values):
    rubric, ids = criteria[form]
    fields = {"assignment_id": assignment, "rubric_id": rubric, "general_comment": f"Nhận xét {form}"}
    for cid, value in zip(ids, values):
        fields[f"scores[{cid}]"] = value
        fields[f"criterion_comments[{cid}]"] = ""
    return fields

reviewer_of = lambda: sql(f"SELECT COALESCE(MAX(lecturer_id),0) FROM assignment_reviewers WHERE assignment_id={assignment}")

head = Account("tbm001", passwords["tbm001"])
dual = Account("tbm_gv", passwords["tbm_gv"])
supervisor = Account("gv001", passwords["gv001"])
reviewer = Account(reviewer_name, passwords["gv001"])
other = Account(other_name, passwords["gv001"])
student = Account(student_name, passwords["sv001"])

# ------------------------------------------------------------------ 1. TBM thấy thao tác trong Kết quả phân công
status, body, _ = head.request(f"/assignments?period_id={period}&tab=results")
check("TBM thấy nút Phân công phản biện cho phân công đã công bố",
      status == 200 and "Phân công phản biện" in body and f'data-rv-assignment="{assignment}"' in body and 'id="ah-reviewer"' in body)
check("hộp chọn GVPB không liệt kê chính TBM",
      f'<option value="{head_id}">' not in body.split('id="ah-reviewer"', 1)[1])

# ------------------------------------------------------------------ 2. Các trường hợp bị từ chối, không ghi dữ liệu
head.request("/assignments/reviewer", {"assignment_id": assignment, "period_id": period, "reviewer_id": supervisor_id})
check("không giao GVHD làm phản biện", reviewer_of() == "0")
dual_id = int(sql("SELECT id FROM users WHERE username='tbm_gv'"))
dual.request("/assignments/reviewer", {"assignment_id": assignment, "period_id": period, "reviewer_id": dual_id})
check("TBM kiêm giảng viên không tự phân công mình", reviewer_of() == "0")
status, _, _ = reviewer.request("/assignments/reviewer", {"assignment_id": assignment, "period_id": period, "reviewer_id": reviewer_id})
check("giảng viên không tự nhận hồ sơ phản biện", status in (302, 403) and reviewer_of() == "0")
sql(f"UPDATE users SET status=0 WHERE id={other_id}")
head.request("/assignments/reviewer", {"assignment_id": assignment, "period_id": period, "reviewer_id": other_id})
check("không giao giảng viên đã ngừng hoạt động", reviewer_of() == "0")
sql(f"UPDATE users SET status=1 WHERE id={other_id}")

# ------------------------------------------------------------------ 2b. Chỉ giao khi phân công đề tài đã công bố
draft_student = new_user(f"sd_{suffix}", "sv001", "student")
cancel_student = new_user(f"sc_{suffix}", "sv001", "student")
draft_a = int(sql(f"INSERT INTO topic_assignments(period_id,student_id,topic_id,lecturer_id,status,assignment_method) "
                  f"VALUES({period},{draft_student},{topic},{supervisor_id},'draft','manual'); SELECT LAST_INSERT_ID()"))
cancel_a = int(sql(f"INSERT INTO topic_assignments(period_id,student_id,topic_id,lecturer_id,status,assignment_method) "
                   f"VALUES({period},{cancel_student},{topic},{supervisor_id},'cancelled','manual'); SELECT LAST_INSERT_ID()"))
status, body, _ = head.request(f"/assignments?period_id={period}&tab=results")
check("bản nháp: không có nút, có lời giải thích",
      f'data-rv-assignment="{draft_a}"' not in body and "Công bố phân công đề tài trước khi giao phản biện" in body)
check("phân công đã hủy: không có nút", f'data-rv-assignment="{cancel_a}"' not in body)
status, _, headers = head.request("/assignments/reviewer", {"assignment_id": draft_a, "period_id": period, "reviewer_id": reviewer_id})
check("request trực tiếp cho bản nháp bị từ chối",
      status == 302 and sql(f"SELECT COUNT(*) FROM assignment_reviewers WHERE assignment_id={draft_a}") == "0")
body = head.request(headers.get("Location", "").split("/public", 1)[-1])[1]
check("thông báo rõ: công bố phân công trước", "Công bố phân công đề tài trước khi giao phản biện." in body and "alert-danger" in body)
head.request("/assignments/reviewer", {"assignment_id": cancel_a, "period_id": period, "reviewer_id": reviewer_id})
check("request trực tiếp cho phân công đã hủy bị từ chối",
      sql(f"SELECT COUNT(*) FROM assignment_reviewers WHERE assignment_id={cancel_a}") == "0")
body = head.request(f"/assignments?period_id={period}&tab=results")[1]
check("thông báo rõ: phân công đã hủy", "Phân công đề tài đã hủy nên không thể giao phản biện." in body)
# Dữ liệu cũ: GVPB đã có trên bản nháp (trước quy tắc mới) vẫn giữ nguyên, không bị sửa/xóa.
sql(f"INSERT INTO assignment_reviewers(assignment_id,lecturer_id) VALUES({draft_a},{other_id})")
head.request("/assignments/reviewer", {"assignment_id": draft_a, "period_id": period, "reviewer_id": reviewer_id})
check("GVPB cũ trên bản nháp giữ nguyên", sql(f"SELECT lecturer_id FROM assignment_reviewers WHERE assignment_id={draft_a}") == str(other_id))

# ------------------------------------------------------------------ 3. TBM giao GVPB (phân công đã công bố)
# Nhật ký nghiệp vụ phụ thuộc cấu hình audit_business_events; đặt rõ giá trị để kết quả không phụ thuộc bộ test chạy trước.
sql("INSERT INTO system_settings(setting_key,setting_value) VALUES ('audit_business_events','1') ON DUPLICATE KEY UPDATE setting_value='1'")
status, _, headers = head.request("/assignments/reviewer", {"assignment_id": assignment, "period_id": period, "reviewer_id": reviewer_id})
check("TBM giao GVPB, quay về tab Kết quả phân công",
      status == 302 and headers.get("Location", "").endswith(f"/assignments?period_id={period}&tab=results") and reviewer_of() == str(reviewer_id))
check("có nhật ký thao tác giao phản biện",
      sql(f"SELECT COUNT(*) FROM audit_logs WHERE action='assign_reviewer' AND target_id={assignment}") == "1")
log_row = sql(f"SELECT CONCAT_WS('|', actor_role, result, target_type, (actor_id = (SELECT id FROM users WHERE username='tbm001')), "
              f"(created_at >= NOW() - INTERVAL 5 MINUTE), (description LIKE CONCAT('%', {reviewer_id}, '%'))) "
              f"FROM audit_logs WHERE action='assign_reviewer' AND target_id={assignment}")
check("nhật ký ghi đúng người thực hiện, vai trò, kết quả, thời điểm và giảng viên được giao", log_row == "department_head|success|assignment|1|1|1")

# ------------------------------------------------------------------ 4. Đúng GV thấy hồ sơ; GV khác bị từ chối
status, body, _ = reviewer.request("/rubrics/reviewer-dossiers")
check("GVPB thấy hồ sơ trong mục Phản biện", status == 200 and f"assignment_id={assignment}" in body)
check("GVPB mở được hồ sơ", reviewer.request(f"/rubrics/reviewer-dossier?assignment_id={assignment}")[0] == 200)
check("GVPB mở được phiếu chấm", reviewer.request(f"/rubrics/reviewer?assignment_id={assignment}")[0] == 200)
status, body, _ = other.request("/rubrics/reviewer-dossiers")
check("GV khác không thấy hồ sơ trong danh sách", status == 200 and f"assignment_id={assignment}" not in body)
check("GV khác bị từ chối mở hồ sơ", other.request(f"/rubrics/reviewer-dossier?assignment_id={assignment}")[0] == 404)
check("GV khác bị từ chối mở phiếu", other.request(f"/rubrics/reviewer?assignment_id={assignment}")[0] == 404)
check("GV khác bị từ chối lưu phiếu", other.request("/rubrics/reviewer", form_fields("reviewer", [9, 9]))[0] == 404)
check("GVHD không mở được phiếu phản biện", supervisor.request(f"/rubrics/reviewer?assignment_id={assignment}")[0] == 404)
check("sinh viên không vào được mục phản biện", student.request("/rubrics/reviewer-dossiers")[0] in (302, 403))

# ------------------------------------------------------------------ 5. Chấm phiếu phản biện, khóa đổi người
status, _, _ = reviewer.request("/rubrics/reviewer", form_fields("reviewer", [8, 7]))
check("GVPB nộp phiếu phản biện",
      status == 302 and sql(f"SELECT status FROM rubric_evaluations WHERE assignment_id={assignment} AND form_type='reviewer'") == "submitted")
head.request("/assignments/reviewer", {"assignment_id": assignment, "period_id": period, "reviewer_id": other_id})
check("không đổi GVPB khi đã lập phiếu", reviewer_of() == str(reviewer_id))
status, body, _ = head.request(f"/assignments?period_id={period}&tab=results")
check("bảng kết quả báo đã lập phiếu, không còn nút đổi", "Đã lập phiếu phản biện" in body and f'data-rv-assignment="{assignment}"' not in body)

# ------------------------------------------------------------------ 6. GVHD chấm, TBM khóa và công bố
status, _, _ = supervisor.request("/rubrics/supervisor", form_fields("supervisor", [9, 8]))
check("GVHD nộp phiếu hướng dẫn",
      sql(f"SELECT status FROM rubric_evaluations WHERE assignment_id={assignment} AND form_type='supervisor'") == "submitted")
check("sinh viên chưa thấy điểm trước khi công bố", "7.40" not in student.request(f"/rubrics/student-result?period_id={period}")[1])
head.request("/rubrics/results/lock", {"assignment_id": assignment})
check("TBM khóa điểm hai phiếu",
      sql(f"SELECT GROUP_CONCAT(status ORDER BY form_type) FROM rubric_evaluations WHERE assignment_id={assignment}") == "locked,locked")
before = sql(f"SELECT total_score FROM rubric_evaluations WHERE assignment_id={assignment} AND form_type='reviewer'")
status, _, _ = reviewer.request("/rubrics/reviewer", form_fields("reviewer", [10, 10]))
check("phiếu đã khóa không sửa được điểm", status == 422 and before == sql(
    f"SELECT total_score FROM rubric_evaluations WHERE assignment_id={assignment} AND form_type='reviewer'"))
head.request("/rubrics/results/publish", {"assignment_id": assignment})
check("TBM công bố điểm",
      sql(f"SELECT GROUP_CONCAT(status ORDER BY form_type) FROM rubric_evaluations WHERE assignment_id={assignment}") == "published,published")
status, body, _ = student.request(f"/rubrics/student-result?period_id={period}")
check("sinh viên xem được điểm phản biện đã công bố", status == 200 and before in body)
head.request("/assignments/reviewer", {"assignment_id": assignment, "period_id": period, "reviewer_id": other_id})
check("sau công bố vẫn không đổi được GVPB", reviewer_of() == str(reviewer_id))
print("Hoàn tất luồng phân công phản biện.")

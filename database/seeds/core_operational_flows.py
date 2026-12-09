"""Phát sinh dữ liệu nghiệp vụ qua chính giao diện web (đăng nhập, CSRF, controller, nhật ký hệ thống).

Dựa trên dữ liệu đang có của các đợt HK1-2026-TT và HK2-2026-DA. Mỗi bước đọc trạng thái CSDL
trước khi gửi yêu cầu, nên chạy lại không tạo trùng và không sửa bản ghi cũ.

Các bước:
  1. Trưởng bộ môn (tbm001) lập danh sách đủ điều kiện, GVHD chính của đề tài và chỉ tiêu đợt đồ án.
  2. Giảng viên (gv001, tbm_gv) lưu hồ sơ chuyên môn, đề nghị chỉ tiêu và mô tả chuyên môn đề tài.
  3. Trưởng bộ môn gán giảng viên phản biện cho phân công nháp của đợt đồ án.
  4. Sinh viên sv001 nộp báo cáo mốc đang mở của đợt thực tập; GVHD gv001 nhận xét.
  5. (--rubric-form) GVHD gv001 chấm phiếu Rubric cho phân công đã công bố, khi đợt đã có Rubric đang áp dụng.

Mật khẩu đọc từ tests/seed_dev.php của dự án. Ví dụ:
  python database/seeds/core_operational_flows.py --base http://127.0.0.1:8157 --db internship_roles_complete_qa
  python database/seeds/core_operational_flows.py --base http://localhost/CNPM/internship-management/public --db internship_management
"""
import argparse, datetime, http.cookiejar, json, os, re, subprocess, sys, tempfile, urllib.error, urllib.parse, urllib.request, uuid
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
MYSQL = os.environ.get("INTERNSHIP_MYSQL", "C:/xampp/mysql/bin/mysql.exe")


# Hồ sơ chuyên môn gv001: phủ đề tài thực tập DT-2026-001 (web, MVC) và hai đề tài đồ án DA-2026-001, DA-2026-002.
GV001_PROFILE = {"fields": "Kỹ thuật phần mềm, Thị giác máy tính, Khai phá dữ liệu",
                 "skills": "Phát triển web, Học máy, Phân tích dữ liệu",
                 "technology": "PHP, MySQL, Python, OpenCV, scikit-learn",
                 "keywords": "MVC, nhận dạng khuôn mặt, phân cụm",
                 "research": "Hệ thống thông tin quản lý, Hệ gợi ý, Giám sát thông minh"}


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


def passwords():
    text = (ROOT / "tests" / "seed_dev.php").read_text(encoding="utf-8")
    return {m[0]: m[1] for m in re.findall(r"\[\s*'([a-z0-9_]+)'\s*,\s*'[^']*'\s*,\s*'([^']+)'", text)}


class Web:
    """Chỉ đăng nhập khi có thao tác cần gửi, để lần chạy lại không phát sinh nhật ký đăng nhập."""

    def __init__(self, base, username, password):
        self.base = base.rstrip("/")
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect())
        self.username, self.password, self.logged_in = username, password, False

    def login(self):
        self.logged_in = True
        status, _, headers = self.post("/login", {"username": self.username, "password": self.password}, page="/login")
        if status != 302 or not headers.get("Location", "").endswith("/dashboard"):
            sys.exit(f"Đăng nhập {self.username} không thành công (HTTP {status}); dừng để tránh khóa tài khoản.")

    def request(self, path, data=None, headers=None):
        request = urllib.request.Request(self.base + path, data=data, headers=headers or {})
        try:
            response = self.opener.open(request, timeout=60)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            return response.status, response.read().decode("utf-8", "replace"), response.headers

    def csrf(self, page):
        status, body, _ = self.request(page)
        match = re.search(r'name="_csrf"\s+value="([^"]+)"', body)
        if status != 200 or not match:
            sys.exit(f"{self.username}: không lấy được CSRF tại {page} (HTTP {status}).")
        return match[1]

    def post(self, path, fields, page, files=None):
        if not self.logged_in:
            self.login()
        fields = dict(fields)
        fields["_csrf"] = self.csrf(page)
        if not files:
            data = urllib.parse.urlencode(fields, doseq=True).encode()
            return self.request(path, data, {"Content-Type": "application/x-www-form-urlencoded"})
        boundary = uuid.uuid4().hex
        parts = []
        for key, value in fields.items():
            for item in value if isinstance(value, list) else [value]:
                parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{item}\r\n'.encode())
        for key, (name, content, mime) in files.items():
            parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"; filename="{name}"\r\n'
                         f'Content-Type: {mime}\r\n\r\n'.encode() + content + b"\r\n")
        parts.append(f"--{boundary}--\r\n".encode())
        return self.request(path, b"".join(parts), {"Content-Type": f"multipart/form-data; boundary={boundary}"})


class Db:
    def __init__(self, name):
        self.name = name

    def rows(self, sql, *params):
        for value in params:
            sql = sql.replace("?", str(int(value)), 1)
        output = subprocess.check_output([MYSQL, "-uroot", "-N", "-B", "--default-character-set=utf8mb4", self.name, "-e", sql],
                                         encoding="utf-8")
        return [line.rstrip("\r").split("\t") for line in output.splitlines() if line.strip()]

    def value(self, sql, *params):
        rows = self.rows(sql, *params)
        return rows[0][0] if rows else None


def step(label, done, action, check):
    if done():
        print(f"Giữ nguyên: {label}")
        return
    status, body, headers = action()
    if not check():
        sys.exit(f"Không thực hiện được: {label} (HTTP {status}) {body[:300]}")
    print(f"Đã thực hiện: {label}")


def report_pdf(path, title, lines, author="", subject=""):
    from reportlab.lib.pagesizes import A4
    from reportlab.pdfbase import pdfmetrics
    from reportlab.pdfbase.ttfonts import TTFont
    from reportlab.pdfgen import canvas

    pdfmetrics.registerFont(TTFont("Arial", "C:/Windows/Fonts/arial.ttf"))
    pdfmetrics.registerFont(TTFont("Arial-Bold", "C:/Windows/Fonts/arialbd.ttf"))
    page = canvas.Canvas(str(path), pagesize=A4, invariant=1)
    page.setTitle(title)
    page.setAuthor(author)
    page.setSubject(subject)
    page.setCreator("Hệ thống quản lý thực tập và đồ án")
    page.setFont("Arial-Bold", 15)
    page.drawCentredString(297, 790, title)
    y = 750
    for line in lines:
        bold = line.startswith("#")
        page.setFont("Arial-Bold" if bold else "Arial", 12 if bold else 11)
        page.drawString(60, y, line.lstrip("# "))
        y -= 24 if bold else 18
    page.save()
    return path.read_bytes()


def internship_report(db, assignment_id, submitted_on):
    """Nội dung báo cáo thực tập lấy từ hồ sơ phân công, đợt, GVHD và vị trí tiếp nhận."""
    info = db.rows(
        "SELECT s.full_name, s.username, p.code, p.name, t.name, l.full_name, "
        "COALESCE(e.name, ''), COALESCE(ip.title, ''), COALESCE(m.full_name, '') "
        "FROM topic_assignments a JOIN users s ON s.id=a.student_id JOIN internship_periods p ON p.id=a.period_id "
        "JOIN topics t ON t.id=a.topic_id JOIN users l ON l.id=a.lecturer_id "
        "LEFT JOIN position_placements pp ON pp.assignment_id=a.id AND pp.status IN ('active','completed') "
        "LEFT JOIN internship_positions ip ON ip.id=pp.position_id LEFT JOIN enterprises e ON e.id=ip.enterprise_id "
        "LEFT JOIN users m ON m.id=ip.mentor_user_id WHERE a.id=?", assignment_id)[0]
    student, code, period_code, period_name, topic, lecturer, enterprise, position, mentor = info
    lines = [
        f"Sinh viên: {student}    Mã sinh viên: {code}",
        f"Đợt: {period_code} - {period_name}",
        f"Đề tài: {topic}",
        f"Giảng viên hướng dẫn: {lecturer}",
    ]
    if enterprise:
        lines.append(f"Đơn vị tiếp nhận: {enterprise}    Người hướng dẫn tại đơn vị: {mentor}")
    lines += [
        f"Ngày nộp: {submitted_on:%d/%m/%Y}", "",
        "# 1. Giới thiệu doanh nghiệp và vị trí thực tập",
        f"Đơn vị tiếp nhận: {enterprise or 'chưa ghi nhận'}. Vị trí: {(position or 'chưa ghi nhận').lower()}.",
        "# 2. Nội dung công việc",
        "Phân tích yêu cầu, thiết kế cơ sở dữ liệu và xây dựng các chức năng theo mô hình MVC.",
        "# 3. Kết quả đạt được",
        "Hoàn thành các chức năng quản lý đợt, đề tài, nhật ký và báo cáo theo kế hoạch.",
        "# 4. Kết luận và hướng phát triển",
        "Tiếp tục hoàn thiện thống kê và chấm điểm theo tiêu chí.",
    ]
    return lines, student, f"{period_code} - {topic}"


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--base", required=True)
    parser.add_argument("--db", required=True)
    parser.add_argument("--rubric-form", action="store_true")
    args = parser.parse_args()
    db, secret = Db(args.db), passwords()
    uid = {name: int(db.value("SELECT id FROM users WHERE username = '%s'" % name)) for name in ["sv001", "gv001", "tbm_gv", "ngatran"]}
    project = int(db.value("SELECT id FROM internship_periods WHERE code = 'HK2-2026-DA'"))
    internship = int(db.value("SELECT id FROM internship_periods WHERE code = 'HK1-2026-TT'"))
    topic = {code: int(db.value("SELECT id FROM topics WHERE code = '%s'" % code)) for code in ["DA-2026-001", "DA-2026-002", "DA-2026-004"]}
    page = f"/project-matching?period_id={project}&mode=department_head"

    # 1. Trưởng bộ môn: danh sách đủ điều kiện, GVHD chính, chỉ tiêu.
    head = Web(args.base, "tbm001", secret["tbm001"])
    for student in ["sv001", "ngatran"]:
        sid = uid[student]
        step(f"đủ điều kiện {student}",
             lambda: db.value("SELECT 1 FROM project_eligible_students WHERE period_id=? AND student_id=?", project, sid),
             lambda: head.post("/project-matching", {"mode": "department_head", "period_id": project, "action": "eligible", "student_id": sid}, page),
             lambda: db.value("SELECT 1 FROM project_eligible_students WHERE period_id=? AND student_id=?", project, sid))
    for code, lecturer in [("DA-2026-001", "gv001"), ("DA-2026-002", "gv001"), ("DA-2026-004", "tbm_gv")]:
        tid, lid = topic[code], uid[lecturer]
        step(f"GVHD chính {code} = {lecturer}",
             lambda: db.value("SELECT 1 FROM project_topic_details WHERE topic_id=?", tid),
             lambda: head.post("/project-matching", {"mode": "department_head", "period_id": project, "action": "supervisor", "topic_id": tid, "lecturer_id": lid}, page),
             lambda: db.value("SELECT 1 FROM project_topic_details WHERE topic_id=? AND supervisor_id=?", tid, lid))
    for lecturer, slots in [("gv001", 2), ("tbm_gv", 1)]:
        lid = uid[lecturer]
        step(f"chỉ tiêu {lecturer} = {slots}",
             lambda: db.value("SELECT 1 FROM project_supervisor_quotas WHERE period_id=? AND lecturer_id=?", project, lid),
             lambda: head.post("/project-matching", {"mode": "department_head", "period_id": project, "action": "quota", "lecturer_id": lid, "slots": slots}, page),
             lambda: db.value("SELECT 1 FROM project_supervisor_quotas WHERE period_id=? AND lecturer_id=?", project, lid))

    # 2. Giảng viên: hồ sơ chuyên môn, đề nghị chỉ tiêu, mô tả chuyên môn đề tài.
    lecturer_data = {
        "gv001": {
            "slots": 2,
            "profile": GV001_PROFILE,
            "topics": {
                "DA-2026-001": {"fields": "Thị giác máy tính, Trí tuệ nhân tạo", "keywords": "phát hiện khuôn mặt, hướng nhìn, thi trực tuyến",
                                "technology": "Python, OpenCV", "skills": "Xử lý ảnh, Học sâu", "requirements": "Python, Xử lý ảnh", "difficulty": "Khó"},
                "DA-2026-002": {"fields": "Khai phá dữ liệu, Giáo dục", "keywords": "K-Means, lọc cộng tác, lộ trình học tập",
                                "technology": "Python, scikit-learn", "skills": "Phân tích dữ liệu, Học máy", "requirements": "Python, Thống kê", "difficulty": "Trung bình"},
            },
        },
        "tbm_gv": {
            "slots": 1,
            "profile": {"fields": "Blockchain, An toàn thông tin", "skills": "Hợp đồng thông minh, Phát triển web",
                        "technology": "Solidity, Ethereum, Node.js", "keywords": "xác thực văn bằng, mã băm", "research": "Ứng dụng chuỗi khối"},
            "topics": {
                "DA-2026-004": {"fields": "Blockchain, An toàn thông tin", "keywords": "smart contract, văn bằng, tra cứu",
                                "technology": "Solidity, Ethereum, Node.js", "skills": "Hợp đồng thông minh, Phát triển web", "requirements": "JavaScript, Cơ sở dữ liệu", "difficulty": "Khó"},
            },
        },
    }
    for username, data in lecturer_data.items():
        web = Web(args.base, username, secret[username])
        lid, lpage = uid[username], f"/project-matching?period_id={project}&mode=lecturer"
        step(f"hồ sơ chuyên môn {username}",
             lambda: db.value("SELECT 1 FROM project_profiles WHERE user_id=? AND kind='lecturer'", lid),
             lambda: web.post("/project-matching", {"mode": "lecturer", "period_id": project, "action": "profile", **data["profile"]}, lpage),
             lambda: db.value("SELECT 1 FROM project_profiles WHERE user_id=? AND kind='lecturer'", lid))
        step(f"đề nghị chỉ tiêu {username}",
             lambda: db.value("SELECT 1 FROM project_quota_requests WHERE period_id=? AND lecturer_id=?", project, lid),
             lambda: web.post("/project-matching", {"mode": "lecturer", "period_id": project, "action": "quota_request", "slots": data["slots"]}, lpage),
             lambda: db.value("SELECT 1 FROM project_quota_requests WHERE period_id=? AND lecturer_id=?", project, lid))
        for code, fields in data["topics"].items():
            tid = topic[code]
            step(f"mô tả chuyên môn {code}",
                 lambda: db.value("SELECT 1 FROM project_topic_details WHERE topic_id=? AND fields <> '{}'", tid),
                 lambda: web.post("/project-matching", {"mode": "lecturer", "period_id": project, "action": "topic", "topic_id": tid, **fields}, lpage),
                 lambda: db.value("SELECT 1 FROM project_topic_details WHERE topic_id=? AND fields <> '{}'", tid))

    # 3. Giảng viên phản biện cho phân công nháp của đợt đồ án (khác GVHD).
    for assignment, lecturer in db.rows("SELECT a.id, a.lecturer_id FROM topic_assignments a LEFT JOIN assignment_reviewers r ON r.assignment_id=a.id "
                                        "WHERE a.period_id=? AND a.status='draft' AND r.assignment_id IS NULL", project):
        reviewer = uid["tbm_gv"] if int(lecturer) != uid["tbm_gv"] else uid["gv001"]
        aid = int(assignment)
        step(f"phản biện cho phân công #{aid}",
             lambda: db.value("SELECT 1 FROM assignment_reviewers WHERE assignment_id=?", aid),
             lambda: head.post("/assignments/reviewer", {"assignment_id": aid, "reviewer_id": reviewer, "period_id": project}, page),
             lambda: db.value("SELECT 1 FROM assignment_reviewers WHERE assignment_id=?", aid))

    # 4. Báo cáo mốc đang mở của đợt thực tập và nhận xét của GVHD.
    milestone = db.value("SELECT id FROM milestones WHERE period_id=? AND status='active' ORDER BY due_date LIMIT 1", internship)
    assignment = db.rows("SELECT a.id, t.name FROM topic_assignments a JOIN topics t ON t.id=a.topic_id "
                         "WHERE a.period_id=? AND a.student_id=? AND a.status='published'", internship, uid["sv001"])
    if milestone and assignment:
        mid, (aid, topic_name) = int(milestone), assignment[0]
        student = Web(args.base, "sv001", secret["sv001"])
        title = "Báo cáo thực tập tốt nghiệp"
        with tempfile.TemporaryDirectory() as folder:
            lines, author, subject = internship_report(db, int(aid), datetime.date.today())
            content = report_pdf(Path(folder) / "bao_cao.pdf", title.upper(), lines, author, subject)
        step("sinh viên nộp báo cáo mốc đang mở",
             lambda: db.value("SELECT 1 FROM internship_reports WHERE student_id=? AND milestone_id=?", uid["sv001"], mid),
             lambda: student.post("/internship-reports/submit", {"milestone_id": mid, "title": title,
                                  "student_note": "Em gửi Thầy/Cô báo cáo thực tập chính thức của đợt."},
                                  f"/internship-reports/create?milestone_id={mid}", {"report_file": ("Bao_cao_thuc_tap.pdf", content, "application/pdf")}),
             lambda: db.value("SELECT 1 FROM internship_reports WHERE student_id=? AND milestone_id=?", uid["sv001"], mid))
        report = int(db.value("SELECT id FROM internship_reports WHERE student_id=? AND milestone_id=?", uid["sv001"], mid))
        submission = int(db.value("SELECT MAX(id) FROM report_submissions WHERE report_id=?", report))
        lecturer = Web(args.base, "gv001", secret["gv001"])
        step("GVHD nhận xét báo cáo",
             lambda: db.value("SELECT 1 FROM report_reviews WHERE report_id=?", report),
             lambda: lecturer.post("/report-reviews/store", {"report_id": report, "submission_id": submission, "decision": "comment_only",
                                   "comments": "Báo cáo đúng cấu trúc. Cần bổ sung minh chứng kết quả và nhận xét của doanh nghiệp trước khi chốt."},
                                   f"/report-reviews/create?report_id={report}"),
             lambda: db.value("SELECT 1 FROM report_reviews WHERE report_id=?", report))
    else:
        print("Bỏ qua báo cáo: không có mốc đang mở hoặc phân công đã công bố.")

    # 5. Phiếu Rubric GVHD (chỉ khi được yêu cầu và đợt có Rubric đang áp dụng).
    if args.rubric_form and assignment:
        aid = int(assignment[0][0])
        criteria = db.rows("SELECT c.id, c.max_score FROM rubric_criteria c JOIN rubrics r ON r.id=c.rubric_id "
                           "WHERE r.period_id=? AND r.form_type='supervisor' AND r.status='active' ORDER BY c.sort_order", internship)
        rubric = db.value("SELECT id FROM rubrics WHERE period_id=? AND form_type='supervisor' AND status='active'", internship)
        if criteria and rubric:
            lecturer = Web(args.base, "gv001", secret["gv001"])
            scores = dict(zip([c[0] for c in criteria], ["8.50", "8.00", "8.00", "7.50", "8.00"]))
            fields = {"assignment_id": aid, "rubric_id": int(rubric), "general_comment": "Hoàn thành tốt nhiệm vụ thực tập."}
            fields.update({f"scores[{cid}]": score for cid, score in scores.items()})
            fields.update({f"criterion_comments[{cid}]": "" for cid in scores})
            step("GVHD lưu phiếu Rubric",
                 lambda: db.value("SELECT 1 FROM rubric_evaluations WHERE assignment_id=? AND form_type='supervisor'", aid),
                 lambda: lecturer.post("/rubrics/supervisor", fields, f"/rubrics/supervisor?assignment_id={aid}"),
                 lambda: db.value("SELECT 1 FROM rubric_evaluations WHERE assignment_id=? AND form_type='supervisor'", aid))
        else:
            print("Bỏ qua phiếu Rubric: đợt chưa có Rubric GVHD đang áp dụng.")


if __name__ == "__main__":
    main()
